<?php

namespace Tests\Feature;

use App\Jobs\DeleteStoredObject;
use App\Models\AbuseReport;
use App\Models\Transfer;
use App\Services\AbuseGuard;
use App\Services\R2Multipart;
use App\Services\SecurityLog;
use App\Services\SiteStats;
use App\Services\StorageBrake;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

require_once __DIR__.'/TransferFlowTest.php';

/** R2 finto che esegue qualcosa mentre la copia è in corso, o che non risponde. */
class SlowCopyR2 extends FakeR2Multipart
{
    public ?\Closure $duringCopy = null;

    public int $copies = 0;

    public bool $deleteFails = false;

    public function copy(string $from, string $to, int $size, int $partSize = 268435456): void
    {
        $this->copies++;
        parent::copy($from, $to, $size, $partSize);
        [$hook, $this->duringCopy] = [$this->duringCopy, null];
        $hook && $hook();
    }

    public function delete(string $key): void
    {
        if ($this->deleteFails) {
            throw new \RuntimeException('R2 non risponde');
        }
        parent::delete($key);
    }
}

/** Con una sola segnalazione per abusi su minori il file va al sicuro in quarantine/, ma il link resta attivo. */
class MinorsReportTest extends TestCase
{
    use RefreshDatabase;

    private SlowCopyR2 $r2;

    private string $base;

    /** @var array<string, string> token del mittente per uuid */
    private array $owners = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['filedrop.chunk_size_bytes' => 5 * 1024 * 1024, 'services.turnstile.site_key' => null, 'services.turnstile.secret_key' => null,
            'admin.username' => 'titolare', 'admin.password_hash' => password_hash('Segreta-Lunga-123', PASSWORD_BCRYPT, ['cost' => 4]), 'admin.totp_secret' => '', 'admin.require_totp' => false]);
        $this->r2 = new SlowCopyR2;
        $this->app->instance(R2Multipart::class, $this->r2);
        $this->base = '/'.config('admin.path');
    }

    private function reported(string $reason = 'csam'): Transfer
    {
        $i = $this->postJson('/api/transfers/multipart/init', ['size_bytes' => 12 * 1024 * 1024, 'encrypted_meta' => 'AbC', 'expiry_days' => 1])->assertCreated()->json();
        $this->postJson("/api/transfers/{$i['uuid']}/multipart/complete", ['upload_token' => $i['upload_token'], 'parts' => array_map(fn ($n) => ['PartNumber' => $n, 'ETag' => "e{$n}"], [1, 2, 3])])->assertOk();
        $this->postJson("/t/{$i['uuid']}/report", ['reason' => $reason])->assertCreated();
        $this->owners[$i['uuid']] = $i['upload_token'];

        return Transfer::findOrFail($i['uuid']);
    }

    private function login(): void
    {
        $this->post($this->base.'/login', ['username' => 'titolare', 'password' => 'Segreta-Lunga-123'])->assertRedirect($this->base);
    }

    private function askDelete(Transfer $t)
    {
        return $this->postJson("/api/transfers/{$t->uuid}/delete", ['upload_token' => $this->owners[$t->uuid]]);
    }

    public function test_one_report_moves_the_file_to_safety_and_keeps_the_link(): void
    {
        $t = $this->reported();
        $other = $this->reported('copyright');
        $key = AbuseGuard::heldKey($t);
        $this->login();
        $this->get("{$this->base}/link/{$t->uuid}")->assertOk()->assertSee('si sta spostando al sicuro');

        Queue::fake();
        $this->artisan('app:preserve-held-transfers')->assertSuccessful();

        $moved = $t->fresh();
        $this->assertSame([$key, null, null], [$moved->object_key, $moved->held_object_key, $moved->held_at]);
        $this->assertTrue($moved->isAvailable() && ! $moved->isDisabled());
        $this->assertSame($t->encryptedSizeBytes(), $this->r2->objects[$key]);
        $this->assertSame($other->object_key, $other->fresh()->object_key); // gli altri motivi non spostano nulla
        // Chi ha appena ricevuto un link R2 firmato finisce il download: l'originale si toglie dopo la sua scadenza.
        Queue::assertPushed(DeleteStoredObject::class, fn ($job) => $job->objectKey === $t->object_key
            && $job->delay->greaterThan(now()->addMinutes((int) config('filedrop.download_url_ttl_minutes'))));
        $this->assertStringContainsString($key, $this->postJson("/t/{$t->uuid}/download")->assertOk()->json('url'));

        // Non si copia di nuovo ogni minuto.
        $this->artisan('app:preserve-held-transfers')->assertSuccessful();
        $this->assertSame(1, $this->r2->copies);

        $this->get("{$this->base}/link/{$t->uuid}")->assertOk()->assertSee('è già al sicuro')->assertSee('Il link è ancora attivo');
        $this->get($this->base.'/segnalazioni')->assertOk()->assertSee('File già al sicuro, ma il link è ancora attivo');
    }

    public function test_file_survives_expiry_until_the_report_is_reviewed(): void
    {
        $t = $this->reported();
        $this->artisan('app:preserve-held-transfers')->assertSuccessful();
        $key = AbuseGuard::heldKey($t);

        $this->travel(5)->days();
        $this->artisan('app:prune-transfers')->assertSuccessful();
        $this->assertArrayHasKey($key, $this->r2->objects);
        $this->assertSame($t->encryptedSizeBytes(), app(StorageBrake::class)->storedBytes()); // occupa ancora spazio
        $this->postJson("/t/{$t->uuid}/download")->assertStatus(410);

        $this->login();
        $this->post("{$this->base}/link/{$t->uuid}/falso-positivo", ['confirm' => '1'])->assertRedirect();
        $this->artisan('app:prune-transfers')->assertSuccessful();
        $this->assertNull($t->fresh());
        $this->assertArrayNotHasKey($key, $this->r2->objects);
    }

    public function test_quarantine_after_the_move_does_not_copy_again(): void
    {
        $t = $this->reported();
        $this->artisan('app:preserve-held-transfers')->assertSuccessful();
        $this->login();
        $this->post("{$this->base}/link/{$t->uuid}/quarantena")->assertRedirect();
        $this->artisan('app:preserve-held-transfers')->assertSuccessful();

        $key = AbuseGuard::heldKey($t);
        $this->assertSame([$key, $key], [$t->fresh()->object_key, $t->fresh()->held_object_key]);
        $this->assertSame(1, $this->r2->copies);
        $this->assertArrayHasKey($key, $this->r2->objects);
        $this->postJson("/t/{$t->uuid}/download")->assertStatus(410);
    }

    public function test_copy_is_removed_if_the_report_is_closed_meanwhile(): void
    {
        $t = $this->reported();
        $this->r2->duringCopy = fn () => AbuseReport::query()->update(['status' => AbuseReport::STATUS_RESOLVED, 'resolution' => 'false_positive']);
        $this->artisan('app:preserve-held-transfers')->assertSuccessful();

        $this->assertSame($t->object_key, $t->fresh()->object_key);
        $this->assertSame([$t->object_key], array_keys($this->r2->objects));
    }

    public function test_copy_in_use_is_never_removed(): void
    {
        // Due esecuzioni insieme: l'altra ha già spostato il file, poi la segnalazione viene archiviata.
        $t = $this->reported();
        $key = AbuseGuard::heldKey($t);
        $this->r2->duringCopy = function () use ($t, $key) {
            Transfer::whereKey($t->uuid)->update(['object_key' => $key]);
            AbuseReport::query()->update(['status' => AbuseReport::STATUS_RESOLVED]);
        };
        $this->artisan('app:preserve-held-transfers')->assertSuccessful();
        $this->assertArrayHasKey($key, $this->r2->objects);
    }

    public function test_link_held_during_the_copy_is_recorded_as_held(): void
    {
        $t = $this->reported();
        $this->r2->duringCopy = fn () => app(AbuseGuard::class)->hold(Transfer::findOrFail($t->uuid), 'prova');
        Queue::fake();
        $this->artisan('app:preserve-held-transfers')->assertSuccessful();

        $this->assertSame(AbuseGuard::heldKey($t), $t->fresh()->held_object_key);
        // Link spento: l'originale si toglie subito, così smettono di valere anche i link R2 già firmati.
        Queue::assertPushed(DeleteStoredObject::class, fn ($job) => $job->delay === null);
    }

    public function test_missing_file_is_shown_and_not_retried_but_errors_are(): void
    {
        $t = $this->reported();
        $this->r2->copyFails = true;
        $this->artisan('app:preserve-held-transfers')->assertFailed();
        $this->assertStringContainsString('nuovo tentativo', $t->fresh()->held_error);
        $this->assertTrue($t->fresh()->isAvailable());

        $this->r2->copyFails = false;
        $this->r2->objects = [];
        $this->artisan('app:preserve-held-transfers')->assertFailed();
        $this->artisan('app:preserve-held-transfers')->assertSuccessful();
        $this->login();
        $this->get("{$this->base}/link/{$t->uuid}")->assertOk()->assertSee('Copia non riuscita');
    }

    public function test_sender_can_only_turn_the_link_off_while_the_report_is_open(): void
    {
        $t = $this->reported();
        $this->askDelete($t)->assertStatus(409)->assertJsonPath('code', 'disabled');
        $this->assertTrue($t->fresh()->isDisabled() && $t->fresh()->isHeld());
        $this->postJson("/t/{$t->uuid}/download")->assertStatus(410);
        $this->artisan('app:preserve-held-transfers')->assertSuccessful();
        $key = AbuseGuard::heldKey($t);
        $this->assertArrayHasKey($key, $this->r2->objects);

        // L'admin conferma la quarantena, poi cambia idea: la richiesta del mittente vale ancora e il file si cancella.
        $this->login();
        $this->post("{$this->base}/link/{$t->uuid}/quarantena")->assertRedirect();
        $this->get("{$this->base}/link/{$t->uuid}")->assertOk()->assertSee('link e file si cancellano subito');
        $this->r2->deleteFails = true;
        $this->post("{$this->base}/link/{$t->uuid}/falso-positivo", ['confirm' => '1'])->assertRedirect();
        $this->assertTrue($t->fresh()->isDisabled()); // R2 non risponde: il link non si riaccende
        $this->r2->deleteFails = false;
        $this->post("{$this->base}/link/{$t->uuid}/elimina", ['confirm' => '1'])->assertRedirect();
        $this->assertNull($t->fresh());
        $this->assertArrayNotHasKey($key, $this->r2->objects);
    }

    public function test_false_positive_after_the_sender_asked_deletes_link_and_file(): void
    {
        $t = $this->reported();
        $this->artisan('app:preserve-held-transfers')->assertSuccessful();
        $this->askDelete($t)->assertStatus(409);
        $this->login();
        $this->post("{$this->base}/link/{$t->uuid}/falso-positivo", ['confirm' => '1'])->assertSessionHas('status', fn ($m) => str_contains($m, 'Link e file cancellati'));
        $this->assertNull($t->fresh());
        $this->assertSame([], $this->r2->objects);
    }

    public function test_sender_can_delete_once_the_report_is_unfounded_or_for_other_reasons(): void
    {
        $t = $this->reported();
        $this->artisan('app:preserve-held-transfers')->assertSuccessful();
        AbuseReport::query()->update(['status' => AbuseReport::STATUS_RESOLVED, 'resolution' => 'false_positive']);
        $this->askDelete($t)->assertOk()->assertJson(['deleted' => true]);
        $other = $this->reported('copyright');
        $this->askDelete($other)->assertOk();
        $this->assertSame([], $this->r2->objects);
    }

    public function test_pages_explain_it_in_both_languages(): void
    {
        foreach (['it' => 'mettiamo subito al sicuro la copia cifrata', 'en' => 'we immediately set aside the encrypted copy'] as $locale => $text) {
            $this->withHeader('Accept-Language', $locale)->get(route('legal.abuse'))->assertOk()->assertSee($text);
        }
    }

    public function test_logs_and_report_are_kept_until_the_report_is_reviewed(): void
    {
        config(['admin.security_log_days' => 30, 'filedrop.report_retention_days' => 60]);
        $t = $this->reported();
        $other = $this->reported('copyright');
        $this->artisan('app:preserve-held-transfers')->assertSuccessful();
        $rows = fn (Transfer $x) => DB::table('security_log')->where('transfer_uuid', $x->uuid)->count();
        $before = $rows($t);
        $this->assertGreaterThan(0, $before);
        $this->assertGreaterThan(0, $rows($other));

        $this->travel(61)->days();
        app(SecurityLog::class)->prune();
        $this->artisan('app:prune-transfers')->assertSuccessful();

        $this->assertNull($t->fresh()->held_at);
        $this->assertSame([$before, 0], [$rows($t), $rows($other)]);
        $this->assertSame([$t->uuid], AbuseReport::query()->pluck('transfer_uuid')->all());

        // Il log non annuncia una data di cancellazione che non vale.
        $this->login();
        $page = $this->get("{$this->base}/log?log_transfer={$t->uuid}")->assertOk()->getContent();
        $this->assertSame($before, substr_count($page, 'segnalazione da esaminare</td>'));
        $this->get("{$this->base}/link/{$t->uuid}")->assertOk()->assertSee('conservati finché la segnalazione è da esaminare');

        // Infondata: valgono di nuovo i tempi normali.
        $this->post("{$this->base}/link/{$t->uuid}/falso-positivo", ['confirm' => '1'])->assertRedirect();
        app(SecurityLog::class)->prune();
        $this->artisan('app:prune-transfers')->assertSuccessful();
        $this->assertSame(0, DB::table('security_log')->where('transfer_uuid', $t->uuid)->where('created_at', '<', now()->subDays(30))->count());
        $this->assertSame(0, AbuseReport::query()->count());
    }

    public function test_log_page_marks_quarantined_files_and_dates_the_others(): void
    {
        $held = $this->reported();
        $normal = $this->reported('copyright');
        $this->login();
        $this->post("{$this->base}/link/{$held->uuid}/quarantena")->assertRedirect();
        $this->get("{$this->base}/log?log_transfer={$held->uuid}")->assertOk()->assertSee('in quarantena</td>', false);
        $this->get("{$this->base}/log?log_transfer={$normal->uuid}")->assertOk()
            ->assertDontSee('in quarantena</td>', false)->assertDontSee('da esaminare</td>', false)
            ->assertSee(now()->timezone(SiteStats::timezone())->addDays(SecurityLog::days())->format('d/m/Y'));
    }

    public function test_privacy_says_how_long_reports_and_logs_are_kept(): void
    {
        foreach (['it' => 'riguarda abusi su minori ed è ancora da esaminare', 'en' => 'while a report of child sexual abuse is still to be reviewed'] as $locale => $text) {
            $this->withHeader('Accept-Language', $locale)->get(route('legal.privacy'))->assertOk()->assertSee($text);
        }
    }

    public function test_commands_do_not_delete_or_enable_until_the_report_is_reviewed(): void
    {
        $t = $this->reported();
        $this->postJson("/t/{$t->uuid}/report", ['reason' => 'copyright']);
        AbuseReport::query()->forceCreate(['transfer_uuid' => $t->uuid, 'reason' => 'malware', 'status' => 'open', 'reporter_ip_hash' => str_repeat('b', 64)]);
        $this->assertNull($t->fresh()->held_at);

        $commands = [['transfers:nuke', []], ['app:disable-transfer', ['--force' => true]], ['app:disable-transfer', ['--enable' => true]]];
        $refuses = function () use ($t, $commands) {
            foreach ($commands as [$command, $options]) {
                $this->artisan($command, ['transfer' => $t->uuid] + $options)->expectsOutputToContain('pagina Segnalazioni')->assertFailed();
                $this->assertArrayHasKey($t->fresh()->object_key, $this->r2->objects, $command);
                $this->assertTrue($t->fresh()->hasOpenMinorsReport(), $command);
            }
        };
        $refuses();
        $this->assertFalse($t->fresh()->isDisabled());

        // Anche quando il file è già al sicuro in quarantine/, prima della conferma dell'admin.
        $this->artisan('app:preserve-held-transfers')->assertSuccessful();
        $this->assertStringStartsWith('quarantine/', $t->fresh()->object_key);
        $refuses();

        // Senza eliminare si può spegnere il link: la segnalazione resta aperta, e con lei la conservazione.
        $this->artisan('app:disable-transfer', ['transfer' => $t->uuid, '--keep-file' => true, '--force' => true])
            ->expectsOutputToContain('resta aperta')->assertSuccessful();
        $this->assertTrue($t->fresh()->isDisabled());
        $this->assertSame(['csam'], AbuseReport::where('status', 'open')->pluck('reason')->all());
        $this->travel(5)->days();
        $this->artisan('app:prune-transfers')->assertSuccessful();
        $this->assertArrayHasKey($t->fresh()->object_key, $this->r2->objects);

        // Archiviata come infondata: i comandi tornano a funzionare.
        $this->travelBack();
        $this->login();
        $this->post("{$this->base}/link/{$t->uuid}/falso-positivo", ['confirm' => '1'])->assertRedirect();
        $this->artisan('transfers:nuke', ['transfer' => $t->uuid])->assertSuccessful();
        $this->assertSame([], $this->r2->objects);
    }

    public function test_resolve_command_leaves_minors_reports_to_the_admin(): void
    {
        $t = $this->reported();
        $minors = AbuseReport::sole();
        $resolve = fn (AbuseReport $r) => $this->artisan('app:reports', ['--resolve' => $r->id]);

        $resolve($minors)->expectsOutputToContain('pagina Segnalazioni')->assertFailed();
        $this->assertTrue($t->fresh()->hasOpenMinorsReport());
        $this->assertNull($minors->fresh()->resolution);

        // Gli altri motivi si chiudono, con l'esito.
        $this->reported('copyright');
        $other = AbuseReport::where('reason', 'copyright')->sole();
        $resolve($other)->assertSuccessful();
        $this->assertSame(['resolved', 'closed'], [$other->fresh()->status, $other->fresh()->resolution]);
        $this->assertNotNull($other->fresh()->resolved_at);

        // Un esito già deciso resta quello.
        $other->forceFill(['resolution' => 'false_positive'])->save();
        $resolve($other)->expectsOutputToContain('già chiusa')->assertSuccessful();
        $this->assertSame('false_positive', $other->fresh()->resolution);

        // In quarantena il file è conservato comunque: la segnalazione si può chiudere.
        $t->forceFill(['held_at' => now(), 'disabled_at' => now()])->save();
        $resolve($minors)->assertSuccessful();
        $this->assertSame(['resolved', 'closed'], [$minors->fresh()->status, $minors->fresh()->resolution]);

        $this->artisan('app:reports', ['--resolve' => 999])->expectsOutputToContain('non trovata')->assertFailed();
    }
}

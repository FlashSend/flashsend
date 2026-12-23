<?php

namespace Tests\Feature;

use App\Models\AbuseReport;
use App\Models\Transfer;
use App\Services\AbuseGuard;
use App\Services\R2Multipart;
use App\Services\SecurityLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

require_once __DIR__.'/TransferFlowTest.php';

/** Conservazione per le autorità dei file segnalati. */
class HoldTest extends TestCase
{
    use RefreshDatabase;

    private FakeR2Multipart $r2;

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();
        config(['filedrop.chunk_size_bytes' => 5 * 1024 * 1024, 'services.turnstile.site_key' => null, 'services.turnstile.secret_key' => null,
            'admin.username' => 'titolare', 'admin.password_hash' => password_hash('Segreta-Lunga-123', PASSWORD_BCRYPT, ['cost' => 4]), 'admin.totp_secret' => '', 'admin.require_totp' => false]);
        $this->r2 = new FakeR2Multipart;
        $this->app->instance(R2Multipart::class, $this->r2);
        $this->base = '/'.config('admin.path');
    }

    private function ready(array $init = []): Transfer
    {
        $i = $this->postJson('/api/transfers/multipart/init', $init + ['size_bytes' => 12 * 1024 * 1024, 'encrypted_meta' => 'AbC', 'expiry_days' => 1])->assertCreated()->json();
        $this->postJson("/api/transfers/{$i['uuid']}/multipart/complete", ['upload_token' => $i['upload_token'], 'parts' => array_map(fn ($n) => ['PartNumber' => $n, 'ETag' => "e{$n}"], [1, 2, 3])])->assertOk();

        return Transfer::findOrFail($i['uuid']);
    }

    private function login(): void
    {
        $this->post($this->base.'/login', ['username' => 'titolare', 'password' => 'Segreta-Lunga-123'])->assertRedirect($this->base);
    }

    public function test_admin_holds_file_past_expiry_and_releases_it(): void
    {
        $t = $this->ready(['max_downloads' => 1]);
        $this->postJson("/t/{$t->uuid}/download")->assertOk();
        $this->postJson("/t/{$t->uuid}/report", ['reason' => 'csam'])->assertCreated();
        $this->login();

        $link = "{$this->base}/link/{$t->uuid}";
        $this->get($this->base.'/segnalazioni')->assertOk()->assertSee('Conferma e metti in quarantena');
        $this->post("{$link}/quarantena")->assertRedirect();
        $t->refresh();
        $this->assertTrue($t->isHeld() && $t->isDisabled());
        $this->get($link)->assertSee('Copia in corso');

        $this->artisan('app:preserve-held-transfers')->assertSuccessful();
        $key = "quarantine/{$t->uuid}/payload.enc";
        $this->assertSame($key, $t->fresh()->held_object_key);
        $this->assertSame($t->encryptedSizeBytes(), $this->r2->objects[$key]);
        $this->assertArrayNotHasKey($t->object_key, $this->r2->objects); // spostato: i link R2 già firmati non valgono più
        $this->postJson("/t/{$t->uuid}/download")->assertStatus(410);

        // R2 cancella l'originale; passa più di un anno: file, segnalazione e log del caso restano.
        $this->r2->delete($t->object_key);
        $other = AbuseReport::create(['transfer_uuid' => 'x', 'reason' => 'other', 'reporter_ip_hash' => 'h']);
        DB::table('security_log')->insert(['event' => 'download', 'ip' => '1.2.3.4', 'created_at' => now()]);
        $this->travel(400)->days();
        $this->artisan('app:prune-transfers')->assertSuccessful();
        app(SecurityLog::class)->prune();
        $this->assertNotNull($t->fresh());
        $this->assertArrayHasKey($key, $this->r2->objects);
        $this->assertSame([$t->uuid], AbuseReport::pluck('transfer_uuid')->all());
        $this->assertSame([$t->uuid], DB::table('security_log')->distinct()->pluck('transfer_uuid')->all());

        $this->login();
        $this->get($link)->assertSee('giorni minimi di legge sono passati');

        // Non si riattiva né si elimina per sbaglio.
        $this->post("{$link}/riattiva")->assertRedirect();
        $this->post($this->base.'/link', ['action' => 'delete', 'uuids' => [$t->uuid], 'confirm' => '1'])->assertRedirect();
        $this->artisan('transfers:nuke', ['transfer' => $t->uuid])->assertFailed();
        $this->artisan('app:disable-transfer', ['transfer' => $t->uuid, '--force' => true])->assertFailed();
        $this->artisan('app:disable-transfer', ['transfer' => $t->uuid, '--enable' => true])->assertFailed();
        $this->assertTrue($t->fresh()->isHeld() && $t->fresh()->isDisabled());
        $this->assertArrayHasKey($key, $this->r2->objects);

        $this->post("{$link}/elimina")->assertSessionHasErrors('confirm');
        $this->post("{$link}/elimina", ['confirm' => '1'])->assertRedirect();
        $this->assertArrayNotHasKey($key, $this->r2->objects);
        $this->assertNull(Transfer::find($t->uuid));
    }

    public function test_csam_is_kept_45_days_and_false_positive_restores_the_link(): void
    {
        $t = $this->ready(['expiry_days' => 3]);
        $this->postJson("/t/{$t->uuid}/report", ['reason' => 'csam'])->assertCreated();
        $this->login();
        $link = "{$this->base}/link/{$t->uuid}";

        // Non si elimina, né si chiude per aggirare il controllo.
        $this->post("{$link}/elimina", ['confirm' => '1'])->assertRedirect();
        $this->post("{$link}/chiudi")->assertRedirect();
        $this->assertSame(1, AbuseReport::where('status', 'open')->count());
        $this->post("{$link}/quarantena")->assertRedirect();
        $this->artisan('app:preserve-held-transfers')->assertSuccessful();
        $this->post("{$link}/elimina", ['confirm' => '1'])->assertRedirect();
        $this->assertTrue($t->fresh()->isHeld());
        $this->assertSame(3, DB::table('admin_audit_log')->where('outcome', 'refused')->count());

        $this->post("{$link}/falso-positivo", ['confirm' => '1'])->assertRedirect();
        $this->assertFalse($t->fresh()->isHeld() || $t->fresh()->isDisabled());
        $this->assertSame('false_positive', AbuseReport::first()->resolution);
        $this->postJson("/t/{$t->uuid}/download")->assertOk(); // scaricabile dalla posizione nuova
        // Alla scadenza il file esce anche dalla quarantena.
        $this->travel(4)->days();
        $this->artisan('app:prune-transfers')->assertSuccessful();
        $this->assertSame([], $this->r2->objects);
    }

    public function test_other_reasons_can_be_held_without_legal_minimum(): void
    {
        $t = $this->ready();
        $this->postJson("/t/{$t->uuid}/report", ['reason' => 'copyright'])->assertCreated();
        $this->login();
        $this->post("{$this->base}/link/{$t->uuid}/quarantena")->assertRedirect();
        $this->assertTrue($t->fresh()->isHeld());
        $this->get("{$this->base}/link/{$t->uuid}")->assertSee('Nessun termine fisso')->assertDontSee('45 giorni');
    }

    public function test_release_requires_login(): void
    {
        $t = $this->ready();
        app(AbuseGuard::class)->hold($t, 'test');
        $this->post("{$this->base}/link/{$t->uuid}/elimina", ['confirm' => '1'])->assertRedirect($this->base.'/login');
        $this->assertTrue($t->fresh()->isHeld());
    }

    public function test_auto_disable_holds_for_every_reason(): void
    {
        config(['filedrop.auto_disable_after_reports' => 2]);
        foreach (['csam', 'malware', 'phishing'] as $reason) {
            $t = $this->ready();
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])->postJson("/t/{$t->uuid}/report", ['reason' => $reason])->assertCreated();
            $this->assertFalse($t->fresh()->isHeld());
            $this->withServerVariables(['REMOTE_ADDR' => '10.9.0.2'])->postJson("/t/{$t->uuid}/report", ['reason' => 'phishing'])->assertCreated();
            $this->assertTrue($t->fresh()->isDisabled());
            $this->assertTrue($t->fresh()->isHeld());
        }
    }

    public function test_failed_copy_is_retried_and_missing_file_is_shown(): void
    {
        $t = $this->ready();
        app(AbuseGuard::class)->hold($t, 'test');
        $this->r2->copyFails = true;
        $this->artisan('app:preserve-held-transfers')->assertFailed();
        $this->assertNull($t->fresh()->held_object_key);
        $this->assertStringContainsString('nuovo tentativo', $t->fresh()->held_error);
        $this->r2->copyFails = false;
        $this->artisan('app:preserve-held-transfers')->assertSuccessful();
        $this->assertNotNull($t->fresh()->held_object_key);
        $this->assertNull($t->fresh()->held_error);

        $gone = $this->ready();
        app(AbuseGuard::class)->hold($gone, 'test');
        $this->r2->delete($gone->object_key);
        $this->artisan('app:preserve-held-transfers')->assertFailed();
        $this->artisan('app:preserve-held-transfers')->assertSuccessful(); // inutile riprovare
        $this->login();
        $this->get("{$this->base}/link/{$gone->uuid}")->assertSee('non è più su R2');
    }

    public function test_links_page_lists_dates_and_deletes(): void
    {
        $t = $this->ready();
        $expired = $this->ready();
        $held = $this->ready();
        app(AbuseGuard::class)->hold($held, 'test');
        $wiped = $this->ready();
        app(AbuseGuard::class)->disable($wiped, 'test', deleteObject: true);
        $url = "{$this->base}/link/{$t->uuid}/elimina";
        $this->post($url, ['confirm' => '1'])->assertRedirect($this->base.'/login');

        $this->login();
        $this->get($this->base.'/link')->assertOk()->assertSee($t->uuid);
        $this->get($this->base.'/link?filtro=quarantena')->assertSee($held->uuid)->assertDontSee($t->uuid);
        $this->get($this->base.'/link?filtro=cancellati')->assertSee($wiped->uuid)->assertDontSee($t->uuid);
        $this->post($url)->assertSessionHasErrors('confirm');

        // Una segnalazione aperta per abusi su minori impedisce la cancellazione.
        $report = AbuseReport::create(['transfer_uuid' => $t->uuid, 'reason' => 'csam', 'reporter_ip_hash' => 'h']);
        $this->post($url, ['confirm' => '1'])->assertRedirect();
        $this->assertNotNull($t->fresh());
        $report->update(['status' => AbuseReport::STATUS_RESOLVED, 'resolution' => 'false_positive']);

        $this->post($url, ['confirm' => '1'])->assertRedirect();
        $this->assertNull(Transfer::find($t->uuid));
        $this->assertArrayNotHasKey($t->object_key, $this->r2->objects);
        $this->get("/t/{$t->uuid}")->assertNotFound();
        $this->post($this->base.'/link', ['action' => 'delete', 'uuids' => [$held->uuid], 'confirm' => '1'])->assertRedirect();
        $this->assertNotNull($held->fresh());

        // Anche quelli scaduti restano in elenco con la data di cancellazione, poi spariscono.
        $this->travel(2)->days();
        $this->artisan('app:prune-transfers')->assertSuccessful();
        $this->login();
        $this->get($this->base.'/link?filtro=cancellati')->assertOk()->assertSee($t->uuid)->assertSee($expired->uuid)->assertSee($wiped->uuid)
            ->assertSee(now('Europe/Rome')->format('d/m/Y H:i'));
        $this->travel(32)->days();
        $this->artisan('app:prune-transfers')->assertSuccessful();
        $this->assertSame([$wiped->uuid], DB::table('deleted_transfers')->pluck('uuid')->all());
    }
}

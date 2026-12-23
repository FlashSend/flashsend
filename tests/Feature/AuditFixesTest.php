<?php

namespace Tests\Feature;

use App\Models\AbuseReport;
use App\Models\Transfer;
use App\Services\R2Multipart;
use App\Services\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

require_once __DIR__.'/TransferFlowTest.php';

/**
 * Regressioni dell'audit di sicurezza del 20/12/2026: ogni test riprende un PoC che
 * prima riusciva e ora deve fallire.
 */
class AuditFixesTest extends TestCase
{
    use RefreshDatabase;

    private FakeR2Multipart $r2;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.turnstile.site_key' => null, 'services.turnstile.secret_key' => null, 'filedrop.chunk_size_bytes' => 5 * 1024 * 1024]);
        $this->r2 = new FakeR2Multipart;
        $this->app->instance(R2Multipart::class, $this->r2);
    }

    private function init(string $ip, int $size, array $extra = [])
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson('/api/transfers/multipart/init', array_merge(['size_bytes' => $size, 'encrypted_meta' => 'AbC'], $extra));
    }

    private function ready(array $extra = [], string $ip = '10.0.0.1'): array
    {
        $i = $this->init($ip, 1000, $extra)->assertCreated()->json();
        $this->postJson("/api/transfers/{$i['uuid']}/multipart/complete", ['upload_token' => $i['upload_token'], 'parts' => [['PartNumber' => 1, 'ETag' => 'e1']]])->assertOk();

        return [Transfer::findOrFail($i['uuid']), $i];
    }

    /** A1: gli upload dichiarati e mai caricati restituiscono la quota dopo filedrop.stale_upload_minutes. */
    public function test_a1_stalled_uploads_give_back_global_quota(): void
    {
        config(['filedrop.traffic_limit_bytes' => 100 * 1024 ** 3]); // scenario dell'audit (tetto di allora)
        $max = (int) config('filedrop.max_size_bytes');
        $ids = [];
        foreach (['2001:db8:a::1', '2001:db8:b::1', '2001:db8:c::1'] as $ip) {
            $ids[] = $this->init($ip, $max)->assertCreated()->json('uuid');
        }
        $this->init('2001:db8:d::1', 10 * 1024 ** 3)->assertCreated();
        $this->init('198.51.100.20', 50 * 1024 ** 2)->assertStatus(429);

        // Uno degli upload carica davvero 2 parti: quei byte restano contati.
        $t = Transfer::findOrFail($ids[0]);
        $this->r2->partBytes[$t->r2_upload_id] = 2 * (5 * 1024 * 1024 + 28);

        $this->travel(31)->minutes();
        $this->artisan('app:release-stale-uploads')->assertSuccessful();

        // I 3 fermi sono annullati; quello con byte nuovi resta (va avanti).
        $this->assertSame(1, Transfer::count());
        $this->assertNotNull(Transfer::find($ids[0]));
        $this->assertCount(3, $this->r2->aborted);
        // Ora un utente legittimo può caricare di nuovo.
        $this->init('198.51.100.20', 50 * 1024 ** 2)->assertCreated();
    }

    /** A1: un upload che va avanti non viene toccato. */
    public function test_a1_progressing_upload_is_kept(): void
    {
        $i = $this->init('10.0.0.5', 50 * 1024 * 1024)->assertCreated()->json();
        $t = Transfer::findOrFail($i['uuid']);
        $this->travel(20)->minutes();
        $this->r2->partBytes[$t->r2_upload_id] = 5 * 1024 * 1024 + 28;
        $this->travel(15)->minutes();
        $this->artisan('app:release-stale-uploads')->assertSuccessful();   // primo campione dopo 35 min: è cresciuto
        $this->assertNotNull(Transfer::find($i['uuid']));
        $this->r2->partBytes[$t->r2_upload_id] = 2 * (5 * 1024 * 1024 + 28);
        $this->travel(10)->minutes();
        $this->artisan('app:release-stale-uploads')->assertSuccessful();
        $this->assertNotNull(Transfer::find($i['uuid']));
        $this->travel(31)->minutes();                                       // fermo da 31 minuti: quota restituita, si può riprendere
        $this->artisan('app:release-stale-uploads')->assertSuccessful();
        $this->assertNotNull(Transfer::find($i['uuid']));
        $this->assertTrue(app(\App\Services\UploadQuota::class)->isParked($i['uuid']));
        $this->travel(23)->hours();                                         // mai ripreso: eliminato dopo 24 ore dall'inizio
        $this->artisan('app:prune-transfers')->assertSuccessful();
        $this->assertNull(Transfer::find($i['uuid']));
    }

    /** A1: annullare restituisce solo la parte non caricata. */
    public function test_a1_abort_releases_only_unused_bytes(): void
    {
        config(['filedrop.daily_upload_limit_per_ip_bytes' => 100 * 1024 * 1024, 'filedrop.traffic_limit_bytes' => 0]);
        $i = $this->init('10.0.0.6', 100 * 1024 * 1024)->assertCreated()->json();
        $t = Transfer::findOrFail($i['uuid']);
        $this->r2->partBytes[$t->r2_upload_id] = 40 * 1024 * 1024;
        $this->postJson("/api/transfers/{$i['uuid']}/multipart/abort", ['upload_token' => $i['upload_token']])->assertNoContent();

        $this->init('10.0.0.6', 60 * 1024 * 1024)->assertCreated();
        $this->init('10.0.0.6', 1024 * 1024)->assertStatus(422);
    }

    /** M2: stessa /64 = stesso limite. */
    public function test_m2_ipv6_64_shares_per_ip_limit(): void
    {
        config(['filedrop.traffic_limit_bytes' => 0]);
        $max = (int) config('filedrop.max_size_bytes');
        $this->init('2001:db8:1:2::a', $max)->assertCreated();
        $this->init('2001:db8:1:2::b', $max)->assertStatus(422);
        $this->init('2001:db8:1:3::a', $max)->assertCreated();
    }

    /** M1: segnalazioni per /48 e disattivazione automatica solo per i motivi gravi. */
    public function test_m1_reports_need_distinct_networks_and_serious_reason(): void
    {
        [$t] = $this->ready();
        $url = "/t/{$t->uuid}/report";
        foreach (['2001:db8:5:1::a', '2001:db8:5:2::b'] as $ip) {
            $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson($url, ['reason' => 'copyright']);
        }
        $this->assertSame(1, AbuseReport::count()); // stessa /48 = una sola segnalazione

        foreach (['10.1.0.1', '10.2.0.1', '10.3.0.1'] as $ip) {
            $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson($url, ['reason' => 'copyright'])->assertCreated();
        }
        $this->assertFalse($t->fresh()->isDisabled()); // motivo non grave: decide il gestore

        foreach (['10.4.0.1', '10.5.0.1', '10.6.0.1'] as $ip) {
            $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson($url, ['reason' => 'malware'])->assertCreated();
        }
        $this->assertTrue($t->fresh()->isDisabled());
    }

    /** M3: niente tetto per transfer valido per tutti. */
    public function test_m3_many_requests_do_not_block_the_real_recipient(): void
    {
        [$t] = $this->ready();
        for ($i = 0; $i < 60; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.'.intdiv($i, 10)])->postJson("/t/{$t->uuid}/download");
        }
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])->postJson("/t/{$t->uuid}/download")->assertOk();
    }

    /** M3: 20 password errate da una connessione non bloccano il destinatario. */
    public function test_m3_password_lockout_only_hits_attacker(): void
    {
        [$t] = $this->ready(['password' => 'segreto123']);
        $guard = app(\App\Services\PasswordGuard::class);
        for ($i = 0; $i < 20; $i++) {
            $guard->recordFailure($t, '203.0.113.66');
        }
        $this->assertNotNull($guard->lockedFor($t, '203.0.113.66'));
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
            ->postJson("/t/{$t->uuid}/download", ['password' => 'segreto123'])->assertOk();
    }

    /** M4: URL firmati brevi. */
    public function test_m4_short_signed_url_ttl(): void
    {
        $this->assertLessThanOrEqual(5, config('filedrop.part_url_ttl_minutes'));
        $this->assertLessThanOrEqual(5, config('filedrop.download_url_ttl_minutes'));
    }

    /** B2: senza il token derivato dalla chiave non si consuma il download. */
    public function test_b2_download_needs_token_derived_from_key(): void
    {
        $token = str_repeat('A', 43);
        [$t] = $this->ready(['max_downloads' => 1, 'download_token' => $token]);
        $this->postJson("/t/{$t->uuid}/download")->assertStatus(403);
        $this->postJson("/t/{$t->uuid}/download", ['download_token' => str_repeat('B', 43)])->assertStatus(403);
        $this->assertSame(0, $t->fresh()->download_count);
        $this->postJson("/t/{$t->uuid}/download", ['download_token' => $token])->assertOk();
        $this->assertSame(1, $t->fresh()->download_count);
    }

    /** B2: i transfer creati prima del token funzionano come prima. */
    public function test_b2_old_transfers_without_token_still_work(): void
    {
        [$t] = $this->ready();
        $this->postJson("/t/{$t->uuid}/download")->assertOk();
    }

    /** B3: il mittente non cancella un file disattivato; il prune lo conserva. */
    public function test_b3_disabled_transfer_is_kept(): void
    {
        [$t, $i] = $this->ready();
        app(\App\Services\AbuseGuard::class)->disable($t, 'test', deleteObject: false);
        $this->postJson("/api/transfers/{$t->uuid}/delete", ['upload_token' => $i['upload_token']])->assertStatus(409);
        $this->assertArrayHasKey($t->object_key, $this->r2->objects);

        $this->travel(5)->days();
        $this->artisan('app:prune-transfers')->assertSuccessful();
        $this->assertNotNull(Transfer::find($t->uuid));
        $this->travel(90)->days();
        $this->artisan('app:prune-transfers')->assertSuccessful();
        $this->assertNull(Transfer::find($t->uuid));
    }

    /** B5: con il TOTP serve il codice e non c'è il blocco globale. */
    public function test_b5_admin_totp(): void
    {
        $secret = Totp::generateSecret();
        config(['admin.password_hash' => bcrypt('password-lunga-1'), 'admin.username' => 'titolare', 'admin.totp_secret' => $secret]);
        $url = '/'.config('admin.path').'/login';
        $this->get($url)->assertOk()->assertSee('name="code"', false);

        $this->post($url, ['username' => 'titolare', 'password' => 'password-lunga-1', 'code' => '000000'])->assertSessionHasErrors('username');
        $this->post($url, ['username' => 'titolare', 'password' => 'password-lunga-1', 'code' => Totp::code($secret, intdiv(time(), 30))])
            ->assertRedirect(route('admin.dashboard'));
        // Lo stesso codice non vale due volte.
        $this->assertFalse(Totp::verify($secret, Totp::code($secret, intdiv(time(), 30))));
    }

    /** B6: il feedback accetta solo JSON dal nostro sito. */
    public function test_b6_feedback_only_json_from_our_origin(): void
    {
        $this->post('/api/feedback', ['positive' => 1])->assertStatus(415);
        $this->withHeader('Origin', 'https://evil.example')->postJson('/api/feedback', ['positive' => true])->assertStatus(403);
        $this->flushHeaders();
        config(['app.url' => 'https://flashsend.it']);
        $this->withHeader('Origin', 'https://www.flashsend.it')->postJson('/api/feedback', ['positive' => true])->assertCreated();
        $this->flushHeaders();
        $this->postJson('/api/feedback', ['positive' => true])->assertCreated();
    }

    public function test_global_daily_limit_is_one_terabyte_and_shown_everywhere(): void
    {
        $this->assertSame(1024 ** 4, (int) config('filedrop.traffic_limit_bytes'));
        $this->assertSame('1 TB', \App\Support\Size::label(1024 ** 4));
        $this->assertSame('30 GB', \App\Support\Size::label(30 * 1024 ** 3));

        $this->get('/sicurezza')->assertOk()->assertSee('1 TB di caricamenti al giorno')->assertDontSee('100 GB');
        $this->get('/')->assertOk()->assertSee('al massimo 1 TB di caricamenti al giorno', false)->assertDontSee('100 GB');
        $this->withHeader('Accept-Language', 'en')->get('/?lang=en')->assertOk()->assertSee('at most 1 TB of uploads per day', false);
        $this->get('/alternativa-wetransfer')->assertOk()->assertSee('fino a 1 TB di caricamenti al giorno');
        $this->get('/inviare-file-grandi-gratis')->assertOk()->assertSee('al massimo 1 TB di caricamenti al giorno');
    }
}

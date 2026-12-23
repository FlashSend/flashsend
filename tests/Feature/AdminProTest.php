<?php

namespace Tests\Feature;

use App\Models\AbuseReport;
use App\Models\BlockedUploader;
use App\Models\Transfer;
use App\Services\Admin\AuditLog;
use App\Services\Admin\TwoFactor;
use App\Services\BanList;
use App\Services\R2Multipart;
use App\Services\SecurityLog;
use App\Services\Totp;
use App\Services\TrafficCap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

require_once __DIR__.'/TransferFlowTest.php';

/** Secondo fattore, accesso limitato, tetto del traffico, ban, pacchetto per le autorità. */
class AdminProTest extends TestCase
{
    use RefreshDatabase;

    private FakeR2Multipart $r2;

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();
        config(['filedrop.chunk_size_bytes' => 5 * 1024 * 1024, 'services.turnstile.site_key' => null, 'services.turnstile.secret_key' => null,
            'admin.username' => 'titolare', 'admin.password_hash' => password_hash('Segreta-Lunga-123', PASSWORD_BCRYPT, ['cost' => 4]), 'admin.totp_secret' => '']);
        $this->r2 = new FakeR2Multipart;
        $this->app->instance(R2Multipart::class, $this->r2);
        $this->base = '/'.config('admin.path');
    }

    private function ready(int $size = 1000, string $ip = '10.0.0.1'): Transfer
    {
        $i = $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/transfers/multipart/init', ['size_bytes' => $size, 'encrypted_meta' => 'AbC', 'expiry_days' => 1])->assertCreated()->json();
        $this->postJson("/api/transfers/{$i['uuid']}/multipart/complete", ['upload_token' => $i['upload_token'], 'parts' => [['PartNumber' => 1, 'ETag' => 'e1']]])->assertOk();

        return Transfer::findOrFail($i['uuid']);
    }

    private function login(array $extra = [])
    {
        return $this->post($this->base.'/login', ['username' => 'titolare', 'password' => 'Segreta-Lunga-123'] + $extra);
    }

    private function loginWithout2fa(): void
    {
        config(['admin.require_totp' => false]);
        $this->login()->assertRedirect($this->base);
    }

    public function test_two_factor_is_mandatory_and_recovery_codes_work_once(): void
    {
        $this->login()->assertRedirect($this->base);
        foreach (['', '/link', '/live', '/registro'] as $page) {
            $this->get($this->base.$page)->assertRedirect($this->base.'/secondo-fattore');
        }
        $this->post($this->base.'/ip-bloccati', ['network' => '1.2.3.4', 'days' => 1])->assertRedirect($this->base.'/secondo-fattore');
        $this->assertSame(0, BlockedUploader::count());

        $this->get($this->base.'/secondo-fattore')->assertOk()->assertSee('otpauth://', false);
        $secret = Crypt::decryptString(session('admin.totp_pending'));
        $this->post($this->base.'/secondo-fattore', ['code' => '000000'])->assertSessionHasErrors('code');
        $page = $this->post($this->base.'/secondo-fattore', ['code' => Totp::code($secret, intdiv(time(), 30))])->assertOk();
        preg_match_all('/<li>([a-z0-9]{5}-[a-z0-9]{5})<\/li>/', $page->getContent(), $m);
        $this->assertCount(8, $m[1]);
        $this->assertStringNotContainsString($secret, (string) json_encode(DB::table('admin_two_factor')->first()));
        $this->get($this->base)->assertOk(); // la sessione resta valida

        $this->post($this->base.'/logout');
        $this->login()->assertSessionHasErrors('username');
        $this->login(['code' => $m[1][0]])->assertRedirect($this->base);
        $this->post($this->base.'/logout');
        $this->login(['code' => $m[1][0]])->assertSessionHasErrors('username'); // già usato
        $this->login(['code' => Totp::code($secret, intdiv(time(), 30) + 1)])->assertRedirect($this->base);
        $this->assertSame(7, app(TwoFactor::class)->recoveryCodesLeft());

        // Ripristino da terminale: la sessione aperta decade.
        $this->artisan('app:admin-totp', ['--off' => true])->assertSuccessful();
        $this->get($this->base)->assertRedirect($this->base.'/login');
    }

    public function test_idle_session_expires_and_live_refresh_does_not_extend_it(): void
    {
        $this->loginWithout2fa();
        $seen = time() - 14 * 60;
        $this->withSession(['admin.last_seen' => $seen])->get($this->base.'/live')->assertOk()->assertSee('Caricamenti totali di oggi');
        $this->assertSame($seen, session('admin.last_seen'));
        $this->withSession(['admin.last_seen' => time() - 16 * 60])->get($this->base)->assertRedirect($this->base.'/login');
    }

    public function test_admin_can_be_limited_to_ips_and_cloudflare_access(): void
    {
        config(['admin.allowed_ips' => ['203.0.113.0/24']]);
        $this->get($this->base.'/login')->assertNotFound();
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->get($this->base.'/login')->assertOk();
        config(['admin.allowed_ips' => [], 'admin.access_team_domain' => 'team.cloudflareaccess.com']);
        $this->get($this->base.'/login')->assertNotFound(); // configurazione a metà: chiuso
        config(['admin.access_audience' => 'aud-1']);

        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        $cert = openssl_csr_sign(openssl_csr_new(['commonName' => 'x'], $key), null, $key, 1);
        openssl_x509_export($cert, $pem);
        Cache::put('cf-access-certs:team.cloudflareaccess.com', ['k1' => $pem], 60);
        $b64 = fn ($d) => rtrim(strtr(base64_encode($d), '+/', '-_'), '=');
        $jwt = function (array $claims, string $alg = 'RS256') use ($key, $b64) {
            $body = $b64(json_encode(['alg' => $alg, 'kid' => 'k1'])).'.'.$b64(json_encode($claims + ['aud' => ['aud-1'], 'iss' => 'https://team.cloudflareaccess.com', 'exp' => time() + 60]));
            openssl_sign($body, $sig, $key, OPENSSL_ALGO_SHA256);

            return $body.'.'.$b64($sig);
        };
        $get = fn (string $token) => $this->withHeader('Cf-Access-Jwt-Assertion', $token)->get($this->base.'/login');
        $get($jwt([]))->assertOk();
        $get('inventato')->assertNotFound();
        $get($jwt(['aud' => ['altra']]))->assertNotFound();
        $get($jwt(['exp' => time() - 1]))->assertNotFound();
        $get($jwt([], 'none'))->assertNotFound();
        $get(substr($jwt([]), 0, -6).'AAAAAA')->assertNotFound();
    }

    public function test_traffic_cap_counts_uploads_and_downloads(): void
    {
        config(['filedrop.traffic_limit_bytes' => 3000, 'filedrop.traffic_count' => 'both']);
        $cap = app(TrafficCap::class);
        $t = $this->ready();
        $this->postJson("/t/{$t->uuid}/download")->assertOk();
        $this->postJson("/t/{$t->uuid}/download")->assertOk();
        $this->assertSame([1000, 2000, 3000, 100], array_values(array_intersect_key($cap->status(), array_flip(['upload', 'download', 'used', 'alert']))));

        // Oltre il tetto: né download né upload, e il download rifiutato non viene contato.
        $this->postJson("/t/{$t->uuid}/download")->assertStatus(429)->assertJsonPath('message', $cap->message());
        $this->assertStringContainsString('alle 00:00, ora italiana', $cap->message());
        $this->assertSame(2, $t->fresh()->download_count);
        $this->postJson('/api/transfers/multipart/init', ['size_bytes' => 1, 'encrypted_meta' => 'x'])->assertStatus(429)->assertJsonPath('code', 'traffic_limit')->assertJsonStructure(['resets_at']);
        $this->withHeader('Accept-Language', 'en')->postJson("/t/{$t->uuid}/download")->assertStatus(429)->assertJsonFragment(['message' => (function () use ($cap) {
            app()->setLocale('en');

            return $cap->message();
        })()]);
        $this->withHeader('Accept-Language', 'it');
        $this->assertSame(3, DB::table('security_log')->where('event', 'traffic_limit')->count());

        $this->loginWithout2fa();
        $this->get($this->base)->assertOk()->assertSee('Tetto del traffico raggiunto');
        $this->post($this->base.'/traffico/tetto', ['gb' => 1])->assertRedirect();
        $this->postJson("/t/{$t->uuid}/download")->assertOk();
        $this->post($this->base.'/traffico/tetto', ['gb' => ''])->assertRedirect();
        $this->postJson("/t/{$t->uuid}/download")->assertStatus(429);
        $this->post($this->base.'/traffico/azzera')->assertSessionHasErrors('confirm');
        $this->post($this->base.'/traffico/azzera', ['confirm' => '1'])->assertRedirect();
        $this->assertSame(0, $cap->status()['used']);
        $this->get($this->base)->assertDontSee('Tetto del traffico raggiunto');
        $this->assertSame(['traffic_limit', 'traffic_limit', 'traffic_reset'], DB::table('admin_audit_log')->where('action', 'like', 'traffic%')->orderBy('id')->pluck('action')->all());

        // Il periodo dopo riparte da zero e il tetto temporaneo decade.
        $cap->overrideLimit(10);
        $this->travel(1)->days();
        $this->assertSame([0, 3000], [$cap->status()['used'], $cap->status()['limit']]);
    }

    public function test_by_default_only_uploads_count(): void
    {
        config(['filedrop.traffic_limit_bytes' => 1000]);
        $this->assertSame('upload', config('filedrop.traffic_count'));
        $t = $this->ready();
        foreach ([1, 2, 3] as $n) {
            $this->postJson("/t/{$t->uuid}/download")->assertOk();
        }
        $this->assertSame([1000, 3000], [app(TrafficCap::class)->status()['used'], app(TrafficCap::class)->status()['download']]);
        $message = $this->postJson('/api/transfers/multipart/init', ['size_bytes' => 1, 'encrypted_meta' => 'x'])->assertStatus(429)->json('message');
        $this->assertStringContainsString('limite di caricamenti', $message);
        $this->postJson("/t/{$t->uuid}/download")->assertOk(); // anche con il tetto raggiunto

        config(['filedrop.traffic_limit_bytes' => 1024 ** 4]);
        foreach (['/sicurezza', '/termini', '/', '/alternativa-wetransfer', '/inviare-file-grandi-gratis'] as $page) {
            $this->get($page)->assertOk()->assertSee('1 TB di caricamenti al giorno')->assertDontSee('di traffico');
        }
        $this->withHeader('Accept-Language', 'en');
        foreach (['/sicurezza', '/termini', '/'] as $page) {
            $html = $this->get($page)->assertOk()->assertSee('1 TB of uploads per day')->getContent();
            // Il dizionario delle traduzioni nello <script> contiene tutte le frasi: conta solo il testo visibile.
            $this->assertStringNotContainsString('of traffic', preg_replace('#<script\b.*?</script>#s', '', $html));
        }
    }

    public function test_traffic_cap_modes_alerts_and_release(): void
    {
        config(['filedrop.traffic_limit_bytes' => 1000, 'filedrop.traffic_count' => 'upload', 'filedrop.traffic_period' => 'monthly']);
        $cap = app(TrafficCap::class);
        $this->assertSame(now('Europe/Rome')->format('Y-m'), TrafficCap::period());
        $this->assertSame('01 00:00', TrafficCap::resetsAt()->format('d H:i'));
        $this->assertNotNull($cap->take(TrafficCap::DOWNLOAD, 5000)); // contati, mai bloccati
        $receipt = $cap->take(TrafficCap::UPLOAD, 800);
        $this->assertSame([800, 80], [$cap->status()['used'], $cap->status()['alert']]);
        $cap->take(TrafficCap::UPLOAD, 150);
        $this->assertSame(95, $cap->status()['alert']);
        $cap->release($receipt, 800);
        $this->assertSame(150, $cap->status()['used']);
        $cap->reset();
        $cap->take(TrafficCap::UPLOAD, 100);
        $cap->release($receipt, 800); // ricevuta di prima dell'azzeramento: non tocca il nuovo conteggio
        $this->assertSame(100, $cap->status()['used']);
    }

    public function test_bans_cover_networks_and_expire(): void
    {
        $bans = app(BanList::class);
        $this->assertSame('203.0.112.0/22', $bans->add('203.0.113.77/22', 'x', 7)->network);
        $this->assertSame('2001:db8:1:2::/64', $bans->add('2001:db8:1:2::5', 'x', 0)->network);
        foreach (['203.0.115.9' => true, '203.0.116.1' => false, '2001:db8:1:2:9::1' => true, '2001:db8:1:3::1' => false] as $ip => $banned) {
            $this->assertSame($banned, $bans->isBanned($ip), $ip);
        }
        BlockedUploader::create(['ip_hash' => \App\Services\AbuseGuard::hashIp('9.9.9.9')]); // blocco del vecchio tipo
        $this->assertTrue($bans->isBanned('9.9.9.9'));
        $this->travel(8)->days();
        $this->assertFalse($bans->isBanned('203.0.115.9'));
        $bans->prune();
        $this->assertSame(2, BlockedUploader::count());

        $this->loginWithout2fa();
        foreach (['0.0.0.0/0', '10.0.0.0/8', 'pippo', '1.2.3.4/33', '2001:db8::/16', '1.2.3.4/'] as $bad) {
            $this->post($this->base.'/ip-bloccati', ['network' => $bad, 'days' => 1])->assertSessionHasErrors('network');
        }
    }

    public function test_evidence_package_and_encrypted_copy(): void
    {
        $t = $this->ready(1000, '198.51.100.7');
        AbuseReport::create(['transfer_uuid' => $t->uuid, 'reason' => 'phishing', 'details' => '=CMD()', 'reporter_ip_hash' => 'h']);
        $url = "{$this->base}/link/{$t->uuid}";
        $this->get("{$url}/pacchetto")->assertRedirect($this->base.'/login');
        $this->loginWithout2fa();
        $this->get("{$url}/copia-cifrata")->assertNotFound();

        $path = tempnam(sys_get_temp_dir(), 'zip');
        file_put_contents($path, $this->get("{$url}/pacchetto")->assertOk()->getContent());
        exec('python3 -I -c '.escapeshellarg('import zipfile,sys,hashlib
z=zipfile.ZipFile(sys.argv[1]); assert z.testzip() is None
for l in z.read("SHA256SUMS.txt").decode().splitlines():
    h,n=l.split("  "); assert hashlib.sha256(z.read(n)).hexdigest()==h
print(z.read("log.csv").decode("utf-8-sig")+z.read("segnalazioni.csv").decode("utf-8-sig")+z.read("caso.json").decode())').' '.escapeshellarg($path), $out, $code);
        unlink($path);
        $out = implode("\n", $out);
        $this->assertSame(0, $code);
        $this->assertStringContainsString('198.51.100.7', $out);
        $this->assertStringContainsString("'=CMD()", $out);
        $this->assertStringContainsString($t->uuid, $out);
        $this->assertStringNotContainsString('AbC', $out); // nemmeno i metadati cifrati

        $this->post("{$url}/quarantena");
        $this->artisan('app:preserve-held-transfers');
        $this->get("{$url}/copia-cifrata")->assertRedirectContains('quarantine/');
        $this->assertSame(['export', 'hold', 'download_copy'], DB::table('admin_audit_log')->where('action', '!=', 'login')->orderBy('id')->pluck('action')->all());
    }

    public function test_table_filters_sorting_and_bulk_actions(): void
    {
        $small = $this->ready(10);
        $big = $this->ready(5000);
        $csam = $this->ready(20);
        AbuseReport::create(['transfer_uuid' => $csam->uuid, 'reason' => 'csam', 'reporter_ip_hash' => 'h']);
        $this->loginWithout2fa();
        $this->get($this->base.'/link?ordina=dimensione')->assertSeeInOrder([$big->uuid, $csam->uuid, $small->uuid]);
        $this->get($this->base.'/link?ordina=dimensione&verso=su')->assertSeeInOrder([$small->uuid, $csam->uuid, $big->uuid]);
        $this->get($this->base.'/link?filtro=segnalati')->assertSee($csam->uuid)->assertDontSee($big->uuid);
        $this->get($this->base.'/link?ordina=uuid;drop&filtro=x&cerca=%25')->assertOk();
        $this->get($this->base.'/link/'.$big->uuid)->assertOk()->assertSee('10.0.0.1');

        $all = [$small->uuid, $big->uuid, $csam->uuid];
        $this->post($this->base.'/link', ['action' => 'disable', 'uuids' => $all])->assertSessionHasErrors('confirm');
        $this->post($this->base.'/link', ['action' => 'disable', 'uuids' => $all, 'confirm' => '1']);
        $this->assertSame(3, Transfer::whereNotNull('disabled_at')->count());
        $this->post($this->base.'/link', ['action' => 'delete', 'uuids' => $all, 'confirm' => '1'])->assertRedirect();
        $this->assertSame([$csam->uuid], Transfer::pluck('uuid')->all());
    }

    public function test_logs_drop_ips_after_30_days(): void
    {
        $this->loginWithout2fa();
        $this->assertNotNull(DB::table('admin_audit_log')->value('ip'));
        $this->travel(30)->days();
        $this->travel(1)->minutes();
        app(AuditLog::class)->prune();
        app(SecurityLog::class)->prune();
        $this->assertSame([null], DB::table('admin_audit_log')->pluck('ip')->all());
        $this->assertSame(0, DB::table('security_log')->count());
    }

    public function test_storage_tasks_and_feedback(): void
    {
        config(['queue.default' => 'sync']);
        \App\Models\Feedback::create(['positive' => true, 'comment' => 'Bello', 'context' => 'upload']);
        $this->loginWithout2fa();
        $this->post($this->base.'/r2/orfani', ['confirm' => '1'])->assertSessionHas('status', fn ($s) => str_contains($s, 'non avviata'));
        $this->post($this->base.'/r2/controlla')->assertRedirect();
        $this->assertNotNull(\App\Services\StorageReconciler::lastReport());
        $this->post($this->base.'/r2/scaduti')->assertRedirect();
        $this->post($this->base.'/code/riprova')->assertRedirect();
        $this->post($this->base.'/feedback/1')->assertRedirect();
        $this->get($this->base.'/feedback')->assertDontSee('Bello');
        $this->get($this->base.'/feedback?vista=tutti')->assertSee('Bello');
    }
}

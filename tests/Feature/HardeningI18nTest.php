<?php

namespace Tests\Feature;

use App\Models\AbuseReport;
use App\Models\Transfer;
use App\Services\R2Multipart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

require_once __DIR__.'/TransferFlowTest.php';

/** HTTPS, SQLite WAL, CSP senza eval, lingue, avvisi, transfers:nuke. */
class HardeningI18nTest extends TestCase
{
    use RefreshDatabase;

    private FakeR2Multipart $r2;

    protected function setUp(): void
    {
        parent::setUp();
        config(['filedrop.chunk_size_bytes' => 5 * 1024 * 1024, 'services.turnstile.site_key' => null, 'services.turnstile.secret_key' => null]);
        $this->r2 = new FakeR2Multipart;
        $this->app->instance(R2Multipart::class, $this->r2);
    }

    private function readyTransfer(): Transfer
    {
        $i = $this->postJson('/api/transfers/multipart/init', ['size_bytes' => 12 * 1024 * 1024, 'encrypted_meta' => 'AbC', 'expiry_days' => 1])->assertCreated()->json();
        $parts = array_map(fn ($n) => ['PartNumber' => $n, 'ETag' => "e{$n}"], [1, 2, 3]);
        $this->postJson("/api/transfers/{$i['uuid']}/multipart/complete", ['upload_token' => $i['upload_token'], 'parts' => $parts])->assertOk();

        return Transfer::findOrFail($i['uuid']);
    }

    public function test_http_redirects_to_https_in_production_only_for_public_hosts(): void
    {
        $this->app['env'] = 'production';
        config(['app.url' => 'https://flashsend.it']);

        $this->get('http://flashsend.it/termini?x=1')->assertStatus(301)->assertRedirect('https://flashsend.it/termini?x=1');
        $this->get('http://www.flashsend.it/')->assertStatus(301)->assertRedirect('https://www.flashsend.it/');
        // Host estraneo nell'header Host: rifiutato (TrustHosts), quindi niente open redirect.
        $this->get('http://evil.example/')->assertStatus(400);
        // Prove locali e health check: nessun redirect.
        $this->get('http://127.0.0.1/termini')->assertOk();
        $this->get('http://flashsend.it/up')->assertOk();
        // Già in HTTPS: nessun loop.
        $this->get('https://flashsend.it/termini')->assertOk();
        // Dietro Cloudflare Tunnel: http da 127.0.0.1 con X-Forwarded-Proto https, nessun loop.
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-Port' => '443'])
            ->get('http://flashsend.it/termini')->assertOk();

        // Dietro il tunnel: X-Forwarded-Proto dal proxy fidato (127.0.0.1).
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-For' => '203.0.113.9'])
            ->get('http://flashsend.it/termini')->assertOk()->assertHeader('Strict-Transport-Security');
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeaders(['X-Forwarded-Proto' => 'http'])
            ->get('http://flashsend.it/termini')->assertStatus(301);
    }

    public function test_no_redirect_outside_production(): void
    {
        $this->get('http://flashsend.it/termini')->assertOk();
    }

    public function test_sqlite_pragmas_configured(): void
    {
        $cfg = config('database.connections.sqlite');
        $this->assertSame('wal', $cfg['journal_mode']);
        $this->assertSame('normal', $cfg['synchronous']);
        $this->assertGreaterThanOrEqual(10000, $cfg['busy_timeout']);
        // Su un file vero (non :memory:) il PRAGMA è davvero WAL.
        $file = tempnam(sys_get_temp_dir(), 'fs').'.sqlite';
        touch($file);
        config(['database.connections.walcheck' => array_merge($cfg, ['database' => $file])]);
        $this->assertSame('wal', strtolower((string) DB::connection('walcheck')->selectOne('PRAGMA journal_mode')->journal_mode));
        $this->assertSame(1, (int) DB::connection('walcheck')->selectOne('PRAGMA synchronous')->synchronous); // 1 = NORMAL
        $this->assertGreaterThanOrEqual(10000, (int) DB::connection('walcheck')->selectOne('PRAGMA busy_timeout')->timeout);
        DB::purge('walcheck');
    }

    public function test_csp_has_no_unsafe_eval_and_no_cdn_scripts(): void
    {
        $res = $this->get('/')->assertOk();
        $csp = $res->headers->get('Content-Security-Policy');
        $this->assertStringNotContainsString('unsafe-eval', $csp);
        $this->assertStringNotContainsString('cdn.jsdelivr.net', $csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $res->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertSee('js/vendor/alpine-csp-3.17.6.min.js', false)
            ->assertSee('css/app.css', false)
            ->assertDontSee('tailwindcss/browser', false);
        if (is_file(public_path('css/app.css'))) {
            $this->assertStringNotContainsString("style-src 'self' 'unsafe-inline'", $csp);
            $this->assertStringContainsString("style-src-attr 'unsafe-inline'", $csp);
        }
    }

    public function test_locale_detection_and_switch(): void
    {
        // Nessuna preferenza: inglese.
        $this->withHeader('Accept-Language', '')->get('/')->assertSee('<html lang="en"', false)->assertSee('For files nobody else should read.');
        // Browser italiano.
        $this->withHeader('Accept-Language', 'it-IT,it;q=0.9,en;q=0.8')->get('/')->assertSee('<html lang="it"', false)->assertSee('Per i file che nessun altro deve leggere.');
        // Lingua non supportata con l'italiano come seconda scelta.
        $this->withHeader('Accept-Language', 'de-DE,de;q=0.9,it;q=0.5')->get('/')->assertSee('<html lang="it"', false);
        // Valore non valido ignorato.
        $this->withHeader('Accept-Language', 'it')->get('/?lang=xx')->assertSee('<html lang="it"', false);
        // Scelta manuale: ?lang=en vince sul browser e imposta il cookie.
        $res = $this->withHeader('Accept-Language', 'it')->get('/?lang=en')->assertSee('<html lang="en"', false);
        $res->assertCookie('locale', 'en', false);
        $this->withUnencryptedCookie('locale', 'en')->withHeader('Accept-Language', 'it')->get('/')->assertSee('<html lang="en"', false);
        // Selettore e hreflang.
        $this->withHeader('Accept-Language', 'en')->get('/')->assertSee('hreflang="it"', false)->assertSee('lang=it', false)->assertHeader('Content-Language', 'en');
    }

    public function test_italian_seo_pages_stay_italian(): void
    {
        $slug = array_key_first(config('seo.pages'));
        $this->withHeader('Accept-Language', 'en-US')->get('/'.$slug)->assertOk()->assertSee('<html lang="it"', false)->assertSee('data-lang-switch', false);
        $this->withUnencryptedCookie('locale', 'en')->get('/'.$slug)->assertOk()->assertSee('<html lang="it"', false);
    }

    public function test_english_pages_and_request_alias(): void
    {
        $en = ['Accept-Language' => 'en'];
        $this->withHeaders($en)->get('/termini')->assertOk()->assertSee('Terms of Service')->assertSee('abuse@flashsend.it');
        $this->withHeaders($en)->get('/privacy')->assertOk()->assertSee('Privacy policy');
        $this->withHeaders($en)->get('/cookie')->assertOk()->assertSee('Cookie policy');
        $this->withHeaders($en)->get('/segnalazioni')->assertOk()->assertSee('How to report');
        $this->withHeaders($en)->get('/sicurezza')->assertOk()->assertSee('how to verify it');
        $this->withHeaders($en)->get('/request')->assertOk()->assertSee('Ask anyone for a file.');
        $this->get('/richiedi')->assertOk()->assertSee('Chiedi un file a chiunque.');
        // Footer: contatto abusi sempre visibile.
        $this->get('/')->assertSee('mailto:abuse@flashsend.it', false);
    }

    public function test_api_messages_follow_language_cookie(): void
    {
        $this->withUnencryptedCookie('locale', 'en')->withCredentials()
            ->postJson('/api/transfers/multipart/init', ['size_bytes' => 10, 'encrypted_meta' => 'x', 'password' => 'abc'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.password.0', 'The password must be at least 8 characters long.');
    }

    public function test_download_page_has_executable_warning_preview_limit_and_translations(): void
    {
        config(['filedrop.preview_max_bytes' => 50 * 1024 * 1024]);
        $t = $this->readyTransfer();
        $this->get("/t/{$t->uuid}")->assertOk()
            ->assertSee('Attenzione: file eseguibile')
            ->assertSee('Anteprima non disponibile per file superiori a 50 MB')
            ->assertSee('52428800', false)
            ->assertSee('i18n-strings', false);
        $this->withHeader('Accept-Language', 'en')->get("/t/{$t->uuid}")->assertOk()
            ->assertSee('Warning: executable file')
            ->assertSee('Preview not available for files over 50 MB')
            ->assertSee('Phishing or scam');
    }

    public function test_donate_url_env_names(): void
    {
        config(['filedrop.donate_url' => 'https://ko-fi.com/test']);
        $this->get('/')->assertSee('https://ko-fi.com/test', false)->assertSee('noopener noreferrer', false)
            ->assertSee('Se vuoi aiutare a pagare lo storage R2')->assertSee('Sostienimi su Ko-fi');
        $this->withHeader('Accept-Language', 'en')->get('/?lang=en')->assertSee('Support me on Ko-fi');
    }

    public function test_refused_parts_message_is_translated(): void
    {
        $this->app->instance(R2Multipart::class, new class extends FakeR2Multipart
        {
            public function complete(string $key, string $uploadId, array $parts): void
            {
                throw new \Aws\Exception\AwsException('rifiutato', new \Aws\Command('CompleteMultipartUpload'));
            }
        });
        $parts = array_map(fn ($n) => ['PartNumber' => $n, 'ETag' => "e{$n}"], [1, 2, 3]);

        foreach (['it' => 'R2 non ha accettato le parti caricate. Riprova l\'upload.', 'en' => 'R2 did not accept the uploaded parts. Try the upload again.'] as $locale => $message) {
            $this->withHeader('Accept-Language', $locale);
            $i = $this->postJson('/api/transfers/multipart/init', ['size_bytes' => 12 * 1024 * 1024, 'encrypted_meta' => 'AbC', 'expiry_days' => 1])->assertCreated()->json();
            $this->postJson("/api/transfers/{$i['uuid']}/multipart/complete", ['upload_token' => $i['upload_token'], 'parts' => $parts])
                ->assertUnprocessable()->assertJsonPath('errors.parts.0', $message);
        }
    }

    public function test_nuke_command_deletes_object_and_returns_410(): void
    {
        $t = $this->readyTransfer();
        AbuseReport::create(['transfer_uuid' => $t->uuid, 'reason' => 'malware', 'reporter_ip_hash' => 'h']);
        $this->assertArrayHasKey($t->object_key, $this->r2->objects);

        $this->artisan('transfers:nuke', ['transfer' => "https://flashsend.it/t/{$t->uuid}#key=abc", '--block' => true])->assertSuccessful();

        $this->assertArrayNotHasKey($t->object_key, $this->r2->objects);
        $this->assertTrue($t->fresh()->isDisabled());
        $this->assertSame(0, AbuseReport::where('status', 'open')->count());
        $this->assertTrue(DB::table('security_log')->where('event', 'admin_nuke')->where('transfer_uuid', $t->uuid)->exists());
        $this->get("/t/{$t->uuid}")->assertStatus(410);
        $this->postJson("/t/{$t->uuid}/download")->assertStatus(410);
        $this->artisan('transfers:nuke', ['transfer' => '00000000-0000-4000-8000-000000000000'])->assertFailed();
    }

    public function test_one_report_per_ip_and_auto_disable_logs(): void
    {
        config(['filedrop.auto_disable_after_reports' => 3]);
        $t = $this->readyTransfer();
        $url = "/t/{$t->uuid}/report";
        $this->postJson($url, ['reason' => 'malware'])->assertCreated();
        $this->withHeader('Accept-Language', 'en')->postJson($url, ['reason' => 'phishing'])->assertStatus(409)
            ->assertJsonPath('message', 'You have already reported this file from this connection. Your previous report is under review: there is no need to send it again.');
        $this->assertSame(1, AbuseReport::count());
        // Stessa /24: è la stessa connessione.
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.9'])->postJson($url, ['reason' => 'malware'])->assertStatus(409);
        foreach (['10.0.1.2', '10.0.2.3'] as $ip) {
            $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson($url, ['reason' => 'malware'])->assertCreated();
        }
        $this->assertTrue($t->fresh()->isDisabled());
        $this->assertTrue(DB::table('security_log')->where('event', 'auto_disabled')->exists());
        $this->postJson("/t/{$t->uuid}/download")->assertStatus(410);
    }
}

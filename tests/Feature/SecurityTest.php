<?php

namespace Tests\Feature;

use App\Models\Transfer;
use App\Services\R2Multipart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Header di sicurezza (CSP con nonce) e blocco progressivo delle password.
 */
class SecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(R2Multipart::class, new class extends R2Multipart
        {
            public function presignGet(string $key, int $ttlMinutes, array $options = []): string
            {
                return 'https://r2.test/'.$key;
            }
        });
    }

    private function protectedTransfer(string $password = 'segreta42'): Transfer
    {
        $uuid = (string) Str::uuid7();
        $t = new Transfer([
            'object_key' => "transfers/3d/{$uuid}/payload.enc",
            'size_bytes' => 10,
            'is_encrypted' => true,
            'chunk_size_bytes' => 5 * 1024 * 1024,
            'parts_count' => 1,
            'encrypted_meta' => 'AbC',
            'password_hash' => Hash::make($password),
            'upload_token_hash' => hash('sha256', 'x'),
            'status' => Transfer::STATUS_READY,
            'expires_at' => now()->addDays(3),
        ]);
        $t->uuid = $uuid;
        $t->save();

        return $t;
    }

    private function attempt(Transfer $t, string $password, string $ip = '10.0.0.1')
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson("/t/{$t->uuid}/download", ['password' => $password]);
    }

    public function test_security_headers_and_csp_nonce(): void
    {
        $res = $this->get('/')->assertOk();

        $res->assertHeader('X-Content-Type-Options', 'nosniff');
        $res->assertHeader('X-Frame-Options', 'DENY');
        $res->assertHeader('Referrer-Policy', 'no-referrer');
        $res->assertHeaderMissing('X-Powered-By');

        $csp = $res->headers->get('Content-Security-Policy');
        $this->assertNotNull($csp);
        $this->assertMatchesRegularExpression("/script-src 'nonce-([A-Za-z0-9+\\/=]+)'/", $csp);
        preg_match("/'nonce-([^']+)'/", $csp, $m);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringContainsString('https://*.r2.cloudflarestorage.com', $csp);

        // Ogni <script> della pagina porta il nonce di questa risposta.
        $html = $res->getContent();
        $this->assertGreaterThan(0, preg_match_all('/<script\b/i', $html));
        $this->assertSame(preg_match_all('/<script\b/i', $html), substr_count($html, '<script nonce="'.$m[1].'"'));

        // Il nonce cambia a ogni richiesta.
        $this->assertNotSame($csp, $this->get('/')->headers->get('Content-Security-Policy'));
    }

    public function test_html_cannot_be_rewritten_by_the_proxy(): void
    {
        $plain = $this->get('/')->assertOk()->assertHeaderMissing('Content-Encoding');
        $this->assertStringContainsString('no-transform', $plain->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-cache', $plain->headers->get('Cache-Control'));

        $res = $this->get('/', ['Accept-Encoding' => 'gzip, br'])->assertHeader('Content-Encoding', 'gzip');
        $this->assertStringContainsString('<title>', gzdecode($res->getContent()));
        $this->assertContains('Accept-Encoding', $res->baseResponse->getVary());

        // Solo HTML: file e API restano come sono.
        $this->get('/sitemap.xml', ['Accept-Encoding' => 'gzip'])->assertHeaderMissing('Content-Encoding');
        $this->get('/t/inesistente')->assertNotFound()->assertHeader('Cache-Control');
        $this->assertStringContainsString('no-transform', $this->get('/t/inesistente')->headers->get('Cache-Control'));
    }

    public function test_fonts_are_served_from_our_domain(): void
    {
        foreach (['/', '/sicurezza', '/privacy', '/richiedi'] as $path) {
            foreach (['it', 'en'] as $lang) {
                $res = $this->get($path, ['Accept-Language' => $lang])->assertOk()->assertSee('css/fonts.css', false)->assertDontSee('bunny.net');
                $csp = $res->headers->get('Content-Security-Policy');
                $this->assertStringContainsString("font-src 'self' data:;", $csp);
                $this->assertDoesNotMatchRegularExpression('/style-src [^;]*https:/', $csp);
            }
        }
        preg_match_all('/url\(\.\.\/(fonts\/[^)]+)\)/', file_get_contents(public_path('css/fonts.css')), $m);
        $this->assertCount(2, $m[1]);
        foreach ($m[1] as $file) {
            $this->assertSame('wOF2', file_get_contents(public_path($file), length: 4));
        }
    }

    public function test_hsts_only_over_https(): void
    {
        $this->get('/')->assertHeaderMissing('Strict-Transport-Security');
        $this->get('https://localhost/')->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    public function test_csp_can_be_report_only_or_off(): void
    {
        config(['filedrop.csp.mode' => 'report']);
        $this->get('/')->assertHeaderMissing('Content-Security-Policy')->assertHeader('Content-Security-Policy-Report-Only');

        config(['filedrop.csp.mode' => 'off']);
        $this->get('/')->assertHeaderMissing('Content-Security-Policy')->assertHeaderMissing('Content-Security-Policy-Report-Only');
    }

    public function test_wrong_passwords_lock_only_that_connection(): void
    {
        $t = $this->protectedTransfer();

        // 5 errori dalla stessa connessione: il quinto la blocca per 1 minuto su questo transfer.
        foreach (range(1, 5) as $i) {
            $this->attempt($t, 'sbagliata'.$i, '10.0.1.1')->assertStatus(422);
        }
        $this->attempt($t, 'segreta42', '10.0.1.1')
            ->assertStatus(429)
            ->assertJsonPath('errors.password.0', fn ($m) => str_contains($m, 'Troppi tentativi'));
        $this->assertSame(0, $t->fresh()->download_count);

        // Il destinatario vero, da un'altra connessione, scarica senza problemi.
        $this->attempt($t, 'segreta42', '10.0.2.1')->assertOk();

        // Dopo il blocco si riprova; altri 5 errori → 5 minuti.
        $this->travel(2)->minutes();
        foreach (range(6, 10) as $i) {
            $this->attempt($t, 'sbagliata'.$i, '10.0.1.1')->assertStatus(422);
        }
        $this->travel(2)->minutes();
        $this->attempt($t, 'segreta42', '10.0.1.1')->assertStatus(429);
        $this->travel(4)->minutes();
        $this->attempt($t, 'segreta42', '10.0.1.1')->assertOk();
    }

    public function test_many_connections_lock_transfer_for_30_minutes_at_most(): void
    {
        $t = $this->protectedTransfer();
        // 50 errori da 25 connessioni diverse (2 a testa: nessuna si blocca da sola).
        foreach (range(0, 49) as $i) {
            $this->attempt($t, 'no'.$i, '10.1.'.intdiv($i, 2).'.1')->assertStatus(422);
        }
        $this->attempt($t, 'segreta42', '10.2.0.1')->assertStatus(429);
        $this->travel(31)->minutes();
        $this->attempt($t, 'segreta42', '10.2.0.1')->assertOk();
    }

    public function test_ip_is_blocked_after_many_failures_across_transfers(): void
    {
        $transfers = collect(range(1, 6))->map(fn () => $this->protectedTransfer());

        // 20 errori dallo stesso IP, 4 per transfer (nessun transfer si blocca da solo).
        foreach ($transfers->take(5) as $t) {
            foreach (range(1, 4) as $i) {
                $this->attempt($t, 'no'.$i, '10.9.9.9')->assertStatus(422);
            }
        }

        $last = $transfers->last();
        $this->attempt($last, 'segreta42', '10.9.9.9')->assertStatus(429);
        // Un altro IP non è toccato.
        $this->attempt($last, 'segreta42', '10.9.9.8')->assertOk();
    }

    public function test_unprotected_transfer_is_never_locked(): void
    {
        $t = $this->protectedTransfer();
        $t->forceFill(['password_hash' => null])->save();

        foreach (range(1, 6) as $i) {
            $this->attempt($t, 'qualsiasi', "10.0.7.{$i}")->assertOk();
        }
    }
}

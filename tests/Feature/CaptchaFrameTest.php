<?php

namespace Tests\Feature;

use App\Services\Turnstile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Turnstile isolato: nessuno script esterno nelle pagine che hanno la chiave. */
class CaptchaFrameTest extends TestCase
{
    use RefreshDatabase;

    private const FRAME = 'https://verifica.flashsend.it';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.turnstile.enabled' => true, 'services.turnstile.site_key' => 'site-key', 'services.turnstile.secret_key' => 'secret',
            'services.turnstile.frame_origin' => null, 'services.turnstile.hostnames' => [], 'app.url' => 'https://flashsend.it']);
    }

    private function directive(string $csp, string $name): string
    {
        foreach (explode('; ', $csp) as $d) {
            if (str_starts_with($d, $name.' ')) {
                return $d;
            }
        }
        $this->fail("Direttiva {$name} assente");
    }

    public function test_pages_have_no_external_scripts(): void
    {
        $transfer = \App\Models\Transfer::create([
            'object_key' => 'transfers/3d/x/payload.enc', 'size_bytes' => 10, 'status' => 'ready', 'expires_at' => now()->addDay(),
            'is_encrypted' => true, 'encrypted_meta' => 'AbC', 'chunk_size' => 5242880, 'parts_count' => 1, 'upload_token_hash' => hash('sha256', 'x'),
        ]);

        foreach (['/', '/richiedi', "/t/{$transfer->uuid}"] as $path) {
            $res = $this->get('https://flashsend.it'.$path)->assertOk()
                ->assertDontSee('challenges.cloudflare.com')->assertSee('js/captcha.js', false)->assertSee('<!--email_off-->', false);
            $csp = $res->headers->get('Content-Security-Policy');
            $this->assertMatchesRegularExpression("/^script-src 'nonce-[^' ]+'$/", $this->directive($csp, 'script-src'));
            $this->assertSame("frame-src 'self' blob: ".self::FRAME, $this->directive($csp, 'frame-src'));
            $this->assertStringNotContainsString('challenges.cloudflare.com', $csp);
        }
    }

    public function test_frame_only_on_its_own_host_and_nothing_else_there(): void
    {
        $res = $this->get(self::FRAME.'/captcha?action=upload&lang=it')->assertOk()
            ->assertSee('challenges.cloudflare.com/turnstile/v0/api.js', false)->assertHeaderMissing('X-Frame-Options');
        $this->assertSame([], $res->headers->getCookies());
        $csp = $res->headers->get('Content-Security-Policy');
        $this->assertSame('frame-ancestors https://flashsend.it https://www.flashsend.it', $this->directive($csp, 'frame-ancestors'));
        $this->assertSame("default-src 'none'", $this->directive($csp, 'default-src'));

        $this->get('https://flashsend.it/captcha?action=upload')->assertNotFound();
        $this->get('https://www.flashsend.it/captcha?action=upload')->assertNotFound();
        foreach (['/', '/richiedi', '/sicurezza', '/api/transfers/x/status'] as $path) {
            $this->get(self::FRAME.$path)->assertNotFound()->assertHeader('X-Frame-Options', 'DENY');
        }
    }

    public function test_frame_rejects_unknown_input_and_can_be_off(): void
    {
        $this->get(self::FRAME.'/captcha')->assertNotFound();
        $this->get(self::FRAME.'/captcha?action=altro')->assertNotFound();
        $this->get(self::FRAME.'/captcha?action[]=upload')->assertNotFound();
        $this->get(self::FRAME.'/captcha?action=upload&lang=%22%3Cscript%3E')->assertOk()->assertDontSee('"<script>', false);

        config(['services.turnstile.enabled' => false]);
        $this->get(self::FRAME.'/captcha?action=upload')->assertNotFound();
        $this->assertNull(Turnstile::frameUrl());
        $this->assertStringNotContainsString('verifica.', $this->get('https://flashsend.it/')->headers->get('Content-Security-Policy'));
    }

    public function test_server_accepts_tokens_from_the_frame_host(): void
    {
        $this->assertSame(['flashsend.it', 'www.flashsend.it', 'verifica.flashsend.it'], Turnstile::allowedHostnames());
        config(['services.turnstile.hostnames' => ['flashsend.it']]);
        $this->assertSame(['flashsend.it', 'verifica.flashsend.it'], Turnstile::allowedHostnames());
    }

    public function test_published_hashes_point_to_the_current_file(): void
    {
        foreach (['it', 'en'] as $lang) {
            $html = $this->get('https://flashsend.it/sicurezza', ['Accept-Language' => $lang])->assertOk()->getContent();
            // Con ?v= la cache di Cloudflare non può dare una versione vecchia, diversa dall'hash mostrato.
            foreach (['picker', 'captcha', 'filedrop-crypto'] as $f) {
                $this->assertStringContainsString("js/{$f}.js?v=".filemtime(public_path("js/{$f}.js")), $html);
                $this->assertStringContainsString(hash_file('sha256', public_path("js/{$f}.js")), $html);
            }
        }
    }
}

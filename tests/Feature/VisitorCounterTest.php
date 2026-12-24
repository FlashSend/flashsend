<?php

namespace Tests\Feature;

use App\Services\VisitorCounter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Visitatori diversi al giorno, senza conservare gli IP. */
class VisitorCounterTest extends TestCase
{
    use RefreshDatabase;

    private const CHROME = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36';

    private function visit(string $path, string $ip, string $agent = self::CHROME, array $headers = [])
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->get($path, ['User-Agent' => $agent] + $headers);
    }

    private function today(): int
    {
        return app(VisitorCounter::class)->summary()['today'];
    }

    public function test_only_a_different_ip_increases_the_counter(): void
    {
        foreach (['/', '/', '/sicurezza', '/privacy', '/crittografia-end-to-end'] as $page) {
            $this->visit($page, '203.0.113.7')->assertOk();
        }
        $this->assertSame(1, $this->today());

        $this->visit('/', '203.0.113.8');
        $this->assertSame(2, $this->today());

        // Stessa rete IPv6 di casa (/64): una connessione sola.
        $this->visit('/', '2001:db8:1:1::a');
        $this->visit('/', '2001:db8:1:1::b');
        $this->visit('/', '2001:db8:1:2::a');
        $this->assertSame(4, $this->today());
    }

    public function test_every_public_text_page_counts(): void
    {
        foreach (['/richiedi', '/sicurezza', '/progetto', '/termini', '/crittografia-end-to-end'] as $i => $page) {
            $this->visit($page, "203.0.113.{$i}")->assertOk();
            $this->assertSame($i + 1, $this->today(), $page);
        }
    }

    public function test_uses_the_real_ip_behind_the_tunnel(): void
    {
        $this->visit('/', '127.0.0.1', self::CHROME, ['X-Forwarded-For' => '203.0.113.7']);
        $this->visit('/', '127.0.0.1', self::CHROME, ['X-Forwarded-For' => '203.0.113.8']);
        $this->assertSame(2, $this->today());
    }

    public function test_bots_api_health_errors_and_admin_do_not_count(): void
    {
        $bots = ['Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)', 'TelegramBot (like TwitterBot)', 'WhatsApp/2.23.20.0',
            'facebookexternalhit/1.1', 'Mozilla/5.0 (compatible; bingbot/2.0)', 'curl/8.5.0', 'python-requests/2.32', ''];
        foreach ($bots as $i => $agent) {
            $this->visit('/', "203.0.113.{$i}", $agent)->assertOk();
        }
        foreach (['/health', '/sitemap.xml', '/non-esiste', '/api/niente', '/'.config('admin.path').'/login'] as $i => $path) {
            $this->visit($path, "198.51.100.{$i}");
        }
        $this->visit('/', '198.51.100.50', self::CHROME, ['Sec-Purpose' => 'prefetch;prerender']);
        $this->assertSame(0, $this->today());
    }

    public function test_real_browsers_count(): void
    {
        $agents = [
            'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1',
            'Mozilla/5.0 (X11; Linux x86_64; rv:140.0) Gecko/20100101 Firefox/140.0',
            'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) SamsungBrowser/28.0 Chrome/130.0.0.0 Mobile Safari/537.36',
            'Mozilla/5.0 (Linux; Android 9; SM-A000X) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Mobile Safari/537.36',
        ];
        foreach ($agents as $i => $agent) {
            $this->visit('/', "203.0.113.{$i}", $agent);
        }
        $this->assertSame(4, $this->today());
    }

    public function test_ip_is_never_stored_and_hashes_disappear_after_the_day(): void
    {
        $this->travelTo(now('Europe/Rome')->setTime(12, 0));
        $this->visit('/', '203.0.113.7');
        $hash = DB::table('visitor_hashes')->value('hash');
        $this->assertStringNotContainsString('203.0.113', json_encode([DB::table('visitor_hashes')->get(), DB::table('visitor_days')->get()]));

        app(VisitorCounter::class)->prune(); // oggi non tocca nulla
        $this->visit('/', '203.0.113.7');
        $this->assertSame(1, $this->today());

        $this->travel(1)->days();
        app(VisitorCounter::class)->prune();
        $this->assertSame(0, DB::table('visitor_hashes')->count());
        $this->assertNull(DB::table('visitor_days')->value('salt'));

        // Chi torna il giorno dopo conta di nuovo, con un hash che non si può collegare al precedente.
        $this->visit('/', '203.0.113.7');
        $this->assertNotSame($hash, DB::table('visitor_hashes')->value('hash'));
        $summary = app(VisitorCounter::class)->summary();
        $this->assertSame([1, 2, 2], [$summary['today'], $summary['last30'], $summary['total']]);
    }

    public function test_site_works_even_if_the_counter_fails(): void
    {
        Schema::drop('visitor_hashes');
        $this->visit('/', '203.0.113.7')->assertOk();
    }

    public function test_admin_and_public_pages_show_it(): void
    {
        $this->visit('/', '203.0.113.7');
        config(['admin.username' => 'titolare', 'admin.password_hash' => password_hash('Segreta-Lunga-123', PASSWORD_BCRYPT, ['cost' => 4]), 'admin.require_totp' => false]);
        $base = '/'.config('admin.path');
        $this->post($base.'/login', ['username' => 'titolare', 'password' => 'Segreta-Lunga-123']);
        $this->get($base)->assertOk()->assertSee('Visitatori oggi')->assertSee('1 in 30 giorni');
        $this->get($base.'/statistiche')->assertOk()->assertSee('Visitatori al giorno')->assertSee('chi torna in un altro giorno conta di nuovo');

        $this->withHeader('Accept-Language', 'it')->get('/privacy')->assertSee('Conteggio dei visitatori')->assertDontSee('non installiamo strumenti di statistica o tracciamento');
        $this->withHeader('Accept-Language', 'en')->get('/privacy')->assertSee('Visitor count');
        $this->withHeader('Accept-Language', 'it')->get('/sicurezza')->assertSee('visitatori diversi');
        $this->withHeader('Accept-Language', 'en')->get('/sicurezza')->assertSee('different visitors');
    }
}

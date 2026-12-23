<?php

namespace Tests\Feature;

use App\Services\SiteStats;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Contatori anonimi dei passaggi sulla home: solo totali, solo dalla nostra pagina, spegnibili. */
class FunnelTest extends TestCase
{
    use RefreshDatabase;

    private const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.username' => 'titolare', 'admin.password_hash' => password_hash('Segreta-Lunga-123', PASSWORD_BCRYPT, ['cost' => 4]),
            'admin.totp_secret' => '', 'admin.require_totp' => false, 'admin.funnel' => true]);
        $this->base = '/'.config('admin.path');
    }

    private function step(string $s, array $headers = ['Sec-Fetch-Site' => 'same-origin'])
    {
        return $this->flushHeaders()->withHeaders($headers + ['User-Agent' => self::UA])->post('/api/passi?s='.$s);
    }

    private function total(string $step): int
    {
        return (int) DB::table('funnel_days')->where(['day' => SiteStats::day(), 'step' => $step])->value('total');
    }

    public function test_counts_only_known_steps_from_our_page_as_daily_totals(): void
    {
        $this->step('view')->assertNoContent();
        $this->step('view')->assertNoContent();
        $this->step('upload_done')->assertNoContent();
        $this->step('nome-file.pdf')->assertNoContent();
        $this->step('view', ['Sec-Fetch-Site' => 'cross-site'])->assertNoContent();
        $this->step('view', ['Origin' => 'https://altro-sito.example'])->assertNoContent();
        $this->step('view', [])->assertNoContent(); // né Sec-Fetch-Site né Origin
        $this->step('view', ['Origin' => 'http://localhost'])->assertNoContent();
        $this->flushHeaders()->withHeaders(['Sec-Fetch-Site' => 'same-origin', 'User-Agent' => 'Googlebot/2.1'])->post('/api/passi?s=view')->assertNoContent();

        $this->assertSame(3, $this->total('view'));
        $this->assertSame(1, $this->total('upload_done'));
        $this->assertSame(2, DB::table('funnel_days')->count());
        $this->assertSame(['day', 'step', 'total'], array_keys((array) DB::table('funnel_days')->first()));
        $this->assertSame(0, DB::table('security_log')->count());
    }

    public function test_rate_limited_without_errors(): void
    {
        for ($i = 0; $i < 35; $i++) {
            $this->step('view')->assertNoContent();
        }
        $this->assertSame(30, $this->total('view'));
    }

    public function test_home_sends_steps_except_for_admins_and_when_off(): void
    {
        $this->get('/')->assertOk()->assertSee('js/steps.js', false)->assertSee('passi', false);

        $this->post($this->base.'/login', ['username' => 'titolare', 'password' => 'Segreta-Lunga-123'])->assertRedirect($this->base);
        $this->get('/')->assertOk()->assertDontSee('js/steps.js', false);
        $this->post($this->base.'/logout');
        $this->flushSession();

        config(['admin.funnel' => false]);
        $this->get('/')->assertOk()->assertDontSee('js/steps.js', false);
        $this->step('view')->assertNotFound();
        $this->assertSame(0, DB::table('funnel_days')->count());
    }

    public function test_admin_shows_and_purges_the_data(): void
    {
        $this->step('view');
        $this->step('file_chosen');
        $this->post($this->base.'/login', ['username' => 'titolare', 'password' => 'Segreta-Lunga-123']);

        $this->get($this->base.'/statistiche')->assertOk()->assertSee('Dove si fermano i visitatori')->assertSee('File scelto');
        $this->post($this->base.'/statistiche/passi/cancella')->assertStatus(422);
        $this->post($this->base.'/statistiche/passi/cancella', ['confirm' => 1])->assertRedirect(route('admin.stats'));
        $this->assertSame(0, DB::table('funnel_days')->count());
        $this->assertTrue(DB::table('admin_audit_log')->where('action', 'funnel_purge')->where('actor', 'titolare')->exists());

        config(['admin.funnel' => false]);
        $this->get($this->base.'/statistiche')->assertOk()->assertDontSee('Dove si fermano i visitatori');
    }

    public function test_security_page_lists_the_script_only_when_on(): void
    {
        $this->get('/sicurezza')->assertOk()->assertSee('steps.js');
        config(['admin.funnel' => false]);
        $this->get('/sicurezza')->assertOk()->assertDontSee('steps.js');
    }

    public function test_purge_command(): void
    {
        $this->step('view');
        $this->artisan('app:funnel-purge', ['--force' => true])->assertSuccessful();
        $this->assertSame(0, DB::table('funnel_days')->count());
    }
}

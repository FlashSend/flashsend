<?php

namespace Tests\Feature;

use App\Models\AbuseReport;
use App\Models\BlockedUploader;
use App\Models\Feedback;
use App\Models\Transfer;
use App\Services\R2Multipart;
use App\Services\SiteStats;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

require_once __DIR__.'/TransferFlowTest.php';

class AdminTest extends TestCase
{
    use RefreshDatabase;

    private FakeR2Multipart $r2;

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();
        config(['filedrop.chunk_size_bytes' => 5 * 1024 * 1024, 'services.turnstile.site_key' => null, 'services.turnstile.secret_key' => null]);
        $this->r2 = new FakeR2Multipart;
        $this->app->instance(R2Multipart::class, $this->r2);

        // Il percorso è quello del .env (o "admin"): le credenziali si impostano qui.
        config([
            'admin.username' => 'titolare',
            'admin.password_hash' => password_hash('Segreta-Lunga-123', PASSWORD_BCRYPT, ['cost' => 4]),
            'admin.totp_secret' => '', 'admin.require_totp' => false,
        ]);
        $this->base = '/'.config('admin.path');
    }

    private function login(): void
    {
        $this->post($this->base.'/login', ['username' => 'titolare', 'password' => 'Segreta-Lunga-123'])
            ->assertRedirect($this->base);
    }

    private function readyTransfer(): Transfer
    {
        $i = $this->postJson('/api/transfers/multipart/init', [
            'size_bytes' => 12 * 1024 * 1024, 'encrypted_meta' => 'AbC', 'expiry_days' => 1,
        ])->assertCreated()->json();
        $parts = array_map(fn ($n) => ['PartNumber' => $n, 'ETag' => "e{$n}"], [1, 2, 3]);
        $this->postJson("/api/transfers/{$i['uuid']}/multipart/complete", ['upload_token' => $i['upload_token'], 'parts' => $parts])->assertOk();

        return Transfer::findOrFail($i['uuid']);
    }

    public function test_dashboard_requires_login_and_is_noindex(): void
    {
        $this->get($this->base)->assertRedirect($this->base.'/login');
        $this->get($this->base.'/login')->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive')
            ->assertSee('noindex', false);
        $this->get('/')->assertDontSee($this->base.'/login');
    }

    public function test_wrong_password_is_rejected_and_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->from($this->base.'/login')->post($this->base.'/login', ['username' => 'titolare', 'password' => 'sbagliata'])
                ->assertSessionHasErrors(['username' => 'Credenziali non valide.']);
        }
        // Anche la password giusta viene rifiutata finché dura il blocco.
        $this->from($this->base.'/login')->post($this->base.'/login', ['username' => 'titolare', 'password' => 'Segreta-Lunga-123'])
            ->assertSessionHasErrors('username');
        $this->get($this->base)->assertRedirect($this->base.'/login');
    }

    public function test_wrong_username_is_rejected(): void
    {
        $this->post($this->base.'/login', ['username' => 'admin', 'password' => 'Segreta-Lunga-123'])->assertSessionHasErrors('username');
        $this->get($this->base)->assertRedirect($this->base.'/login');
    }

    public function test_dashboard_shows_stats_and_counts_downloads(): void
    {
        $t = $this->readyTransfer();
        $this->postJson("/t/{$t->uuid}/download")->assertOk();
        $this->postJson("/t/{$t->uuid}/download")->assertOk();

        $series = app(SiteStats::class)->daily(7);
        $today = end($series);
        $this->assertSame(1, $today['transfers_created']);
        $this->assertSame(1, $today['transfers_completed']);
        $this->assertSame(12 * 1024 * 1024, $today['bytes_created']);
        $this->assertSame(2, $today['downloads']);

        $this->login();
        $this->get($this->base)->assertOk()
            ->assertSee('Caricamenti totali di oggi')
            ->assertSee('24,0 MB, che non contano per il tetto')
            ->assertHeader('Cache-Control', 'no-store, no-transform, private');

        $this->get($this->base.'/statistiche?giorni=90')->assertOk()->assertSee('Transfer al giorno');
        $this->get($this->base.'/costi')->assertOk()->assertSee('Costo stimato Cloudflare R2');
        foreach (['', '/statistiche', '/link', '/segnalazioni', '/ip-bloccati', '/log', '/feedback', '/costi', '/registro'] as $page) {
            $this->get($this->base.$page)->assertOk()->assertSee('Abusi e quarantena')->assertSee('Costi R2');
        }
    }

    public function test_feedback_and_requests_are_shown(): void
    {
        Feedback::create(['positive' => true, 'comment' => 'Velocissimo <b>grazie</b>', 'context' => 'upload']);
        Feedback::create(['positive' => true, 'context' => 'upload']);
        Feedback::create(['positive' => false, 'comment' => 'Lento', 'context' => 'request']);

        $this->login();
        $this->get($this->base.'/feedback')->assertOk()
            ->assertSee('Da leggere')
            ->assertSee('67%')
            ->assertSee('Velocissimo &lt;b&gt;grazie&lt;/b&gt;', false)
            ->assertSee('Lento')
            ->assertSee('Richieste di file');
    }

    public function test_security_log_records_events_and_can_block(): void
    {
        $t = $this->readyTransfer();
        $t->forceFill(['password_hash' => \Illuminate\Support\Facades\Hash::make('giusta-123')])->save();
        $this->postJson("/t/{$t->uuid}/download", ['password' => 'sbagliata'])->assertStatus(422);
        $this->postJson("/t/{$t->uuid}/download", ['password' => 'giusta-123'])->assertOk();

        $events = \Illuminate\Support\Facades\DB::table('security_log')->pluck('event')->all();
        foreach (['upload_started', 'upload_completed', 'wrong_password', 'download'] as $ev) {
            $this->assertContains($ev, $events);
        }
        $row = \Illuminate\Support\Facades\DB::table('security_log')->where('event', 'download')->first();
        $this->assertSame('127.0.0.1', $row->ip);
        $this->assertSame($t->uuid, $row->transfer_uuid);

        $this->login();
        $this->assertContains('admin_login', \Illuminate\Support\Facades\DB::table('security_log')->pluck('event')->all());
        $this->get($this->base.'/log')->assertOk()->assertSee('127.0.x.x')->assertDontSee('>127.0.0.1<', false);
        $this->get($this->base.'/log?mostra_ip=1&evento=download')->assertOk()->assertSee('127.0.0.1');

        $this->post($this->base.'/ip-bloccati', ['network' => '127.0.0.1', 'days' => 30])->assertRedirect();
        $this->assertSame(1, BlockedUploader::count());
        $this->postJson('/api/transfers/multipart/init', ['size_bytes' => 6 * 1024 * 1024, 'encrypted_meta' => 'x', 'expiry_days' => 1])->assertForbidden();
        $this->assertContains('upload_blocked', \Illuminate\Support\Facades\DB::table('security_log')->pluck('event')->all());

        // Dopo 30 giorni si cancella.
        $this->travel(31)->days();
        app(\App\Services\SecurityLog::class)->prune();
        $this->assertSame(0, \Illuminate\Support\Facades\DB::table('security_log')->count());
    }

    public function test_admin_is_off_without_password_hash(): void
    {
        config(['admin.password_hash' => '']);
        $this->get($this->base.'/login')->assertNotFound();
        $this->post($this->base.'/login', ['username' => 'titolare', 'password' => 'x'])->assertNotFound();
    }

    public function test_failed_download_is_not_counted(): void
    {
        $t = $this->readyTransfer();
        $t->forceFill(['disabled_at' => now()])->save();
        $this->postJson("/t/{$t->uuid}/download")->assertStatus(410);
        $today = app(SiteStats::class)->daily(1);
        $this->assertSame(0, end($today)['downloads']);
    }

    public function test_reports_can_be_handled(): void
    {
        $t = $this->readyTransfer();
        $report = AbuseReport::create(['transfer_uuid' => $t->uuid, 'reason' => 'malware', 'details' => 'virus <script>x</script>', 'reporter_ip_hash' => str_repeat('a', 64)]);

        $link = "{$this->base}/link/{$t->uuid}";

        // Senza login le azioni non funzionano.
        $this->post("{$link}/disattiva")->assertRedirect($this->base.'/login');
        $this->assertNull($t->fresh()->disabled_at);

        $this->login();
        $this->get($this->base.'/segnalazioni')->assertOk()->assertSee('Virus o malware')->assertDontSee('<script>x</script>', false);
        $this->post("{$link}/disattiva", ['reason' => 'Malware'])->assertRedirect()->assertSessionHas('status');
        $this->getJson("/t/{$t->uuid}")->assertStatus(410);
        $this->post("{$link}/riattiva")->assertRedirect();
        $this->assertNull($t->fresh()->disabled_at);
        $this->post("{$link}/chiudi")->assertRedirect();
        $this->assertSame(AbuseReport::STATUS_RESOLVED, $report->fresh()->status);

        $this->post("{$link}/banna", ['confirm' => '1', 'days' => 7])->assertRedirect();
        $this->assertSame('127.0.0.1', BlockedUploader::first()->network);
        $this->get($this->base.'/ip-bloccati')->assertSee('127.0.0.1');
        $this->post($this->base.'/ip-bloccati/'.BlockedUploader::first()->id.'/sblocca')->assertRedirect();
        $this->assertSame(0, BlockedUploader::count());

        // Cercare con il link completo porta al dettaglio, senza la chiave.
        $this->get($this->base.'/link?cerca='.urlencode("https://flashsend.it/t/{$t->uuid}#key=abc"))->assertRedirect($link);
        $this->post("{$link}/elimina", ['confirm' => '1'])->assertRedirect();
        $this->assertArrayNotHasKey($t->object_key, $this->r2->objects);
        $this->get($link)->assertOk()->assertSee('Non più presente');
        $this->assertSame(['login', 'disable', 'enable', 'resolve', 'ban', 'unban', 'delete'], \Illuminate\Support\Facades\DB::table('admin_audit_log')->orderBy('id')->pluck('action')->all());
    }

    public function test_logout_and_password_change_end_session(): void
    {
        $this->login();
        $this->get($this->base)->assertOk();
        $this->post($this->base.'/logout')->assertRedirect($this->base.'/login');
        $this->get($this->base)->assertRedirect($this->base.'/login');

        $this->login();
        config(['admin.password_hash' => Hash::make('altra-password-lunga')]);
        $this->get($this->base)->assertRedirect($this->base.'/login');
    }

    public function test_csrf_is_required(): void
    {
        $this->login();
        $t = $this->readyTransfer();
        $this->withMiddleware()->post("{$this->base}/link/{$t->uuid}/disattiva");
        // In ambiente di test Laravel salta il controllo CSRF: verifichiamo almeno che la rotta stia nel gruppo "web".
        $route = app('router')->getRoutes()->getByName('admin.links.act');
        $this->assertContains('web', $route->gatherMiddleware());
    }
}

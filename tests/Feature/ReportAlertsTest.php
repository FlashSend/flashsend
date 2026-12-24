<?php

namespace Tests\Feature;

use App\Jobs\SendAdminAlert;
use App\Models\Transfer;
use App\Services\Admin\AdminAccounts;
use App\Services\Admin\TelegramAlerts;
use App\Services\R2Multipart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

require_once __DIR__.'/TransferFlowTest.php';

/** Avviso su Telegram al titolare quando arriva una segnalazione. Telegram è sempre finto. */
class ReportAlertsTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = '1234567890:prova_prova_prova_prova_prova_prova';

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();
        config(['filedrop.chunk_size_bytes' => 5 * 1024 * 1024, 'filedrop.brand' => 'Prova', 'services.turnstile.site_key' => null, 'services.turnstile.secret_key' => null,
            'admin.username' => 'titolare', 'admin.password_hash' => password_hash('Segreta-Lunga-123', PASSWORD_BCRYPT, ['cost' => 4]), 'admin.totp_secret' => '', 'admin.require_totp' => false]);
        $this->app->instance(R2Multipart::class, new FakeR2Multipart);
        $this->base = '/'.config('admin.path');
        Http::preventStrayRequests();
    }

    private function login(): void
    {
        $this->post($this->base.'/login', ['username' => 'titolare', 'password' => 'Segreta-Lunga-123'])->assertRedirect($this->base);
    }

    private function transfer(): Transfer
    {
        static $network = 0; // una rete diversa ogni volta: il limite di upload per IP qui non c'entra
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.'.(++$network % 250).'.9']);
        $i = $this->postJson('/api/transfers/multipart/init', ['size_bytes' => 12 * 1024 * 1024, 'encrypted_meta' => 'AbC', 'expiry_days' => 3])->assertCreated()->json();
        $this->postJson("/api/transfers/{$i['uuid']}/multipart/complete", ['upload_token' => $i['upload_token'], 'parts' => array_map(fn ($n) => ['PartNumber' => $n, 'ETag' => "e{$n}"], [1, 2, 3])])->assertOk();

        return Transfer::findOrFail($i['uuid']);
    }

    private function report(Transfer $t, string $reason, int $network = 1): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => "198.51.{$network}.7"])
            ->postJson("/t/{$t->uuid}/report", ['reason' => $reason, 'details' => 'descrizione riservata', 'email' => 'chi@esempio.it'])->assertCreated();
    }

    private function connected(): void
    {
        DB::table('admin_alerts')->insert(['settings' => Crypt::encryptString(json_encode(['token' => self::TOKEN, 'bot' => 'prova_bot', 'chat' => 42]))]);
    }

    /** @return array<int, string> testi messi in coda */
    private function queued(): array
    {
        return Queue::pushed(SendAdminAlert::class)->pluck('text')->all();
    }

    public function test_owner_connects_the_bot_with_a_one_time_code(): void
    {
        $updates = [];
        $sent = [];
        Http::fake(function (ClientRequest $r) use (&$updates, &$sent) {
            $this->assertStringStartsWith('https://api.telegram.org/bot'.self::TOKEN.'/', $r->url());

            return Http::response(['ok' => true, 'result' => match (basename($r->url())) {
                'getMe' => ['id' => 1, 'username' => 'prova_bot'],
                'getUpdates' => $updates,
                'sendMessage' => tap(['message_id' => 1], function () use ($r, &$sent) {
                    $sent[] = [$r['chat_id'], $r['text']];
                }),
            }]);
        });
        $this->login();
        $this->get($this->base.'/avvisi')->assertOk()->assertSee('BotFather');
        $this->get($this->base.'/segnalazioni')->assertOk()->assertSee('Avvisi su Telegram spenti');

        $this->post($this->base.'/avvisi/token', ['token' => 'sbagliato'])->assertSessionHasErrors('telegram');
        Http::assertNothingSent();
        $this->post($this->base.'/avvisi/token', ['token' => ' '.self::TOKEN.' '])->assertRedirect($this->base.'/avvisi')->assertSessionHasNoErrors();
        $url = app(TelegramAlerts::class)->status()['pair_url'];
        $this->assertMatchesRegularExpression('#^https://t\.me/prova_bot\?start=[A-Za-z0-9]{32}$#', $url);
        $this->get($this->base.'/avvisi')->assertOk()->assertSee($url, false)->assertDontSee(self::TOKEN);
        $this->assertStringNotContainsString(self::TOKEN, DB::table('admin_alerts')->value('settings'));

        // Un estraneo che trova il bot, o un gruppo, non riceve gli avvisi.
        $code = substr($url, -32);
        $message = fn (int $chat, string $text, string $type = 'private') => ['update_id' => $chat, 'message' => ['chat' => ['id' => $chat, 'type' => $type], 'text' => $text]];
        $updates = [$message(7, '/start'), $message(8, '/start '.str_repeat('a', 32)), $message(9, '/start '.$code, 'group'), ['update_id' => 3]];
        $this->post($this->base.'/avvisi/collega')->assertSessionHasErrors('telegram');
        $this->assertFalse(app(TelegramAlerts::class)->enabled());

        $updates[] = $message(42, '/start '.$code);
        $this->post($this->base.'/avvisi/collega')->assertSessionHasNoErrors();
        $this->post($this->base.'/avvisi/prova')->assertSessionHasNoErrors();
        $this->assertSame([42, 42], array_column($sent, 0));
        $this->get($this->base.'/avvisi')->assertOk()->assertSee('Attivi')->assertDontSee($code);
        $this->get($this->base.'/segnalazioni')->assertOk()->assertDontSee('Avvisi su Telegram spenti');

        $this->post($this->base.'/avvisi/scollega')->assertSessionHasErrors('confirm');
        $this->post($this->base.'/avvisi/scollega', ['confirm' => '1'])->assertRedirect();
        $this->assertSame(0, DB::table('admin_alerts')->count());
        $this->assertSame(['alerts_token', 'alerts_on', 'alerts_off'], DB::table('admin_audit_log')->where('action', 'like', 'alerts%')->orderBy('id')->pluck('action')->all());
        $this->assertStringNotContainsString(self::TOKEN, json_encode(DB::table('admin_audit_log')->get()).json_encode(session()->all()));
    }

    public function test_code_expires(): void
    {
        Http::fake(['*/getMe' => Http::response(['ok' => true, 'result' => ['username' => 'prova_bot']])]);
        $alerts = app(TelegramAlerts::class);
        $alerts->connect(self::TOKEN);
        $row = json_decode(Crypt::decryptString(DB::table('admin_alerts')->value('settings')), true);
        DB::table('admin_alerts')->update(['settings' => Crypt::encryptString(json_encode(['code_until' => time() - 1] + $row))]);

        $this->assertSame(['off', null], [$alerts->status()['state'], $alerts->status()['pair_url']]);
        $this->assertFalse($alerts->pair()); // nessuna richiesta a getUpdates: non è tra quelle finte
    }

    public function test_only_the_owner_manages_alerts(): void
    {
        $this->get($this->base.'/avvisi')->assertRedirect($this->base.'/login');
        $id = DB::table('admin_users')->insertGetId(['username' => 'collega', 'role' => 'full', 'password_hash' => 'x', 'totp_secret' => 'y', 'created_by' => 'titolare', 'created_at' => now(), 'updated_at' => now()]);
        $this->withSession(['admin.user' => $id, 'admin.fingerprint' => AdminAccounts::fingerprint(AdminAccounts::find($id)), 'admin.login_at' => time(), 'admin.last_seen' => time()]);
        $this->get($this->base.'/avvisi')->assertForbidden();
        $this->post($this->base.'/avvisi/scollega', ['confirm' => '1'])->assertForbidden();
        $this->get($this->base.'/segnalazioni')->assertOk()->assertDontSee('Avvisi su Telegram');
    }

    public function test_alert_tells_reason_and_state_but_no_personal_data(): void
    {
        Queue::fake();
        $this->connected();
        $t = $this->transfer();
        $this->report($t, 'csam');
        $this->report($this->transfer(), 'copyright', 2);

        [$urgent, $other] = $this->queued();
        $this->assertStringContainsString('URGENTE', $urgent);
        $this->assertStringContainsString('Abuso sessuale su minori', $urgent);
        $this->assertStringContainsString('il link resta attivo finché non decidi', $urgent);
        $this->assertStringNotContainsString('URGENTE', $other);
        $this->assertStringContainsString('Il link è ancora attivo', $other);
        foreach ([$t->uuid, 'descrizione riservata', 'chi@esempio.it', '198.51', config('admin.path').'/', 'http'] as $secret) {
            $this->assertStringNotContainsString($secret, $urgent.$other);
        }
    }

    public function test_repeated_reports_send_one_alert_plus_the_automatic_block(): void
    {
        Queue::fake();
        config(['filedrop.auto_disable_after_reports' => 3]);
        $this->connected();
        $t = $this->transfer();
        $this->report($t, 'malware', 1);
        $this->report($t, 'malware', 2);
        $this->assertCount(1, $this->queued());
        $this->report($t, 'malware', 3);
        $this->assertCount(2, $this->queued());
        $this->assertStringContainsString('si è bloccato da solo', $this->queued()[1]);
        $this->assertTrue($t->fresh()->isHeld());
    }

    public function test_a_flood_is_summed_up_and_never_hides_urgent_reports(): void
    {
        Queue::fake();
        $this->connected();
        $links = array_map(fn () => $this->transfer(), range(1, 13));
        foreach ($links as $n => $t) {
            $this->report($t, 'other', $n + 1);
        }
        $this->assertCount(11, $this->queued());
        $this->assertStringContainsString('molte segnalazioni', $this->queued()[10]);

        $this->report($links[0], 'csam', 50);
        $this->assertStringContainsString('URGENTE', $this->queued()[11]);
        $this->travel(61)->minutes();
        $this->report($links[1], 'other', 51);
        $this->assertCount(13, $this->queued());
    }

    public function test_reports_work_without_alerts_and_even_if_they_break(): void
    {
        Queue::fake();
        $this->report($this->transfer(), 'malware');
        Queue::assertNotPushed(SendAdminAlert::class);

        Schema::drop('admin_alerts');
        $t = $this->transfer();
        $this->report($t, 'csam', 2);
        $this->assertTrue($t->hasOpenMinorsReport());
        $this->login();
        $this->get($this->base.'/segnalazioni')->assertOk();
    }

    public function test_telegram_errors_are_retried_or_shown_and_never_reveal_the_token(): void
    {
        $this->connected();
        $alerts = app(TelegramAlerts::class);

        // Non risponde: il job fallisce e la coda riprova.
        Http::fake(['*' => fn () => throw new ConnectionException('cURL error 28 for https://api.telegram.org/bot'.self::TOKEN.'/sendMessage')]);
        try {
            (new SendAdminAlert('ciao'))->handle($alerts);
            $this->fail('doveva riprovare');
        } catch (\RuntimeException $e) {
            $this->assertStringNotContainsString(self::TOKEN, (string) $e);
            $this->assertNull($e->getPrevious());
        }
        $this->assertStringContainsString('non risponde', $alerts->status()['last_error']);

        // Anche un errore imprevisto del client HTTP esce senza indirizzo né token.
        foreach ([new \RuntimeException('bot'.self::TOKEN), new \TypeError('bot'.self::TOKEN)] as $error) {
            Http::swap(new \Illuminate\Http\Client\Factory);
            Http::fake(['*' => fn () => throw $error]);
            try {
                $alerts->send('ciao');
                $this->fail('doveva fallire');
            } catch (\App\Exceptions\TelegramException $e) {
                $this->assertSame('Telegram non risponde: riprova tra poco.', $e->getMessage());
                $this->assertStringNotContainsString(self::TOKEN, (string) $e);
                $this->assertNull($e->getPrevious());
            }
        }

        // Bot bloccato: riprovare non serve, lo si dice nell'area admin.
        $this->swapTelegram(['ok' => false, 'error_code' => 403], 403);
        (new SendAdminAlert('ciao'))->handle($alerts);
        $this->login();
        $this->get($this->base.'/avvisi')->assertOk()->assertSee('forse l&#039;hai bloccato', false);
        $this->get($this->base.'/segnalazioni')->assertOk()->assertSee('non è partito');

        $this->swapTelegram(['ok' => true, 'result' => []], 200);
        (new SendAdminAlert('ciao'))->handle($alerts);
        $this->assertNull($alerts->status()['last_error']);
    }

    private function swapTelegram(array $body, int $status): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['https://api.telegram.org/*' => Http::response($body, $status)]);
    }

    public function test_privacy_mentions_alerts_in_both_languages(): void
    {
        foreach (['it' => 'può ricevere un avviso su Telegram', 'en' => 'may receive an alert on Telegram'] as $locale => $text) {
            $this->withHeader('Accept-Language', $locale)->get('/privacy')->assertOk()->assertSee($text);
        }
    }
}

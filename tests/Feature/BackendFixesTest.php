<?php

namespace Tests\Feature;

use App\Jobs\DeleteStoredObject;
use App\Models\AbuseReport;
use App\Models\FileRequest;
use App\Models\Transfer;
use App\Services\Admin\AdminAccounts;
use App\Services\Admin\CloudflareAccess;
use App\Services\Admin\TransferTable;
use App\Services\Admin\TwoFactor;
use App\Services\PasswordGuard;
use App\Services\R2Multipart;
use App\Services\SecurityLog;
use App\Services\SiteStats;
use App\Services\StorageBrake;
use App\Services\Totp;
use App\Services\TrafficCap;
use App\Support\EnvFile;
use App\Support\Size;
use Aws\Command;
use Aws\Exception\AwsException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use League\Flysystem\UnableToDeleteFile;
use Tests\TestCase;

require_once __DIR__.'/TransferFlowTest.php';

/** R2 finto che esegue qualcosa mentre una chiamata è in corso (richieste simultanee) o che fallisce. */
class RacingR2 extends FakeR2Multipart
{
    public ?\Closure $duringComplete = null;

    public ?\Closure $duringAbort = null;

    public bool $deleteFails = false;

    public ?\Throwable $deleteError = null;

    public array $copies = [];

    public array $deleted = [];

    public function complete(string $key, string $uploadId, array $parts): void
    {
        parent::complete($key, $uploadId, $parts);
        [$hook, $this->duringComplete] = [$this->duringComplete, null];
        $hook && $hook();
    }

    public function abort(string $key, string $uploadId): void
    {
        parent::abort($key, $uploadId);
        [$hook, $this->duringAbort] = [$this->duringAbort, null];
        $hook && $hook();
    }

    public function copy(string $from, string $to, int $size, int $partSize = 268435456): void
    {
        $this->copies[] = [$from, $to];
        parent::copy($from, $to, $size, $partSize);
    }

    public function delete(string $key): void
    {
        if ($this->deleteFails) {
            throw $this->deleteError ?? new \RuntimeException('R2 non risponde');
        }
        $this->deleted[] = $key;
        parent::delete($key);
    }
}

/** Regressioni degli interventi di dicembre 2026 su upload, download, quarantena e area admin. */
class BackendFixesTest extends TestCase
{
    use RefreshDatabase;

    private const MB = 1024 * 1024;

    private RacingR2 $r2;

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();
        config(['filedrop.chunk_size_bytes' => 5 * self::MB, 'services.turnstile.site_key' => null, 'services.turnstile.secret_key' => null,
            'admin.username' => 'titolare', 'admin.password_hash' => password_hash('Segreta-Lunga-123', PASSWORD_BCRYPT, ['cost' => 4]),
            'admin.totp_secret' => '', 'admin.require_totp' => false]);
        $this->r2 = new RacingR2;
        $this->app->instance(R2Multipart::class, $this->r2);
        $this->base = '/'.config('admin.path');
    }

    private function init(array $extra = []): array
    {
        return $this->postJson('/api/transfers/multipart/init', $extra + ['size_bytes' => 12 * self::MB, 'encrypted_meta' => 'AbC', 'expiry_days' => 3])->assertCreated()->json();
    }

    private function complete(array $i)
    {
        return $this->postJson("/api/transfers/{$i['uuid']}/multipart/complete", ['upload_token' => $i['upload_token'],
            'parts' => array_map(fn ($n) => ['PartNumber' => $n, 'ETag' => "e{$n}"], range(1, $i['parts_count']))]);
    }

    private function ready(array $extra = []): Transfer
    {
        $i = $this->init($extra);
        $this->complete($i)->assertOk();

        return Transfer::findOrFail($i['uuid']);
    }

    private function login(array $extra = []): void
    {
        $this->post($this->base.'/login', ['username' => 'titolare', 'password' => 'Segreta-Lunga-123'] + $extra)->assertRedirect($this->base);
    }

    private function used(): int
    {
        return app(TrafficCap::class)->status()['upload'];
    }

    private function fileRequest(): FileRequest
    {
        $r = new FileRequest(['encrypted_meta' => 'x', 'owner_token_hash' => str_repeat('a', 64), 'max_uploads' => 5, 'expires_at' => now()->addDays(3)]);
        $r->uuid = (string) \Illuminate\Support\Str::uuid7();
        $r->save();

        return $r;
    }

    /* ---------------------------- Quarantena ---------------------------- */

    public function test_file_held_again_after_false_positive_is_not_copied_nor_deleted(): void
    {
        $t = $this->ready();
        $key = "quarantine/{$t->uuid}/payload.enc";
        $link = "{$this->base}/link/{$t->uuid}";
        $this->login();
        $this->post("{$link}/quarantena")->assertRedirect();
        $this->artisan('app:preserve-held-transfers')->assertSuccessful();
        $this->post("{$link}/falso-positivo", ['confirm' => '1'])->assertRedirect();
        $this->assertSame([$key, null], [$t->fresh()->object_key, $t->fresh()->held_object_key]);

        $this->post("{$link}/quarantena")->assertRedirect();
        Queue::fake();
        $copies = count($this->r2->copies);
        $this->artisan('app:preserve-held-transfers')->assertSuccessful();

        $this->assertSame($key, $t->fresh()->held_object_key);
        $this->assertNull($t->fresh()->held_error);
        $this->assertArrayHasKey($key, $this->r2->objects);
        $this->assertCount($copies, $this->r2->copies);
        Queue::assertNothingPushed();
    }

    public function test_file_held_again_but_gone_from_r2_is_reported_as_missing(): void
    {
        $t = $this->ready();
        $key = "quarantine/{$t->uuid}/payload.enc";
        $t->forceFill(['object_key' => $key, 'held_at' => now(), 'disabled_at' => now()])->save();

        $this->artisan('app:preserve-held-transfers')->assertFailed();
        $this->assertNull($t->fresh()->held_object_key);
        $this->assertStringContainsString('non è più su R2', $t->fresh()->held_error);
    }

    /* ------------------------- Cloudflare Access ------------------------ */

    public function test_cloudflare_access_normalizes_domain_and_refreshes_rotated_keys(): void
    {
        // Come lo si copia dal browser: con https:// e la barra finale.
        config(['admin.access_team_domain' => ' https://team.cloudflareaccess.com/ ', 'admin.access_audience' => 'aud-1']);
        $keys = [];
        $certs = [];
        foreach (['vecchia', 'nuova'] as $kid) {
            $keys[$kid] = openssl_pkey_new(['private_key_bits' => 2048]);
            openssl_x509_export(openssl_csr_sign(openssl_csr_new(['commonName' => 'x'], $keys[$kid]), null, $keys[$kid], 1), $pem);
            $certs[$kid] = ['kid' => $kid, 'cert' => $pem];
        }
        $published = ['vecchia'];
        $down = false;
        Http::fake(function (ClientRequest $r) use (&$published, &$down, $certs) {
            $this->assertSame('https://team.cloudflareaccess.com/cdn-cgi/access/certs', $r->url());

            return $down ? Http::response('', 500) : Http::response(['public_certs' => array_map(fn ($k) => $certs[$k], $published)]);
        });
        $b64 = fn ($d) => rtrim(strtr(base64_encode($d), '+/', '-_'), '=');
        $allows = function (string $kid, ?string $signedWith = null) use ($keys, $b64): bool {
            $body = $b64(json_encode(['alg' => 'RS256', 'kid' => $kid])).'.'.$b64(json_encode(['aud' => ['aud-1'], 'iss' => 'https://team.cloudflareaccess.com', 'exp' => now()->addHour()->timestamp + 86400]));
            openssl_sign($body, $sig, $keys[$signedWith ?? $kid], OPENSSL_ALGO_SHA256);
            $request = Request::create('/');
            $request->headers->set('Cf-Access-Jwt-Assertion', $body.'.'.$b64($sig));

            return app(CloudflareAccess::class)->allows($request);
        };

        $this->assertTrue($allows('vecchia'));
        $this->assertTrue($allows('vecchia'));
        Http::assertSentCount(1);

        // kid inventati a raffica: nessuna richiesta in più entro il minuto, e chi ha la chiave giusta entra.
        foreach (range(1, 5) as $n) {
            $this->assertFalse($allows("inventato-{$n}", 'vecchia'));
        }
        Http::assertSentCount(1);
        $this->assertTrue($allows('vecchia'));

        // Rotazione: la chiave nuova si legge subito, senza aspettare l'ora della cache.
        $this->travel(61)->seconds();
        $published = ['vecchia', 'nuova'];
        $this->assertTrue($allows('nuova'));
        Http::assertSentCount(2);

        // Cloudflare non risponde: un solo tentativo al minuto e i certificati già letti restano validi.
        $this->travel(61)->seconds();
        $down = true;
        $this->assertFalse($allows('inventato', 'nuova'));
        $this->assertFalse($allows('inventato', 'nuova'));
        Http::assertSentCount(3);
        $this->assertTrue($allows('nuova'));
    }

    /* ------------------------------ Upload ------------------------------ */

    public function test_complete_answers_409_and_cleans_r2_if_cancelled_meanwhile(): void
    {
        $i = $this->init();
        $key = Transfer::findOrFail($i['uuid'])->object_key;
        $this->r2->duringComplete = fn () => Transfer::whereKey($i['uuid'])->delete();

        $this->complete($i)->assertStatus(409)->assertJsonPath('message', 'Questo upload non è più in corso.')->assertJsonMissingPath('share_url');
        $this->assertArrayNotHasKey($key, $this->r2->objects);
        $today = app(SiteStats::class)->daily(1);
        $this->assertSame(0, end($today)['transfers_completed']);
        $this->assertFalse(DB::table('security_log')->where('event', 'upload_completed')->exists());

        // R2 non risponde proprio adesso: ci riprova la coda.
        Queue::fake();
        $i = $this->init();
        $key = Transfer::findOrFail($i['uuid'])->object_key;
        $this->r2->deleteFails = true;
        $this->r2->duringComplete = fn () => Transfer::whereKey($i['uuid'])->delete();
        $this->complete($i)->assertStatus(409);
        Queue::assertPushed(DeleteStoredObject::class, fn ($job) => $job->objectKey === $key);
    }

    public function test_two_complete_together_keep_the_file_and_count_once(): void
    {
        $i = $this->init();
        $key = Transfer::findOrFail($i['uuid'])->object_key;
        $first = null;
        $this->r2->duringComplete = function () use ($i, &$first) {
            $first = $this->complete($i);
        };

        $this->complete($i)->assertOk()->assertJsonPath('share_url', route('transfers.show', $i['uuid']));
        $first->assertOk();
        $this->assertArrayHasKey($key, $this->r2->objects);
        $this->assertTrue(Transfer::findOrFail($i['uuid'])->isAvailable());
        $this->assertSame([1, 12 * self::MB], $this->completedToday());
    }

    public function test_complete_updates_counters_once(): void
    {
        $t = $this->ready();
        $this->assertSame([1, 12 * self::MB], $this->completedToday());
        $this->assertNull($t->r2_upload_id);
        $this->assertNotNull($t->completed_at);
    }

    /** Solo i contatori in cache, che restano anche dopo la cancellazione del transfer. */
    private function completedToday(): array
    {
        $day = SiteStats::day();

        return [(int) Cache::get("stats:{$day}:transfers_completed"), (int) Cache::get("stats:{$day}:bytes_completed")];
    }

    public function test_abort_never_deletes_an_upload_completed_meanwhile(): void
    {
        $i = $this->init();
        $this->r2->duringAbort = fn () => $this->complete($i)->assertOk();

        $this->postJson("/api/transfers/{$i['uuid']}/multipart/abort", ['upload_token' => $i['upload_token']])->assertStatus(409);
        $t = Transfer::findOrFail($i['uuid']);
        $this->assertTrue($t->isReady());
        $this->assertArrayHasKey($t->object_key, $this->r2->objects);
        $this->assertSame(12 * self::MB, $this->used());
    }

    public function test_two_aborts_together_give_quota_and_slot_back_once(): void
    {
        $r = $this->fileRequest();
        $other = $this->init(['request_uuid' => $r->uuid, 'wrapped_key' => 'abc']);
        $i = $this->init(['request_uuid' => $r->uuid, 'wrapped_key' => 'abc']);
        $abort = fn () => $this->postJson("/api/transfers/{$i['uuid']}/multipart/abort", ['upload_token' => $i['upload_token']])->assertNoContent();
        $this->r2->duringAbort = $abort;
        $abort();

        $this->assertSame(1, $r->fresh()->uploads_count);
        $this->assertSame(12 * self::MB, $this->used());
        $this->assertNotNull(Transfer::find($other['uuid']));
    }

    public function test_init_rolls_everything_back_if_the_record_cannot_be_saved(): void
    {
        $r = $this->fileRequest();
        $body = ['size_bytes' => 12 * self::MB, 'encrypted_meta' => 'AbC', 'request_uuid' => $r->uuid, 'wrapped_key' => 'abc'];
        $fail = true;
        Transfer::creating(function () use (&$fail) {
            if ($fail) {
                throw new \RuntimeException('database pieno');
            }
        });

        $this->postJson('/api/transfers/multipart/init', $body)->assertStatus(500);
        $this->assertSame(['up-0'], $this->r2->aborted);
        $this->assertSame([], $this->r2->uploads);
        $this->assertSame(0, $this->used());
        $this->assertSame(0, (int) DB::table('upload_quotas')->sum('bytes'));
        $this->assertSame(0, $r->fresh()->uploads_count);
        $this->assertSame(0, Transfer::count());

        $fail = false;
        $this->postJson('/api/transfers/multipart/init', $body)->assertCreated();
        $this->assertSame([1, 12 * self::MB], [$r->fresh()->uploads_count, $this->used()]);
    }

    /** Il record c'è già ma la prenotazione non si salva: via anche il record, che non avrebbe più il suo multipart. */
    public function test_init_rollback_keeps_the_original_error_and_removes_the_record(): void
    {
        $this->withoutExceptionHandling();
        Transfer::created(fn () => throw new \RuntimeException('errore originale'));
        $this->r2->duringAbort = fn () => throw new \RuntimeException('R2 non risponde');

        try {
            $this->init();
            $this->fail('init doveva fallire');
        } catch (\RuntimeException $e) {
            $this->assertSame('errore originale', $e->getMessage());
        }
        $this->assertSame([0, 0], [Transfer::count(), $this->used()]); // la quota torna anche se R2 non risponde
    }

    /* ------------------------- Ripresa download ------------------------- */

    public function test_download_can_be_resumed_only_for_the_configured_hours(): void
    {
        $this->assertSame(24, config('filedrop.download_resume_hours'));
        config(['filedrop.download_resume_hours' => 10]);
        $t = $this->ready(['expiry_days' => 30]);
        $url = "/api/transfers/{$t->uuid}/download/resume";
        $ticket = $this->postJson("/t/{$t->uuid}/download")->assertOk()->json('resume_ticket');

        $this->travel(9)->hours();
        $this->postJson($url, ['ticket' => $ticket])->assertOk();
        $this->travel(61)->minutes();
        $this->postJson($url, ['ticket' => $ticket])->assertStatus(410)
            ->assertJsonPath('message', 'Il tempo per riprendere questo download è finito. Ricarica la pagina e scaricalo di nuovo.');
        $this->postJson("/t/{$t->uuid}/download")->assertOk(); // il link funziona ancora

        // Mai oltre la scadenza del link.
        config(['filedrop.download_resume_hours' => 24 * 60]);
        $ticket = $this->postJson("/t/{$t->uuid}/download")->assertOk()->json('resume_ticket');
        $this->travelTo($t->expires_at->copy()->addMinute());
        $this->postJson($url, ['ticket' => $ticket])->assertStatus(410);
    }

    public function test_pages_tell_how_long_a_download_can_be_resumed(): void
    {
        config(['filedrop.download_resume_hours' => 13]);
        foreach (['it' => 'al massimo 13 ore', 'en' => 'for 13 hours at most'] as $locale => $text) {
            $this->withHeader('Accept-Language', $locale)->get('/sicurezza')->assertOk()->assertSee($text);
        }
        $this->get('/t/'.$this->ready()->uuid)->assertOk()->assertSee('resumeHours', false)->assertSee('13', false);
    }

    public function test_resume_waits_when_downloads_count_and_the_cap_is_reached(): void
    {
        config(['filedrop.traffic_limit_bytes' => 30 * self::MB, 'filedrop.traffic_count' => 'both']);
        $cap = app(TrafficCap::class);
        $t = $this->ready();
        $url = "/api/transfers/{$t->uuid}/download/resume";
        $ticket = $this->postJson("/t/{$t->uuid}/download")->assertOk()->json('resume_ticket');

        $this->postJson($url, ['ticket' => $ticket])->assertOk();
        $this->assertSame(24 * self::MB, $cap->status()['used']); // i byte non si contano di nuovo

        $cap->take(TrafficCap::DOWNLOAD, 6 * self::MB);
        $this->postJson($url, ['ticket' => $ticket])->assertStatus(429)->assertJsonPath('message', $cap->message());
        $this->assertSame(30 * self::MB, $cap->status()['used']);
        $this->assertSame(1, DB::table('security_log')->where('event', 'traffic_limit')->count());

        config(['filedrop.traffic_count' => 'upload']); // predefinito: i download non si fermano mai
        $this->postJson($url, ['ticket' => $ticket])->assertOk();
        config(['filedrop.traffic_count' => 'both', 'filedrop.traffic_limit_bytes' => 0]); // nessun tetto
        $this->postJson($url, ['ticket' => $ticket])->assertOk();
    }

    /* ---------------------------- Area admin ---------------------------- */

    public function test_expired_session_answers_401_to_scripts_and_redirects_pages(): void
    {
        $this->login();
        $expired = ['admin.last_seen' => time() - 16 * 60];
        $this->withSession($expired)->get($this->base.'/live')->assertStatus(401)
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertDontSee('name="password"', false);
        $this->assertNull(session('admin.fingerprint'));
        $this->getJson($this->base.'/link')->assertStatus(401);
        $this->get($this->base)->assertRedirect($this->base.'/login');
        $this->assertStringContainsString('response.status === 401', file_get_contents(public_path('js/admin.js')));
    }

    /** L'account sparisce tra il controllo della sessione e la lettura dei permessi: nessun accesso, tanto meno pieno. */
    public function test_session_without_an_account_is_closed(): void
    {
        $id = DB::table('admin_users')->insertGetId(['username' => 'collega', 'role' => 'readonly', 'password_hash' => 'x', 'totp_secret' => 'y', 'created_by' => 'titolare', 'created_at' => now(), 'updated_at' => now()]);
        $session = ['admin.user' => $id, 'admin.fingerprint' => AdminAccounts::fingerprint(AdminAccounts::find($id)), 'admin.login_at' => time(), 'admin.last_seen' => time()];
        $this->withSession($session)->get($this->base)->assertOk();

        $reads = 0;
        DB::listen(function ($q) use (&$reads) {
            if (preg_match('/^select .*admin_users/', $q->sql) && ++$reads === 1) {
                DB::table('admin_users')->delete();
            }
        });
        $this->withSession($session)->get($this->base)->assertRedirect($this->base.'/login');
        $this->assertNull(session('admin.user'));
    }

    public function test_new_recovery_codes_need_the_app_code(): void
    {
        $secret = Totp::generateSecret();
        $codes = app(TwoFactor::class)->enable($secret);
        $this->login(['code' => $codes[0]]);

        $this->post($this->base.'/codici-recupero', ['code' => $codes[1]])->assertSessionHasErrors('code');
        $this->assertSame(7, app(TwoFactor::class)->recoveryCodesLeft()); // rifiutato senza consumarlo

        $this->post($this->base.'/codici-recupero', ['code' => Totp::code($secret, intdiv(time(), 30))])->assertOk()->assertSee('<li>', false);
        $this->assertSame(8, app(TwoFactor::class)->recoveryCodesLeft());
        $this->assertNull(app(TwoFactor::class)->verify($codes[1])); // quelli vecchi non valgono più
    }

    /** Vettori della RFC 6238 (SHA-1, ultime 6 cifre) e tolleranza di un solo intervallo. */
    public function test_totp_matches_the_rfc_and_accepts_one_step(): void
    {
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
        foreach ([59 => '287082', 1111111109 => '081804', 1111111111 => '050471', 1234567890 => '005924', 2000000000 => '279037'] as $at => $code) {
            $this->assertSame($code, Totp::code($secret, intdiv($at, 30)));
        }
        foreach ([-2 => false, -1 => true, 0 => true, 1 => true, 2 => false] as $delta => $ok) {
            Cache::flush();
            $this->assertSame($ok, Totp::verify($secret, Totp::code($secret, 1000 + $delta), 1000 * 30), "intervallo {$delta}");
        }
    }

    /* ------------------------- Bug minori e .env ------------------------ */

    public function test_ip_mask(): void
    {
        foreach ([
            '198.51.100.7' => '198.51.x.x',
            '::ffff:198.51.100.7' => '198.51.x.x',
            '2a01:4f8:1:2::5' => '2a01:4f8:x:x:…',
            '2a01::5' => '2a01:0:x:x:…',
            '::1' => '0:0:x:x:…',
            '198.51.100.0/24' => '198.51.x.x',
            '2001:db8:1:2::/64' => '2001:db8:x:x:…',
            'inventato' => '…',
            '' => '',
        ] as $ip => $masked) {
            $this->assertSame($masked, SecurityLog::mask($ip), $ip);
        }
    }

    /** Un file di config letto con queste variabili (null = assente), qualunque sia il .env di chi lancia i test. */
    private function configWith(string $file, array $env): array
    {
        $repository = \Illuminate\Support\Env::getRepository();
        $set = fn (string $k, ?string $v) => $v === null ? $repository->clear($k) : $repository->set($k, $v);
        $before = array_combine(array_keys($env), array_map(fn ($k) => $repository->get($k), array_keys($env)));
        array_map($set, array_keys($env), $env);
        try {
            return require config_path($file.'.php');
        } finally {
            array_map($set, array_keys($before), $before);
        }
    }

    public function test_max_size_is_exactly_30_gib(): void
    {
        $this->assertSame(30 * 1024 ** 3, $this->configWith('filedrop', ['FILEDROP_MAX_SIZE_BYTES' => null])['max_size_bytes']);
        $this->assertSame('30 GB', Size::label(30 * 1024 ** 3));
    }

    public function test_admin_password_command_writes_values_phpdotenv_reads_back(): void
    {
        $dir = sys_get_temp_dir().'/env-'.uniqid();
        mkdir($dir);
        $file = $dir.'/.env';
        file_put_contents($file, "APP_NAME=Prova\nADMIN_USERNAME=titolare\nADMIN_PASSWORD_HASH=\nDOPO=si\n");
        $this->app->useEnvironmentPath($dir);
        $read = fn () => \Dotenv\Dotenv::parse(file_get_contents($file));

        try {
            foreach (['con spazio', 'a#b', "a'b", 'a"b', "a\nB=1", 'ab', ''] as $bad) {
                $this->artisan('app:admin-password', ['--generate' => true, '--username' => $bad])->assertFailed();
            }
            $this->assertSame(['titolare', ''], [$read()['ADMIN_USERNAME'], $read()['ADMIN_PASSWORD_HASH']]);

            $this->artisan('app:admin-password', ['--username' => 'nuovo.nome'])
                ->expectsQuestion('Nuova password (almeno 12 caratteri)', 'Una-Password-Lunga-1')
                ->expectsQuestion('Ripeti la password', 'Una-Password-Lunga-1')->assertSuccessful();
            $this->assertTrue(Hash::check('Una-Password-Lunga-1', $read()['ADMIN_PASSWORD_HASH']));
            $this->assertSame(['Prova', 'nuovo.nome', 'si'], [$read()['APP_NAME'], $read()['ADMIN_USERNAME'], $read()['DOPO']]);

            foreach (['$2y$12$abc.DEF/ghi', 'con spazio # e altro', "l'apice \$HOME", 'doppie "virgolette"', 'barra \\ rovesciata', ''] as $value) {
                EnvFile::set('DOPO', $value);
                $this->assertSame($value, $read()['DOPO']);
            }
        } finally {
            unlink($file);
            rmdir($dir);
        }
    }

    public function test_session_cookie_is_secure_when_the_site_is_https(): void
    {
        $secure = fn (?string $url, ?string $explicit) => $this->configWith('session', ['APP_URL' => $url, 'SESSION_SECURE_COOKIE' => $explicit])['secure'];
        $this->assertTrue($secure('https://esempio.it', null));
        $this->assertNull($secure('http://localhost', null));
        $this->assertFalse($secure('https://esempio.it', 'false'));
        $this->assertTrue($secure('http://localhost', 'true'));
    }

    public function test_open_csam_report_stops_the_cleanup_but_not_the_link(): void
    {
        $t = $this->ready(['expiry_days' => 1]);
        $other = $this->ready(['expiry_days' => 1]);
        Log::spy();
        $this->postJson("/t/{$t->uuid}/report", ['reason' => 'csam'])->assertCreated();
        $this->postJson("/t/{$other->uuid}/report", ['reason' => 'copyright'])->assertCreated();
        Log::shouldHaveReceived('critical')->once()->withArgs(fn ($m, $c) => str_contains($m, 'CSAM') && $c['transfer'] === $t->uuid);
        $this->assertTrue($t->fresh()->isAvailable()); // una sola segnalazione non fa sparire il file

        $this->travel(2)->days();
        $this->artisan('app:prune-transfers')->assertSuccessful();
        $this->assertSame([$t->uuid], Transfer::pluck('uuid')->all());
        $this->assertArrayHasKey($t->object_key, $this->r2->objects);
        $this->postJson("/t/{$t->uuid}/download")->assertStatus(410); // scaduto: non si scarica comunque

        AbuseReport::where('transfer_uuid', $t->uuid)->update(['status' => AbuseReport::STATUS_RESOLVED]);
        $this->artisan('app:prune-transfers')->assertSuccessful();
        $this->assertSame(0, Transfer::count());
    }

    public function test_right_password_clears_the_failed_attempts(): void
    {
        $t = $this->ready(['password' => 'segreta123']);
        $guard = app(PasswordGuard::class);
        foreach (range(1, 4) as $n) {
            $guard->recordFailure($t, '10.0.0.1');
        }
        $guard->recordSuccess($t, '10.0.0.1');
        $guard->recordFailure($t, '10.0.0.1');
        $this->assertNull($guard->lockedFor($t, '10.0.0.1')); // senza azzerare sarebbe il quinto errore: bloccato
    }

    /* -------------------- Query della dashboard --------------------- */

    /** 180 transfer: tutte le combinazioni che interessano i contatori, con dimensioni e scadenze diverse. */
    private function mixedTransfers(): void
    {
        $n = 0;
        foreach (array_merge(...array_fill(0, 5, ['ready', 'uploading', 'pending'])) as $status) {
            foreach ([-1, 1] as $expiry) {
                foreach (['', 'disabled', 'held'] as $moderation) {
                    foreach ([null, 2] as $limit) {
                        $n++;
                        $t = new Transfer([
                            'object_key' => 'transfers/'.[1, 3, 7, 15, 30][$n % 5]."d/{$n}/payload.enc",
                            'size_bytes' => [99 * self::MB, 100 * self::MB, 1024 ** 3, 10 * 1024 ** 3, 11 * 1024 ** 3][$n % 5],
                            'status' => $status, 'expires_at' => now()->addDays($expiry), 'max_downloads' => $limit,
                            'upload_token_hash' => "h{$n}", 'is_encrypted' => $n % 4 !== 0, 'parts_count' => $n % 4 !== 0 ? $n : null,
                            'password_hash' => $n % 3 ? null : 'x', 'request_uuid' => $n % 5 ? null : '01900000-0000-7000-8000-000000000000', 'uploader_ip_hash' => $n % 7 ? 'ip'.($n % 4) : null,
                            'completed_at' => $status === 'ready' ? now()->subDays($n % 9) : null,
                        ]);
                        $t->forceFill([
                            'disabled_at' => $moderation === '' ? null : now(), 'held_at' => $moderation === 'held' ? now() : null,
                            'download_count' => $n % 4, 'first_downloaded_at' => $n % 4 ? now() : null, 'created_at' => now()->subDays($n % 9),
                        ])->save();
                        if ($n % 6 === 0) {
                            AbuseReport::create(['transfer_uuid' => $t->uuid, 'reason' => 'other', 'reporter_ip_hash' => 'a']);
                            AbuseReport::create(['transfer_uuid' => $t->uuid, 'reason' => 'other', 'reporter_ip_hash' => 'b']);
                        }
                    }
                }
            }
        }
        DB::table('deleted_transfers')->insert(['uuid' => '01900000-0000-7000-8000-000000000001', 'deleted_at' => now()]);
    }

    /** I valori di overview() con una query per numero, com'erano prima di unirle. */
    private function overviewOneByOne(): array
    {
        $all = fn () => Transfer::query();
        $active = fn () => $all()->where('status', 'ready')->whereNull('disabled_at')->where('expires_at', '>', now());
        $size = fn ($min, $max) => $active()->where('size_bytes', '>=', $min)->where('size_bytes', '<', $max)->count();

        return [
            'active' => $active()->count(),
            'active_protected' => $active()->whereNotNull('password_hash')->count(),
            'active_download_limited' => $active()->whereNotNull('max_downloads')->count(),
            'active_downloads' => (int) $active()->sum('download_count'),
            'active_downloaded' => $active()->whereNotNull('first_downloaded_at')->count(),
            'active_from_requests' => $active()->whereNotNull('request_uuid')->count(),
            'active_by_days' => collect([1, 3, 7, 15, 30])->mapWithKeys(fn ($d) => [$d => $active()->where('object_key', 'like', "transfers/{$d}d/%")->count()])->all(),
            'storage_brake' => app(StorageBrake::class)->active(),
            'uploading' => $all()->where('status', 'uploading')->count(),
            'expired_waiting' => $all()->where('expires_at', '<=', now())->count(),
            'disabled' => $all()->whereNotNull('disabled_at')->count(),
            'sizes' => [
                '< 100 MB' => $size(0, 100 * 1024 ** 2), '100 MB – 1 GB' => $size(100 * 1024 ** 2, 1024 ** 3),
                '1 – 10 GB' => $size(1024 ** 3, 10 * 1024 ** 3), '> 10 GB' => $size(10 * 1024 ** 3, PHP_INT_MAX),
            ],
            'stored_bytes' => app(StorageBrake::class)->storedBytes(),
            'uploading_bytes' => (int) $all()->where('status', 'uploading')->sum('size_bytes'),
        ];
    }

    public function test_dashboard_totals_match_one_query_per_number(): void
    {
        $this->freezeTime();
        $table = new TransferTable;
        $tableOneByOne = fn () => [
            'tutti' => Transfer::count(),
            'attivi' => Transfer::where('status', 'ready')->whereNull('disabled_at')->where('expires_at', '>', now())
                ->where(fn ($q) => $q->whereNull('max_downloads')->orWhereColumn('download_count', '<', 'max_downloads'))->count(),
            'scaduti' => Transfer::whereNull('held_at')->where('expires_at', '<=', now())->count(),
            'password' => Transfer::whereNotNull('password_hash')->count(),
            'segnalati' => Transfer::whereHas('reports')->count(),
            'disattivati' => Transfer::whereNotNull('disabled_at')->whereNull('held_at')->count(),
            'quarantena' => Transfer::whereNotNull('held_at')->count(),
            'in-corso' => Transfer::where('status', '!=', 'ready')->count(),
            'cancellati' => DB::table('deleted_transfers')->count(),
        ];

        foreach (['tabella vuota', 'tutte le combinazioni', 'freno attivo'] as $case) {
            if ($case === 'tutte le combinazioni') {
                $this->mixedTransfers();
            }
            if ($case === 'freno attivo') {
                config(['filedrop.long_expiry_max_stored_bytes' => 1000]);
            }
            $overview = app(SiteStats::class)->overview();
            $expected = $this->overviewOneByOne();
            $this->assertSame($expected, array_intersect_key($overview, $expected), $case); // stessi valori, tipi e ordine
            $this->assertSame($tableOneByOne(), $table->counts(), $case);
        }
        $this->assertTrue($overview['storage_brake']);
        $this->assertNotContains(0, $expected['active_by_days']);

        // Ogni filtro elenca tanti link quanti ne dice il suo contatore.
        foreach ($table->counts() as $filter => $n) {
            if ($filter !== 'cancellati') {
                $this->assertSame($n, $table->query($filter, '', 'creato', false)->get()->count(), $filter);
            }
        }
    }

    public function test_daily_series_reads_the_counters_once(): void
    {
        $day = fn (int $ago) => now(SiteStats::timezone())->startOfDay()->subDays($ago)->format('Y-m-d');
        $this->mixedTransfers();
        Cache::flush(); // via i contatori appena creati: contano le righe del database e questi tre valori
        Cache::put("stats:{$day(0)}:downloads", 7);
        Cache::put("stats:{$day(29)}:bytes_created", 5);
        Cache::put("stats:{$day(30)}:downloads", 99); // fuori dal periodo

        $reads = 0;
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Cache\Events\RetrievingManyKeys::class, function () use (&$reads) {
            $reads++;
        });
        $series = app(SiteStats::class)->daily(30);
        $this->assertSame(1, $reads);

        $this->assertSame(array_map($day, range(29, 0)), array_keys($series));
        $this->assertSame([SiteStats::METRICS], array_values(array_unique(array_map(array_keys(...), array_values($series)), SORT_REGULAR)));
        $this->assertSame([7, 5, 0], [$series[$day(0)]['downloads'], $series[$day(29)]['bytes_created'], $series[$day(15)]['downloads']]);
        $this->assertSame(180, array_sum(array_column($series, 'transfers_created')));
        $this->assertSame(60, array_sum(array_column($series, 'transfers_completed')));
        $this->assertSame(array_slice($series, -7, null, true), app(SiteStats::class)->daily(7));
    }

    public function test_sizes_keep_their_format(): void
    {
        $t = new Transfer(['size_bytes' => 1610612736]);
        app()->setLocale('en');
        $this->assertSame(['1.5 GB', '1,5 GB'], [$t->humanSize(), SiteStats::bytes(1610612736)]);
        app()->setLocale('it');
        $this->assertSame(['1,5 GB', '0 B', '1.023 B', '2 GB', '2.048,0 TB'], [$t->humanSize(), Size::human(0), Size::human(1023), SiteStats::bytes(1610612736, 0), Size::human(2 * 1024 ** 5)]);
    }

    public function test_sender_deletion_is_retried_if_r2_fails(): void
    {
        $aws = new AwsException('giù', new Command('DeleteObject'), ['code' => 'InternalError']);

        // Il disco vero non lancia AwsException: la avvolge.
        foreach ([$aws, UnableToDeleteFile::atLocation('x', 'giù', $aws)] as $error) {
            Queue::fake();
            $i = $this->init();
            $this->complete($i)->assertOk();
            $key = Transfer::findOrFail($i['uuid'])->object_key;
            [$this->r2->deleteFails, $this->r2->deleteError] = [true, $error];

            $this->postJson("/api/transfers/{$i['uuid']}/delete", ['upload_token' => $i['upload_token']])->assertOk()->assertJson(['deleted' => true]);
            $this->assertNull(Transfer::find($i['uuid']));
            Queue::assertPushed(DeleteStoredObject::class, 1);
            Queue::assertPushed(DeleteStoredObject::class, fn ($job) => $job->objectKey === $key);

            // R2 torna: il job elimina davvero il file.
            $this->r2->deleteFails = false;
            $this->assertArrayHasKey($key, $this->r2->objects);
            (new DeleteStoredObject($key))->handle($this->r2);
            $this->assertArrayNotHasKey($key, $this->r2->objects);
        }

        // Senza errori nessun job.
        Queue::fake();
        $i = $this->init();
        $this->complete($i)->assertOk();
        $this->postJson("/api/transfers/{$i['uuid']}/delete", ['upload_token' => $i['upload_token']])->assertOk();
        Queue::assertNotPushed(DeleteStoredObject::class);
    }
}

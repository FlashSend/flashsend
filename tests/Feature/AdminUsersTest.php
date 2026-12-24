<?php

namespace Tests\Feature;

use App\Models\AbuseReport;
use App\Models\Feedback;
use App\Models\Transfer;
use App\Services\BanList;
use App\Services\SecurityLog;
use App\Services\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Altri amministratori: link monouso, 2FA proprio, nome nel registro, accesso revocabile, permessi. */
class AdminUsersTest extends TestCase
{
    use RefreshDatabase;

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.username' => 'titolare', 'admin.password_hash' => password_hash('Segreta-Lunga-123', PASSWORD_BCRYPT, ['cost' => 4]),
            'admin.totp_secret' => '', 'admin.require_totp' => false]);
        $this->base = '/'.config('admin.path');
    }

    private function loginOwner(): void
    {
        $this->post($this->base.'/login', ['username' => 'titolare', 'password' => 'Segreta-Lunga-123'])->assertRedirect($this->base);
    }

    private function logout(): void
    {
        $this->post($this->base.'/logout');
        $this->flushSession();
    }

    /** Crea "collega" come titolare e restituisce l'URL del link monouso. */
    private function invite(string $role = 'full'): string
    {
        $this->loginOwner();
        $this->post($this->base.'/amministratori', ['username' => 'Collega', 'role' => $role])->assertRedirect($this->base.'/amministratori');
        $page = $this->get($this->base.'/amministratori')->assertOk()->assertSee('Link di accesso per collega');
        preg_match('#/attiva/([A-Za-z0-9]{48})#', $page->getContent(), $m);
        $this->assertNotEmpty($m);
        // Il link si vede una volta sola.
        $this->get($this->base.'/amministratori')->assertDontSee('Link di accesso per collega');
        $this->logout();

        return $this->base.'/attiva/'.$m[1];
    }

    /** Collega usa il link: password + 2FA. Restituisce il segreto TOTP. */
    private function activate(string $link): string
    {
        $this->get($link)->assertOk()->assertSee('otpauth://', false)->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $key = collect(\Illuminate\Support\Arr::dot(session()->all()))->keys()->first(fn ($k) => str_starts_with($k, 'admin.setup_secret'));
        $secret = \Illuminate\Support\Facades\Crypt::decryptString(session($key));

        $this->from($link)->post($link, ['password' => 'corta1', 'password_confirmation' => 'corta1', 'code' => Totp::code($secret, intdiv(time(), 30))])
            ->assertSessionHasErrors('password');
        $this->from($link)->post($link, ['password' => 'Password-Collega-77', 'password_confirmation' => 'Password-Collega-77', 'code' => '000000'])
            ->assertSessionHasErrors('code');
        $this->post($link, ['password' => 'Password-Collega-77', 'password_confirmation' => 'Password-Collega-77', 'code' => Totp::code($secret, intdiv(time(), 30))])
            ->assertOk()->assertSee('Salva i codici di recupero');

        // Una volta sola.
        $this->get($link)->assertStatus(410);

        return $secret;
    }

    private function loginCollega(string $secret, ?string $code = null)
    {
        return $this->post($this->base.'/login', ['username' => 'collega', 'password' => 'Password-Collega-77', 'code' => $code ?? Totp::code($secret, intdiv(time(), 30) + 1)]);
    }

    public function test_second_admin_full_flow(): void
    {
        $secret = $this->activate($this->invite());
        $row = DB::table('admin_users')->where('username', 'collega')->first();
        $this->assertNotNull($row->password_hash);
        $this->assertStringNotContainsString($secret, (string) $row->totp_secret); // cifrato
        $this->assertNull($row->setup_token_hash);

        // Senza codice o con password sbagliata non entra.
        $this->post($this->base.'/login', ['username' => 'collega', 'password' => 'Password-Collega-77'])->assertSessionHasErrors('username');
        $this->flushSession();
        $this->post($this->base.'/login', ['username' => 'collega', 'password' => 'sbagliata', 'code' => Totp::code($secret, intdiv(time(), 30))])->assertSessionHasErrors('username');
        $this->flushSession();

        $this->loginCollega($secret)->assertRedirect($this->base);
        $this->get($this->base)->assertOk()->assertSee('Connesso come')->assertSee('collega')->assertDontSee('Amministratori');
        $this->get($this->base.'/log')->assertOk();
        $this->get($this->base.'/registro')->assertOk()->assertSee('chiedi al titolare un nuovo link')->assertDontSee('Genera nuovi codici di recupero');

        // Permessi completi: può bloccare un IP, ma non gestire gli account né il 2FA del titolare.
        $this->post($this->base.'/ip-bloccati', ['network' => '203.0.113.9', 'days' => 1])->assertRedirect();
        $this->assertSame(1, DB::table('blocked_uploaders')->count());
        $this->get($this->base.'/amministratori')->assertForbidden();
        $this->post($this->base.'/amministratori', ['username' => 'altro', 'role' => 'full'])->assertForbidden();
        $this->get($this->base.'/secondo-fattore')->assertForbidden();

        // Le sue azioni sono registrate a suo nome.
        $this->assertSame('collega', DB::table('admin_audit_log')->where('action', 'ban')->value('actor'));
        $this->assertSame('collega', DB::table('admin_audit_log')->where('action', 'login')->orderByDesc('id')->value('actor'));
        $this->assertSame('collega', DB::table('admin_audit_log')->where('action', 'admin_setup')->value('actor'));
        $this->assertSame('titolare', DB::table('admin_audit_log')->where('action', 'admin_invite')->value('actor'));
    }

    public function test_owner_can_revoke_access_immediately(): void
    {
        $secret = $this->activate($this->invite());
        $this->loginCollega($secret)->assertRedirect($this->base);
        $session = session()->all();
        $id = DB::table('admin_users')->value('id');

        // Il titolare toglie l'accesso (da un'altra sessione).
        $this->flushSession();
        $this->loginOwner();
        $this->post($this->base."/amministratori/{$id}/disattiva")->assertSessionHasErrors('confirm');
        $this->post($this->base."/amministratori/{$id}/disattiva", ['confirm' => '1'])->assertRedirect();
        $this->logout();

        // La sessione di Collega non vale più e non può rientrare.
        $this->withSession($session)->get($this->base)->assertRedirect($this->base.'/login');
        $this->flushSession();
        $this->loginCollega($secret)->assertSessionHasErrors('username');
        $this->assertSame('titolare', DB::table('admin_audit_log')->where('action', 'admin_disable')->value('actor'));

        // Eliminato: l'account sparisce, le sue azioni restano nel registro.
        $this->flushSession();
        $this->loginOwner();
        $this->post($this->base."/amministratori/{$id}/elimina", ['confirm' => '1'])->assertRedirect();
        $this->assertSame(0, DB::table('admin_users')->count());
        $this->assertGreaterThan(0, DB::table('admin_audit_log')->where('actor', 'collega')->count());
    }

    public function test_new_link_replaces_old_password_and_link_expires(): void
    {
        $secret = $this->activate($this->invite());
        $id = DB::table('admin_users')->value('id');

        $this->loginOwner();
        $this->post($this->base."/amministratori/{$id}/nuovo-link", ['confirm' => '1'])->assertRedirect();
        $page = $this->get($this->base.'/amministratori')->assertSee('Link di accesso per collega')->getContent();
        preg_match('#/attiva/([A-Za-z0-9]{48})#', $page, $m);
        $this->logout();

        $this->loginCollega($secret)->assertSessionHasErrors('username');
        $this->flushSession();

        $this->travel(49)->hours();
        $this->get($this->base.'/attiva/'.$m[1])->assertStatus(410);
        $this->get($this->base.'/attiva/'.str_repeat('a', 48))->assertStatus(410);
    }

    public function test_readonly_role_can_only_look(): void
    {
        $secret = $this->activate($this->invite('readonly'));
        $this->loginCollega($secret)->assertRedirect($this->base);
        $this->get($this->base.'/ip-bloccati')->assertOk()->assertSee('sola consultazione');
        $this->post($this->base.'/ip-bloccati', ['network' => '203.0.113.9', 'days' => 1])->assertForbidden();
        $this->assertSame(0, DB::table('blocked_uploaders')->count());
        $this->post($this->base.'/logout')->assertRedirect();
    }

    public function test_recovery_code_works_once_for_second_admin(): void
    {
        $link = $this->invite();
        $this->get($link);
        $key = collect(\Illuminate\Support\Arr::dot(session()->all()))->keys()->first(fn ($k) => str_starts_with($k, 'admin.setup_secret'));
        $secret = \Illuminate\Support\Facades\Crypt::decryptString(session($key));
        $page = $this->post($link, ['password' => 'Password-Collega-77', 'password_confirmation' => 'Password-Collega-77', 'code' => Totp::code($secret, intdiv(time(), 30))])->getContent();
        preg_match('#<li>([a-z0-9]{5}-[a-z0-9]{5})</li>#', $page, $m);
        $this->assertNotEmpty($m);

        $this->loginCollega($secret, $m[1])->assertRedirect($this->base);
        $this->post($this->base.'/logout');
        $this->flushSession();
        $this->loginCollega($secret, $m[1])->assertSessionHasErrors('username');
    }

    public function test_invite_validation(): void
    {
        $this->loginOwner();
        $this->post($this->base.'/amministratori', ['username' => 'titolare', 'role' => 'full'])->assertSessionHasErrors('username');
        $this->post($this->base.'/amministratori', ['username' => 'a b', 'role' => 'full'])->assertSessionHasErrors('username');
        $this->post($this->base.'/amministratori', ['username' => 'collega', 'role' => 'superuser'])->assertSessionHasErrors('role');

        // Maiuscole e spazi non bastano per avere un doppione o il nome del titolare.
        $this->post($this->base.'/amministratori', ['username' => ' Collega ', 'role' => 'full'])->assertSessionHasNoErrors();
        foreach (['Titolare', ' TITOLARE ', 'Collega', 'COLLEGA', ['collega']] as $name) {
            $this->post($this->base.'/amministratori', ['username' => $name, 'role' => 'full'])->assertRedirect()->assertSessionHasErrors('username');
        }
        $this->assertSame(['collega'], DB::table('admin_users')->pluck('username')->all());
    }

    /** Un link di ogni tipo, un blocco, un feedback e un lavoro fallito: ogni pagina ha qualcosa su cui agire. */
    private function seedEverything(): array
    {
        $make = function (array $data) {
            $t = new Transfer;
            $t->forceFill($data + ['object_key' => 'transfers/7d/'.uniqid(), 'size_bytes' => 1000, 'is_encrypted' => true, 'chunk_size_bytes' => 1000,
                'parts_count' => 1, 'encrypted_meta' => 'AbC', 'upload_token_hash' => str_repeat('a', 64), 'expires_at' => now()->addDays(7)])->save();

            return $t->uuid;
        };
        $links = [
            'reported' => $make(['status' => 'ready', 'completed_at' => now()]),
            'held' => $make(['status' => 'ready', 'completed_at' => now(), 'disabled_at' => now(), 'disabled_reason' => 'x', 'held_at' => now(), 'held_object_key' => 'quarantine/x/payload.enc']),
            'disabled' => $make(['status' => 'ready', 'completed_at' => now(), 'disabled_at' => now(), 'disabled_reason' => 'x']),
            'uploading' => $make(['status' => 'uploading', 'r2_upload_id' => 'up-1']),
        ];
        foreach (['reported', 'held'] as $k) {
            AbuseReport::query()->forceCreate(['transfer_uuid' => $links[$k], 'reason' => 'malware', 'status' => 'open', 'reporter_ip_hash' => str_repeat('b', 64)]);
        }
        app(SecurityLog::class)->record('download', '203.0.113.50', $links['reported']);
        app(BanList::class)->add('198.51.100.0/24', 'prova', 30);
        Feedback::query()->forceCreate(['positive' => true, 'context' => 'send']);
        DB::table('failed_jobs')->insert(['uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x', 'failed_at' => now()]);
        config(['admin.funnel' => true]);

        return $links;
    }

    /** @return array<string, string> percorso => HTML di tutte le pagine admin */
    private function adminPages(array $links): array
    {
        $paths = ['', '/live', '/statistiche', '/costi', '/log', '/link', '/segnalazioni', '/ip-bloccati', '/feedback?vista=tutti', '/registro',
            ...array_map(fn ($uuid) => '/link/'.$uuid, array_values($links))];

        return array_combine($paths, array_map(fn ($p) => $this->get($this->base.$p)->assertOk()->getContent(), $paths));
    }

    /** Indirizzi a cui la pagina può mandare una POST, più i download delle prove. */
    private function actionsIn(string $html): array
    {
        preg_match_all('#<form[^>]*method="POST"[^>]*action="([^"]+)"|formaction="([^"]+)"|href="([^"]+/(?:pacchetto|copia-cifrata))"#', $html, $m, PREG_SET_ORDER);

        return array_values(array_unique(array_map(fn ($x) => parse_url(end($x), PHP_URL_PATH), $m)));
    }

    public function test_readonly_sees_no_action_it_cannot_do(): void
    {
        $secret = $this->activate($this->invite('readonly'));
        $links = $this->seedEverything();
        $allowed = '#/(logout|avanzamento)$#';

        // Il titolare le vede: serve a sapere che la ricerca le trova davvero.
        $this->loginOwner();
        $owner = array_unique(array_merge(...array_values(array_map($this->actionsIn(...), $this->adminPages($links)))));
        foreach (['traffico/tetto', 'traffico/azzera', 'r2/orfani', 'code/riprova', 'passi/cancella', 'ip-bloccati', 'sblocca', 'feedback/gestiti', '/link', 'quarantena', 'disattiva',
            'riattiva', 'falso-positivo', 'chiudi', 'banna', 'elimina', 'pacchetto', 'copia-cifrata', 'avanzamento'] as $action) {
            $this->assertNotEmpty(array_filter($owner, fn ($a) => str_ends_with($a, $action)), $action);
        }
        $this->logout();

        $this->loginCollega($secret)->assertRedirect($this->base);
        $pages = $this->adminPages($links);
        foreach ($pages as $path => $html) {
            $this->assertSame([], array_values(preg_grep($allowed, $this->actionsIn($html), PREG_GREP_INVERT)), $path);
            $this->assertStringNotContainsString('data-select', $html, $path);
        }
        $this->assertStringContainsString("/link/{$links['uploading']}/avanzamento", $pages['/link']);
        $this->assertStringContainsString("/link/{$links['uploading']}/avanzamento", $pages['/link/'.$links['uploading']]);
        $this->assertStringContainsString('/logout', $pages['']);

        // Nascondere non basta: il server continua a rifiutare tutto.
        foreach ($owner as $path) {
            if (preg_match($allowed, $path)) {
                continue;
            }
            $response = preg_match('#/(pacchetto|copia-cifrata)$#', $path) ? $this->get($path) : $this->post($path, ['confirm' => '1']);
            $this->assertSame(403, $response->getStatusCode(), $path);
        }
    }

    public function test_colleague_can_log_in_while_the_owner_has_no_second_factor(): void
    {
        $login = $this->base.'/login';
        $this->get($login)->assertOk()->assertDontSee('name="code"', false);
        $secret = $this->activate($this->invite());

        preg_match('/<input name="code"[^>]*>/', $this->get($login)->assertOk()->getContent(), $m);
        $this->assertNotEmpty($m);
        $this->assertStringNotContainsString('required', $m[0]);

        // Il titolare lascia il campo vuoto, il collega no.
        $this->post($login, ['username' => 'titolare', 'password' => 'Segreta-Lunga-123', 'code' => ''])->assertRedirect($this->base);
        $this->logout();
        $this->post($login, ['username' => 'collega', 'password' => 'Password-Collega-77', 'code' => ''])->assertSessionHasErrors('username');
        $this->flushSession();
        $this->loginCollega($secret)->assertRedirect($this->base);
        $this->get($this->base)->assertOk();
        $this->logout();

        // Con il 2FA del titolare il codice torna obbligatorio per tutti.
        config(['admin.totp_secret' => $secret]);
        $this->assertMatchesRegularExpression('/<input name="code"[^>]*\srequired/', $this->get($login)->getContent());
        config(['admin.totp_secret' => '']);

        // Nessun altro può accedere: il campo non serve.
        DB::table('admin_users')->update(['disabled_at' => now()]);
        $this->get($login)->assertDontSee('name="code"', false);
    }
}

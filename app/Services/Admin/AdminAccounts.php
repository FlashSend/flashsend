<?php

namespace App\Services\Admin;

use App\Services\Totp;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Account dell'area admin.
 *
 * - Il titolare ("owner") è quello del .env: ADMIN_USERNAME, ADMIN_PASSWORD_HASH, 2FA in admin_two_factor.
 *   Solo lui gestisce gli altri account.
 * - Gli altri stanno in admin_users. Ognuno sceglie password e secondo fattore da un link monouso
 *   (nessuno, nemmeno il titolare, conosce la sua password). Togliere l'accesso chiude subito le sue sessioni.
 *
 * In sessione: admin.user = "owner" oppure l'id in admin_users.
 */
class AdminAccounts
{
    public const OWNER = 'owner';

    /** Chi è connesso in questa richiesta: ['id' => 'owner'|int, 'name' => string, 'role' => string]. */
    public static function current(?Request $request = null): ?array
    {
        $request ??= request();
        if (! $request->hasSession()) {
            return null;
        }

        $id = $request->session()->get('admin.user', self::OWNER);
        if ($id === self::OWNER) {
            return ['id' => self::OWNER, 'name' => (string) config('admin.username'), 'role' => 'full'];
        }

        $user = self::find((int) $id);

        return $user ? ['id' => (int) $user->id, 'name' => $user->username, 'role' => $user->role] : null;
    }

    public static function currentName(): string
    {
        try {
            return self::current()['name'] ?? (string) config('admin.username');
        } catch (\Throwable) {
            return (string) config('admin.username');
        }
    }

    public static function isOwner(?Request $request = null): bool
    {
        return (self::current($request)['id'] ?? null) === self::OWNER;
    }

    /** Può modificare qualcosa? Nelle viste nasconde ciò che il middleware AdminAuth rifiuta agli account "readonly". */
    public static function canWrite(?Request $request = null): bool
    {
        return (self::current($request)['role'] ?? 'readonly') !== 'readonly';
    }

    public static function find(int $id): ?object
    {
        return DB::table('admin_users')->where('id', $id)->first();
    }

    /** Account attivo e già configurato, per il login. */
    public static function findActive(string $username): ?object
    {
        return self::active()->where('username', Str::lower($username))->first();
    }

    /** C'è almeno un altro amministratore che può accedere (e quindi ha un secondo fattore)? */
    public static function anyActive(): bool
    {
        return self::active()->exists();
    }

    private static function active(): Builder
    {
        return DB::table('admin_users')->whereNull('disabled_at')->whereNotNull('password_hash')->whereNotNull('totp_secret');
    }

    public static function all()
    {
        return DB::table('admin_users')->orderBy('username')->get();
    }

    /**
     * Cambia quando cambiano password, secondo fattore, ruolo, stato o APP_KEY:
     * le sessioni vecchie di quell'account decadono subito.
     */
    public static function fingerprint(object $user): string
    {
        return hash_hmac('sha256', implode('|', [
            'user', $user->id, $user->username, $user->role, $user->password_hash, $user->totp_secret, $user->disabled_at,
        ]), (string) config('app.key'));
    }

    /** Crea l'account e restituisce il token del link monouso (in chiaro, da mostrare una volta). */
    public function invite(string $username, string $role, string $createdBy): string
    {
        $token = Str::random(48);
        DB::table('admin_users')->insert([
            'username' => Str::lower($username),
            'role' => $role,
            'setup_token_hash' => hash('sha256', $token),
            'setup_expires_at' => now()->addHours((int) config('admin.invite_hours', 48)),
            'created_by' => $createdBy,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $token;
    }

    /** Nuovo link: password e 2FA vecchi non valgono più (es. telefono perso). */
    public function resetLink(int $id): string
    {
        $token = Str::random(48);
        DB::table('admin_users')->where('id', $id)->update([
            'password_hash' => null, 'totp_secret' => null, 'recovery_codes' => null,
            'setup_token_hash' => hash('sha256', $token),
            'setup_expires_at' => now()->addHours((int) config('admin.invite_hours', 48)),
            'updated_at' => now(),
        ]);

        return $token;
    }

    public function setDisabled(int $id, bool $disabled): void
    {
        DB::table('admin_users')->where('id', $id)->update([
            'disabled_at' => $disabled ? now() : null,
            // Un account bloccato non deve poter usare un link ancora valido.
            ...($disabled ? ['setup_token_hash' => null, 'setup_expires_at' => null] : []),
            'updated_at' => now(),
        ]);
    }

    public function setRole(int $id, string $role): void
    {
        DB::table('admin_users')->where('id', $id)->update(['role' => $role, 'updated_at' => now()]);
    }

    public function delete(int $id): void
    {
        DB::table('admin_users')->where('id', $id)->delete();
    }

    /** Account che corrisponde a un link valido e non scaduto. */
    public static function byToken(string $token): ?object
    {
        if (! preg_match('/^[A-Za-z0-9]{48}$/', $token)) {
            return null;
        }

        return DB::table('admin_users')
            ->where('setup_token_hash', hash('sha256', $token))
            ->where('setup_expires_at', '>', now())
            ->whereNull('disabled_at')
            ->first();
    }

    /**
     * Chiude la configurazione: salva password e 2FA, consuma il link.
     *
     * @return array<int, string>|null codici di recupero in chiaro, null se il link non vale più
     */
    public function completeSetup(string $token, string $password, string $secret): ?array
    {
        $codes = array_map(fn () => Str::lower(Str::random(5).'-'.Str::random(5)), range(1, TwoFactor::RECOVERY_CODES));

        // Il confronto sul token rende il link valido una volta sola, anche con due invii simultanei.
        $updated = DB::table('admin_users')
            ->where('setup_token_hash', hash('sha256', $token))
            ->where('setup_expires_at', '>', now())
            ->whereNull('disabled_at')
            ->update([
                'password_hash' => Hash::make($password),
                'totp_secret' => Crypt::encryptString($secret),
                'recovery_codes' => json_encode(array_map(self::codeHash(...), $codes)),
                'setup_token_hash' => null,
                'setup_expires_at' => null,
                'updated_at' => now(),
            ]);

        return $updated === 1 ? $codes : null;
    }

    /** @return string|null "totp", "recovery" oppure null */
    public function verifyFactor(object $user, mixed $code): ?string
    {
        if (! is_string($code) || trim($code) === '' || ! $user->totp_secret) {
            return null;
        }

        if (Totp::verify(Crypt::decryptString($user->totp_secret), $code)) {
            return 'totp';
        }

        $codes = json_decode((string) $user->recovery_codes, true) ?: [];
        $hash = self::codeHash(Str::lower(trim($code)));
        if (! in_array($hash, $codes, true)) {
            return null;
        }

        return DB::table('admin_users')->where('id', $user->id)->where('recovery_codes', $user->recovery_codes)
            ->update(['recovery_codes' => json_encode(array_values(array_diff($codes, [$hash]))), 'updated_at' => now()]) === 1
            ? 'recovery' : null;
    }

    public function touchLogin(int $id): void
    {
        DB::table('admin_users')->where('id', $id)->update(['last_login_at' => now()]);
    }

    private static function codeHash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}

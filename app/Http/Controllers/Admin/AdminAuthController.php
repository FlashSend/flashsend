<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\AdminAccounts;
use App\Services\Admin\AuditLog;
use App\Services\Admin\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Login dell'area admin: il titolare (credenziali nel .env) e gli altri amministratori (admin_users).
 *
 * Contro il brute force: 5 tentativi sbagliati al minuto e 20 all'ora per IP,
 * più un tetto globale di 50 all'ora (ferma chi prova da tanti IP diversi).
 */
class AdminAuthController extends Controller
{
    /** Hash bcrypt di una stringa casuale: per controllare una password anche quando l'utente non esiste. */
    private const DUMMY_HASH = '$2y$12$9qmVYFT6HG/a9POuwowG9OVo6LLJYCiNVcut.m4VkdOUGSG1vfcke';

    private const LIMITS = [
        // chiave => [tentativi, secondi, per IP?]  (IP = App\Support\ClientIp::bucket, IPv6 per /64)
        'min' => [5, 60, true],
        'hour' => [20, 3600, true],
        // Tetto globale: solo senza secondo fattore. Con il TOTP indovinare è impossibile, e il
        // tetto servirebbe solo a chi vuole chiuderti fuori dall'admin.
        'global' => [50, 3600, false],
    ];

    /** Limiti attivi: senza TOTP anche quello globale. */
    private static function limits(): array
    {
        return self::totpEnabled() ? array_diff_key(self::LIMITS, ['global' => true]) : self::LIMITS;
    }

    public static function totpEnabled(): bool
    {
        return TwoFactor::enabled();
    }

    /** Il login chiede il codice? Anche senza il 2FA del titolare serve agli altri amministratori, che ne hanno sempre uno. */
    public static function showCodeField(): bool
    {
        return self::totpEnabled() || AdminAccounts::anyActive();
    }

    public function show(): View
    {
        return view('admin.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string', 'max:200'],
            'code' => ['nullable', 'string', 'max:20'],
        ]);

        foreach (self::limits() as $name => [$max]) {
            $key = $this->limiterKey($request, $name);
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);
                throw ValidationException::withMessages([
                    'username' => "Troppi tentativi. Riprova tra {$minutes} minut".($minutes === 1 ? 'o' : 'i').'.',
                ]);
            }
        }

        // Prima il titolare (.env), poi gli altri amministratori. Hash::check si fa sempre una volta,
        // anche con un utente che non esiste: stessi tempi di risposta.
        $accounts = app(AdminAccounts::class);
        $user = null;
        $factor = null;

        if (hash_equals((string) config('admin.username'), $data['username'])) {
            $hash = (string) config('admin.password_hash');
            $passwordOk = $hash !== '' && Hash::check($data['password'], $hash);
            // Il codice si verifica solo con utente e password giusti (così non si "consuma" a vuoto).
            $factor = ! $passwordOk ? null : (self::totpEnabled() ? app(TwoFactor::class)->verify($data['code'] ?? null) : 'none');
        } else {
            $user = AdminAccounts::findActive($data['username']);
            $passwordOk = Hash::check($data['password'], $user->password_hash ?? self::DUMMY_HASH) && $user !== null;
            $factor = $passwordOk ? $accounts->verifyFactor($user, $data['code'] ?? null) : null;
        }

        if ($factor === null) {
            foreach (self::limits() as $name => [, $decay]) {
                RateLimiter::hit($this->limiterKey($request, $name), $decay);
            }
            Log::warning('Admin: login fallito');
            app(\App\Services\SecurityLog::class)->record('admin_login_failed', $request->ip());

            throw ValidationException::withMessages(['username' => 'Credenziali non valide.']);
        }

        RateLimiter::clear($this->limiterKey($request, 'min'));
        app(\App\Services\SecurityLog::class)->record('admin_login', $request->ip());
        $request->session()->regenerate();
        $request->session()->put([
            'admin.user' => $user ? (int) $user->id : AdminAccounts::OWNER,
            'admin.login_at' => time(),
            'admin.last_seen' => time(),
        ]);
        self::refreshFingerprint($request);
        if ($user) {
            $accounts->touchLogin((int) $user->id);
        }
        app(AuditLog::class)->record($factor === 'recovery' ? 'login_recovery' : 'login');

        return redirect()->route('admin.dashboard');
    }

    public function logout(Request $request): RedirectResponse
    {
        app(AuditLog::class)->record('logout');
        self::forget($request);
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login')->with('status', 'Sei uscito.');
    }

    public static function isLoggedIn(Request $request): bool
    {
        if (! $request->hasSession()) {
            return false;
        }

        $s = $request->session();
        $fingerprint = (string) $s->get('admin.fingerprint', '');
        $expected = self::fingerprint($request);

        return $fingerprint !== '' && $expected !== null
            && hash_equals($expected, $fingerprint)
            && time() - (int) $s->get('admin.last_seen', 0) < config('admin.idle_minutes') * 60
            && time() - (int) $s->get('admin.login_at', 0) < config('admin.max_session_hours') * 3600;
    }

    public static function forget(Request $request): void
    {
        if ($request->hasSession()) {
            $request->session()->forget(['admin.fingerprint', 'admin.login_at', 'admin.last_seen', 'admin.user']);
        }
    }

    /** Dopo un cambio del secondo fattore: questa sessione resta valida, le altre decadono. */
    public static function refreshFingerprint(Request $request): void
    {
        $request->session()->put('admin.fingerprint', self::fingerprint($request));
    }

    /**
     * Cambia se cambiano utente, password, secondo fattore o APP_KEY: le sessioni vecchie decadono.
     * Per gli altri amministratori anche se l'account viene bloccato o eliminato (null = non vale).
     */
    private static function fingerprint(Request $request): ?string
    {
        $id = $request->session()->get('admin.user', AdminAccounts::OWNER);
        if ($id !== AdminAccounts::OWNER) {
            $user = AdminAccounts::find((int) $id);

            return $user && $user->disabled_at === null && $user->password_hash !== null ? AdminAccounts::fingerprint($user) : null;
        }

        return hash_hmac('sha256', config('admin.username').'|'.config('admin.password_hash').'|'.TwoFactor::secret(), (string) config('app.key'));
    }

    private function limiterKey(Request $request, string $name): string
    {
        return 'admin-login:'.$name.(self::LIMITS[$name][2] ? ':'.\App\Support\ClientIp::bucket($request->ip()) : '');
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\AdminAccounts;
use App\Services\Admin\AuditLog;
use App\Services\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Link monouso di un nuovo amministratore: sceglie la sua password e attiva il secondo fattore.
 * Il titolare non vede mai la password. Il link scade (admin.invite_hours) e vale una volta sola.
 */
class AdminSetupController extends Controller
{
    public function show(Request $request, string $token): Response
    {
        abort_if(blank(config('admin.password_hash')), 404);
        $user = AdminAccounts::byToken($token);
        if (! $user) {
            return $this->headers(response()->view('admin.setup-invalid', [], 410));
        }

        // Stesso segreto finché il link non è usato: ricaricare la pagina non invalida il QR già letto.
        $key = 'admin.setup_secret.'.hash('sha256', $token);
        $secret = $request->session()->has($key) ? Crypt::decryptString($request->session()->get($key)) : Totp::generateSecret();
        $request->session()->put($key, Crypt::encryptString($secret));

        return $this->headers(response()->view('admin.setup', [
            'token' => $token,
            'username' => $user->username,
            'secret' => trim(chunk_split($secret, 4, ' ')),
            'uri' => Totp::uri($secret, $user->username, config('filedrop.brand').' Admin'),
            'expires' => $user->setup_expires_at,
        ]));
    }

    public function store(Request $request, string $token): Response
    {
        abort_if(blank(config('admin.password_hash')), 404);
        $user = AdminAccounts::byToken($token);
        if (! $user) {
            return $this->headers(response()->view('admin.setup-invalid', [], 410));
        }

        $limiter = 'admin-setup:'.hash('sha256', $token);
        if (RateLimiter::tooManyAttempts($limiter, 10)) {
            throw ValidationException::withMessages(['code' => 'Troppi tentativi. Riprova tra qualche minuto.']);
        }
        RateLimiter::hit($limiter, 600);

        $request->validate([
            'password' => ['required', 'string', 'max:200', 'confirmed', 'not_in:'.$user->username, Password::min(12)->letters()->numbers()],
            'code' => ['required', 'string', 'max:10'],
        ], [
            'password.confirmed' => 'Le due password non coincidono.',
            'password.min' => 'La password deve avere almeno 12 caratteri.',
            'password.letters' => 'La password deve contenere almeno una lettera.',
            'password.numbers' => 'La password deve contenere almeno un numero.',
            'password.not_in' => 'La password non può essere uguale al nome utente.',
        ]);

        $key = 'admin.setup_secret.'.hash('sha256', $token);
        $secret = $request->session()->has($key) ? Crypt::decryptString($request->session()->get($key)) : null;
        if (! $secret || ! Totp::verify($secret, $request->input('code'))) {
            throw ValidationException::withMessages(['code' => 'Codice non valido. Controlla che l\'ora del telefono sia automatica e usa il codice più recente.']);
        }

        $codes = app(AdminAccounts::class)->completeSetup($token, (string) $request->input('password'), $secret);
        if ($codes === null) {
            return $this->headers(response()->view('admin.setup-invalid', [], 410));
        }

        $request->session()->forget($key);
        RateLimiter::clear($limiter);
        app(AuditLog::class)->record('admin_setup', $user->username, [], 'ok', $user->username);

        return $this->headers(response()->view('admin.recovery-codes', ['codes' => $codes, 'next' => route('admin.login')]));
    }

    private function headers(Response $response): Response
    {
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}

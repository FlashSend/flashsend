<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\AuditLog;
use App\Services\Admin\TwoFactor;
use App\Services\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Attivazione del secondo fattore al primo accesso e rigenerazione dei codici di recupero. */
class TwoFactorController extends Controller
{
    public function __construct(private readonly TwoFactor $twoFactor, private readonly AuditLog $audit) {}

    public function setup(Request $request): View|RedirectResponse
    {
        if (TwoFactor::enabled()) {
            return redirect()->route('admin.dashboard');
        }

        // Lo stesso segreto finché non è confermato: ricaricare la pagina non invalida il QR già letto.
        $pending = $request->session()->get('admin.totp_pending');
        $secret = $pending ? Crypt::decryptString($pending) : Totp::generateSecret();
        $request->session()->put('admin.totp_pending', Crypt::encryptString($secret));

        return view('admin.two-factor', [
            'secret' => trim(chunk_split($secret, 4, ' ')),
            'uri' => Totp::uri($secret, (string) config('admin.username'), config('filedrop.brand').' Admin'),
        ]);
    }

    public function confirm(Request $request): RedirectResponse|View
    {
        abort_if(TwoFactor::enabled(), 404);
        $request->validate(['code' => ['required', 'string', 'max:10']]);
        $this->throttle($request);

        $pending = $request->session()->get('admin.totp_pending');
        if (! $pending) {
            return redirect()->route('admin.two-factor.setup');
        }

        $secret = Crypt::decryptString($pending);
        if (! Totp::verify($secret, $request->input('code'))) {
            throw ValidationException::withMessages(['code' => 'Codice non valido. Controlla che l\'ora del telefono sia automatica e usa il codice più recente.']);
        }

        $codes = $this->twoFactor->enable($secret);
        $request->session()->forget('admin.totp_pending');
        AdminAuthController::refreshFingerprint($request);
        $this->audit->record('two_factor_enabled');

        return view('admin.recovery-codes', ['codes' => $codes]);
    }

    public function newCodes(Request $request): View
    {
        $request->validate(['code' => ['required', 'string', 'max:20']]);
        abort_if(trim((string) config('admin.totp_secret')) !== '' || ! TwoFactor::enabled(), 404);
        $this->throttle($request);

        // Solo il codice dell'app: con uno di recupero, chi ne trova uno potrebbe farsene otto nuovi.
        if (! Totp::verify(TwoFactor::secret(), $request->input('code'))) {
            throw ValidationException::withMessages(['code' => 'Codice non valido o già usato: aspetta il prossimo.']);
        }

        $codes = $this->twoFactor->enable(TwoFactor::secret());
        $this->audit->record('recovery_codes');

        return view('admin.recovery-codes', ['codes' => $codes]);
    }

    private function throttle(Request $request): void
    {
        $key = 'admin-2fa:'.$request->session()->getId();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['code' => 'Troppi tentativi. Riprova tra un minuto.']);
        }
        RateLimiter::hit($key, 60);
    }
}

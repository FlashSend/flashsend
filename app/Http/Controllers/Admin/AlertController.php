<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\TelegramException;
use App\Services\Admin\AuditLog;
use App\Services\Admin\TelegramAlerts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Pagina "Avvisi" (solo il titolare): collega il bot Telegram che avvisa quando arriva una segnalazione. */
class AlertController extends AdminController
{
    public function __construct(private readonly TelegramAlerts $telegram, private readonly AuditLog $audit) {}

    public function index(): View
    {
        return $this->page('alerts', ['alerts' => $this->telegram->status()]);
    }

    public function __invoke(Request $request, string $action): RedirectResponse
    {
        return match ($action) {
            'token' => $this->connect($request),
            'collega' => $this->pair(),
            'prova' => $this->test(),
            'scollega' => $this->disconnect($request),
        };
    }

    private function connect(Request $request): RedirectResponse
    {
        // Senza validate(): in caso di errore rimetterebbe il token nella sessione.
        $token = trim((string) $request->string('token'));
        if (preg_match(TelegramAlerts::TOKEN_PATTERN, $token) !== 1) {
            return $this->error('Il token non sembra giusto: copialo per intero dal messaggio di BotFather.');
        }

        return $this->try(function () use ($token) {
            $this->telegram->connect($token);
            $this->audit->record('alerts_token');

            return 'Bot riconosciuto. Ora apri la chat e premi "Avvia".';
        });
    }

    private function pair(): RedirectResponse
    {
        return $this->try(function () {
            if (! $this->telegram->pair()) {
                return null;
            }
            $this->audit->record('alerts_on');
            $this->telegram->send('✅ '.config('filedrop.brand').': avvisi collegati. Ti scrivo qui quando arriva una segnalazione.');

            return 'Avvisi attivi: ti è arrivato un messaggio di conferma su Telegram.';
        }) ?? $this->error('Non vedo ancora il tuo messaggio: apri la chat dal pulsante, premi "Avvia" e riprova.');
    }

    private function test(): RedirectResponse
    {
        return $this->try(function () {
            $this->telegram->send('✅ '.config('filedrop.brand').': messaggio di prova.');

            return 'Messaggio di prova inviato.';
        });
    }

    private function disconnect(Request $request): RedirectResponse
    {
        $request->validate(['confirm' => ['required', Rule::in(['1'])]], ['confirm.required' => 'Conferma l\'azione.']);
        $this->telegram->disconnect();
        $this->audit->record('alerts_off');

        return redirect()->route('admin.alerts')->with('status', 'Avvisi spenti: token e chat cancellati da questo server.');
    }

    /** @param  callable(): ?string  $action  messaggio di riuscita, null se non c'è nulla da dire */
    private function try(callable $action): ?RedirectResponse
    {
        try {
            $message = $action();
        } catch (TelegramException $e) {
            return $this->error($e->getMessage());
        }

        return $message === null ? null : redirect()->route('admin.alerts')->with('status', $message);
    }

    private function error(string $message): RedirectResponse
    {
        return redirect()->route('admin.alerts')->withErrors(['telegram' => $message]);
    }
}

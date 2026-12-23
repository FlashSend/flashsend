<?php

namespace App\Providers;

use App\Support\ClientIp;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // In produzione tutti i link generati sono https (es. https://flashsend.it), anche se il
        // tunnel parla in http con il server locale. Eccezione: prove dirette su localhost.
        $host = strtolower((string) request()->getHost());
        $local = in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]'], true);
        if (! $local && ($this->app->isProduction() || str_starts_with((string) config('app.url'), 'https://'))) {
            URL::forceScheme('https');
        }

        $this->configureRateLimiting();

        // Dati del gestore per footer, pagine legali e pagina di download.
        // I campi vuoti non compaiono: senza nome si usa il nome del sito, senza indirizzo o P.IVA la riga si omette.
        View::composer(['components.layout', 'components.legal-page', 'legal.*', '*.legal.*', 'download'], function ($view) {
            $legal = collect(config('filedrop.legal'))
                ->map(fn ($v) => filled($v) ? $v : null)
                ->all();
            $legal['operator_name'] ??= config('filedrop.brand');
            $legal['contact_email'] ??= $legal['abuse_email'];
            $legal['abuse_email'] ??= $legal['contact_email'];
            $view->with('legal', $legal);
        });
    }

    /**
     * Rate limiting per IP. Lo store è quello della cache (CACHE_STORE):
     * in produzione con più istanze usa Redis o database, non "file".
     */
    private function configureRateLimiting(): void
    {
        // Creazione transfer: limita lo spam di upload anonimi.
        RateLimiter::for('multipart-init', fn (Request $request) => [
            Limit::perMinute(10)->by('init:min:'.ClientIp::bucket($request->ip())),
            Limit::perDay(50)->by('init:day:'.ClientIp::bucket($request->ip())),
        ]);

        // presign-part / resume / complete / abort: 30 GB a chunk da 50 MB sono ~615 parti.
        RateLimiter::for('multipart', function (Request $request) {
            $transfer = $request->route('transfer');
            $key = is_object($transfer) ? $transfer->getKey() : (string) $transfer;

            return [
                Limit::perMinute(600)->by('mp:'.ClientIp::bucket($request->ip()).':'.$key),
                Limit::perMinute(1200)->by('mp:'.ClientIp::bucket($request->ip())),
            ];
        });

        // Segnalazioni di abuso: poche per IP, per evitare che qualcuno faccia
        // disattivare i link altrui inviando segnalazioni a raffica.
        RateLimiter::for('abuse-report', fn (Request $request) => [
            Limit::perMinute(3)->by('report:min:'.ClientIp::bucket($request->ip())),
            Limit::perDay(20)->by('report:day:'.ClientIp::bucket($request->ip())),
        ]);

        // Ricevute di download, eliminazione, casella delle richieste (con token).
        RateLimiter::for('owner', fn (Request $request) => Limit::perMinute(60)->by('owner:'.ClientIp::bucket($request->ip())));

        // Creazione di richieste di file.
        RateLimiter::for('request-create', fn (Request $request) => [
            Limit::perMinute(5)->by('req:min:'.ClientIp::bucket($request->ip())),
            Limit::perDay(30)->by('req:day:'.ClientIp::bucket($request->ip())),
        ]);

        // Feedback dopo l'upload.
        RateLimiter::for('feedback', fn (Request $request) => [
            Limit::perMinute(5)->by('fb:min:'.ClientIp::bucket($request->ip())),
            Limit::perDay(30)->by('fb:day:'.ClientIp::bucket($request->ip())),
        ]);

        // Visualizzazione pagina di download.
        RateLimiter::for('transfer-view', fn (Request $request) => Limit::perMinute(60)->by(ClientIp::bucket($request->ip())));

        // Ripresa di un download già contato: il biglietto non si indovina, il limite frena solo i cicli.
        RateLimiter::for('download-resume', function (Request $request) {
            $transfer = $request->route('transfer');
            $key = is_object($transfer) ? $transfer->getKey() : (string) $transfer;

            return Limit::perMinute(30)->by('dlr:'.ClientIp::bucket($request->ip()).':'.$key);
        });

        // Tentativi di download/password: per IP e per singolo transfer,
        // così un attaccante non può provare password a raffica.
        RateLimiter::for('transfer-download', function (Request $request) {
            $transfer = $request->route('transfer');
            $key = is_object($transfer) ? $transfer->getKey() : (string) $transfer;

            // Messaggio in italiano, nello stesso formato degli altri errori di download.
            $tooMany = fn (Request $request, array $headers) => response()->json([
                'message' => __('Troppi tentativi. Aspetta qualche minuto e riprova.'),
                'errors' => ['password' => [__('Troppi tentativi. Aspetta qualche minuto e riprova.')]],
            ], 429, $headers);

            return [
                Limit::perMinute(10)->by('dl:'.ClientIp::bucket($request->ip()).':'.$key)->response($tooMany),
                Limit::perMinute(30)->by('dl:'.ClientIp::bucket($request->ip()))->response($tooMany),
                // Niente tetto per transfer valido per tutti: permetteva a chiunque di bloccare
                // il download al destinatario. Chi prova password da tanti IP è fermato da
                // App\Services\PasswordGuard, che conta solo le password sbagliate.
            ];
        });
    }
}

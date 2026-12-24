<?php

namespace App\Providers;

use App\Http\Controllers\Admin\AbuseController;
use App\Http\Controllers\Admin\AdminAuthController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\BanController;
use App\Http\Controllers\Admin\FeedbackAdminController;
use App\Http\Controllers\Admin\SystemController;
use App\Http\Controllers\Admin\TransferAdminController;
use App\Http\Controllers\Admin\TwoFactorController;
use App\Http\Middleware\AdminAuth;
use App\Http\Middleware\AdminNetwork;
use App\Models\FileRequest;
use App\Models\Transfer;
use App\Services\AbuseGuard;
use App\Services\SecurityLog;
use App\Services\SiteStats;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Area admin + contatori delle statistiche.
 *
 * Tutto vive qui per non toccare controller e rotte pubbliche:
 * - rotte admin sotto /{ADMIN_PATH} (rispondono 404 se ADMIN_PASSWORD_HASH è vuoto);
 * - contatori giornalieri alimentati dagli eventi del model Transfer e dalle
 *   risposte di POST /t/{uuid}/download andate a buon fine.
 */
class AdminServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SiteStats::class);
        $this->app->singleton(SecurityLog::class);
    }

    public function boot(): void
    {
        $this->registerCounters();
        $this->registerSecurityLog();

        // Al massimo 30 passaggi al minuto per IP: una pagina ne manda 9 al massimo.
        \Illuminate\Support\Facades\RateLimiter::for('funnel', fn (\Illuminate\Http\Request $r) => \Illuminate\Cache\RateLimiting\Limit::perMinute(30)->by('funnel|'.$r->ip())->response(fn () => response()->noContent()));
        $this->registerRoutes();
    }

    private function registerCounters(): void
    {
        Transfer::created(function (Transfer $t) {
            $stats = app(SiteStats::class);
            $stats->record('transfers_created');
            $stats->record('bytes_created', (int) $t->size_bytes);
            $stats->record('parts_created', (int) ($t->parts_count ?? 1));
            if ($t->request_uuid) {
                $stats->record('request_uploads');
            }
        });

        // Eliminato dal mittente prima della scadenza (la pulizia automatica tocca solo scaduti, upload bloccati e autodistrutti).
        Transfer::deleted(function (Transfer $t) {
            AbuseGuard::recordDeletion($t);
            if ($t->status === Transfer::STATUS_READY && $t->expires_at?->isFuture() && ! $t->isDisabled() && ! $t->hasReachedDownloadLimit()) {
                app(SiteStats::class)->record('early_deletes');
            }
        });

        FileRequest::created(fn () => app(SiteStats::class)->record('requests_created'));

        Transfer::updated(function (Transfer $t) {
            if ($t->wasChanged('status') && $t->status === Transfer::STATUS_READY) {
                $stats = app(SiteStats::class);
                $stats->record('transfers_completed');
                $stats->record('bytes_completed', (int) $t->size_bytes);
            }
        });

        Event::listen(RequestHandled::class, fn (RequestHandled $e) => app(\App\Services\VisitorCounter::class)->record($e->request, $e->response));

        // Il download incrementa download_count con una query diretta (nessun evento del model):
        // si conta la risposta. Successo = JSON 200 con l'URL firmato, oppure redirect verso R2
        // (gli errori sono 4xx, o un redirect "indietro" sul nostro stesso sito).
        Event::listen(RequestHandled::class, function (RequestHandled $e) {
            if ($e->request->route()?->getName() !== 'transfers.download') {
                return;
            }

            $status = $e->response->getStatusCode();
            $location = (string) $e->response->headers->get('Location', '');
            $external = $location !== '' && parse_url($location, PHP_URL_HOST) !== $e->request->getHost();

            if ($status === 200 || ($status === 302 && $external)) {
                app(SiteStats::class)->record('downloads');
            }
        });
    }

    /**
     * Log di sicurezza: un evento per le risposte rilevanti, deciso da nome della rotta e stato HTTP.
     * Così i controller pubblici non vanno toccati.
     */
    private function registerSecurityLog(): void
    {
        Event::listen(RequestHandled::class, function (RequestHandled $e) {
            $route = $e->request->route();
            $name = $route?->getName();
            $status = $e->response->getStatusCode();
            $ok = $status >= 200 && $status < 300;

            $event = match (true) {
                $e->request->attributes->has('traffic_refused') => 'traffic_limit',
                $name === 'api.multipart.init' && $ok => 'upload_started',
                $name === 'api.multipart.init' && $status === 403 => 'upload_blocked',
                $name === 'api.multipart.init' && in_array($status, [422, 503], true) => 'upload_rejected',
                $name === 'api.multipart.complete' && $ok => 'upload_completed',
                $name === 'transfers.download' && $status === 422 => 'wrong_password',
                $name === 'transfers.download' && $status === 429 => 'password_locked',
                $name === 'transfers.download' && ($status === 200 || ($status === 302 && parse_url((string) $e->response->headers->get('Location'), PHP_URL_HOST) !== $e->request->getHost())) => 'download',
                $name === 'transfers.report' && $ok => 'report',
                $name === 'api.transfers.delete' && $ok => 'deleted_by_sender',
                $name === 'api.requests.store' && $ok => 'request_created',
                $status === 429 => 'rate_limited',
                default => null,
            };

            if ($event === null) {
                return;
            }

            $transfer = $route?->parameter('transfer');
            $uuid = is_object($transfer) ? $transfer->getKey() : (is_string($transfer) ? $transfer : null);
            if ($event === 'upload_started' && $uuid === null) {
                $uuid = $e->response->headers->get('Content-Type') === 'application/json'
                    ? (json_decode((string) $e->response->getContent(), true)['uuid'] ?? null)
                    : null;
            }

            app(SecurityLog::class)->record($event, $e->request->ip(), is_string($uuid) ? $uuid : null, $status);
        });

        // Cancellazione automatica (richiede lo scheduler: vedi routes/console.php).
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->call(fn () => app(SecurityLog::class)->prune())
                ->hourly()
                ->name('security-log-prune')
                ->withoutOverlapping();

            $schedule->call(function () {
                app(\App\Services\Admin\AuditLog::class)->prune();
                app(\App\Services\BanList::class)->prune();
                app(\App\Services\TrafficCap::class)->prune();
                app(\App\Services\VisitorCounter::class)->prune();
            })->hourly()->name('admin-prune')->withoutOverlapping();
        });
    }

    private function registerRoutes(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        // Passaggi anonimi della home (App\Services\Funnel): API senza sessione né cookie.
        Route::middleware(['api', 'throttle:funnel'])->prefix('api')->group(function () {
            Route::post('/passi', \App\Http\Controllers\FunnelController::class)->name('api.funnel');
        });

        Route::middleware(['web', AdminNetwork::class])
            ->prefix(config('admin.path'))
            ->name('admin.')
            ->group(function () {
                Route::middleware(AdminAuth::class.':guest')->group(function () {
                    Route::get('/login', [AdminAuthController::class, 'show'])->name('login');
                    Route::post('/login', [AdminAuthController::class, 'login'])->middleware('throttle:30,1')->name('login.submit');
                });

                // Link monouso per i nuovi amministratori (fuori dal login, con limite proprio).
                Route::get('/attiva/{token}', [\App\Http\Controllers\Admin\AdminSetupController::class, 'show'])->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:30,1')->name('setup');
                Route::post('/attiva/{token}', [\App\Http\Controllers\Admin\AdminSetupController::class, 'store'])->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:10,1')->name('setup.submit');

                Route::middleware(AdminAuth::class)->group(function () {
                    Route::post('/logout', [AdminAuthController::class, 'logout'])->name('logout');
                    Route::get('/secondo-fattore', [TwoFactorController::class, 'setup'])->name('two-factor.setup');
                    Route::post('/secondo-fattore', [TwoFactorController::class, 'confirm'])->name('two-factor.confirm');
                    Route::post('/codici-recupero', [TwoFactorController::class, 'newCodes'])->name('two-factor.codes');

                    Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');
                    Route::get('/live', [AdminDashboardController::class, 'live'])->name('live');
                    Route::get('/statistiche', [AdminDashboardController::class, 'stats'])->name('stats');
                    Route::get('/costi', [AdminDashboardController::class, 'costs'])->name('costs');
                    Route::post('/statistiche/passi/cancella', [AdminDashboardController::class, 'purgeFunnel'])->name('funnel.purge');
                    Route::get('/log', [AdminDashboardController::class, 'log'])->name('log');

                    Route::get('/link', [TransferAdminController::class, 'index'])->name('links');
                    Route::post('/link', [TransferAdminController::class, 'bulk'])->name('links.bulk');
                    Route::get('/link/{uuid}', [TransferAdminController::class, 'show'])->whereUuid('uuid')->name('links.show');
                    Route::get('/link/{uuid}/pacchetto', [TransferAdminController::class, 'evidence'])->whereUuid('uuid')->name('links.evidence');
                    Route::get('/link/{transfer}/copia-cifrata', [TransferAdminController::class, 'encryptedCopy'])->whereUuid('transfer')->name('links.copy');
                    Route::post('/link/{uuid}/avanzamento', [TransferAdminController::class, 'progress'])->whereUuid('uuid')->middleware('throttle:60,1')->name('links.progress');
                    Route::post('/link/{uuid}/{action}', [TransferAdminController::class, 'act'])
                        ->whereUuid('uuid')->whereIn('action', TransferAdminController::ACTIONS)->name('links.act');

                    Route::get('/segnalazioni', [AbuseController::class, 'index'])->name('reports');

                    Route::get('/ip-bloccati', [BanController::class, 'index'])->name('bans');
                    Route::post('/ip-bloccati', [BanController::class, 'store'])->name('bans.store');
                    Route::post('/ip-bloccati/{ban}/sblocca', [BanController::class, 'destroy'])->name('bans.destroy');

                    Route::get('/feedback', [FeedbackAdminController::class, 'index'])->name('feedback');
                    Route::post('/feedback/gestiti', [FeedbackAdminController::class, 'handleAll'])->name('feedback.all');
                    Route::post('/feedback/{feedback}', [FeedbackAdminController::class, 'update'])->name('feedback.update');

                    Route::get('/registro', [SystemController::class, 'audit'])->name('audit');

                    // Avvisi su Telegram: solo il titolare (controllo in AdminAuth).
                    Route::get('/avvisi', [\App\Http\Controllers\Admin\AlertController::class, 'index'])->name('alerts');
                    Route::post('/avvisi/{action}', \App\Http\Controllers\Admin\AlertController::class)
                        ->whereIn('action', ['token', 'collega', 'prova', 'scollega'])->middleware('throttle:20,1')->name('alerts.act');

                    // Altri amministratori: solo il titolare (controllo in AdminAuth).
                    Route::get('/amministratori', [\App\Http\Controllers\Admin\AdminUserController::class, 'index'])->name('users');
                    Route::post('/amministratori', [\App\Http\Controllers\Admin\AdminUserController::class, 'store'])->name('users.store');
                    Route::post('/amministratori/{id}/{action}', [\App\Http\Controllers\Admin\AdminUserController::class, 'act'])
                        ->whereNumber('id')->whereIn('action', ['nuovo-link', 'disattiva', 'riattiva', 'permessi', 'elimina'])->name('users.act');
                    Route::post('/r2/{task}', [SystemController::class, 'storage'])->whereIn('task', ['controlla', 'orfani', 'scaduti'])->name('storage');
                    Route::post('/code/riprova', [SystemController::class, 'retryJobs'])->name('jobs.retry');
                    Route::post('/traffico/azzera', [SystemController::class, 'resetTraffic'])->name('traffic.reset');
                    Route::post('/traffico/tetto', [SystemController::class, 'limitTraffic'])->name('traffic.limit');
                });
            });
    }
}

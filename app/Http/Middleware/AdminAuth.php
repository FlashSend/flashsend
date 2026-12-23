<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Admin\AdminAuthController;
use App\Services\Admin\AdminAccounts;
use App\Services\Admin\TwoFactor;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Protegge l'area admin: serve una sessione creata da AdminAuthController::login.
 *
 * La sessione scade dopo admin.idle_minutes di inattività o admin.max_session_hours
 * in totale, e si invalida da sola se cambi la password (ADMIN_PASSWORD_HASH).
 * Senza secondo fattore si apre solo la pagina per attivarlo.
 * Gli altri amministratori (admin_users): niente gestione account; "readonly" solo consultazione.
 * Tutte le risposte admin: noindex, mai in cache.
 */
class AdminAuth
{
    public function handle(Request $request, Closure $next, ?string $guestOnly = null): Response
    {
        // Area admin spenta finché non c'è una password.
        abort_if(blank(config('admin.password_hash')), 404);

        // Senza un account riconosciuto la sessione non vale, qualunque cosa contenga.
        $account = AdminAuthController::isLoggedIn($request) ? AdminAccounts::current($request) : null;
        $loggedIn = $account !== null;

        if ($guestOnly === 'guest') {
            $response = $loggedIn ? redirect()->route('admin.dashboard') : $next($request);
        } elseif (! $loggedIn) {
            AdminAuthController::forget($request);
            // Alle richieste fatte dagli script si risponde 401: seguendo un redirect riceverebbero la pagina
            // di login e la metterebbero al posto dei riquadri (public/js/admin.js su 401 ricarica la pagina).
            $response = $request->routeIs('admin.live') || $request->expectsJson()
                ? response()->json(['message' => 'Sessione scaduta: accedi di nuovo.'], 401)
                : redirect()->route('admin.login');
        } else {
            // L'aggiornamento automatico della panoramica non conta come attività.
            if (! $request->routeIs('admin.live')) {
                $request->session()->put('admin.last_seen', time());
            }
            $owner = $account['id'] === AdminAccounts::OWNER;
            $readonly = ($account['role'] ?? 'readonly') === 'readonly';

            if ($owner && TwoFactor::required() && ! TwoFactor::enabled() && ! $request->routeIs('admin.two-factor.*', 'admin.logout')) {
                // Il titolare attiva il 2FA qui; gli altri lo attivano dal link monouso, prima di poter entrare.
                $response = redirect()->route('admin.two-factor.setup');
            } elseif (! $owner && $request->routeIs('admin.two-factor.*', 'admin.users*', 'admin.alerts*')) {
                // Gestione degli account, 2FA e avvisi del titolare: solo il titolare.
                abort(403, 'Solo il titolare può aprire questa pagina.');
            } elseif ($readonly && ! $request->isMethodSafe() && ! $request->routeIs('admin.logout', 'admin.links.progress')) {
                abort(403, 'Il tuo account è di sola consultazione.');
            } elseif ($readonly && $request->routeIs('admin.links.evidence', 'admin.links.copy')) {
                abort(403, 'Il tuo account è di sola consultazione.');
            } else {
                $response = $next($request);
            }
        }

        $response->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}

<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // Senza sessione né cookie: lo interrogano i servizi di monitoraggio.
        then: function () {
            \Illuminate\Support\Facades\Route::get('/health', \App\Http\Controllers\HealthController::class)
                ->middleware('throttle:60,1')->name('health');
            // Riquadro isolato della verifica anti-bot, solo sul suo host (CaptchaHost).
            \Illuminate\Support\Facades\Route::get('/'.\App\Support\CaptchaFrame::PATH, \App\Http\Controllers\CaptchaController::class)
                ->middleware('throttle:60,1')->name('captcha');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // In produzione l'app sta dietro Cloudflare Tunnel: cloudflared gira sullo stesso server
        // e inoltra le richieste a 127.0.0.1:8000 con gli header X-Forwarded-*.
        // Ci fidiamo solo del proxy locale: così request->ip() è l'IP reale del visitatore
        // (serve al rate limiting) e isSecure() vede l'HTTPS del tunnel.
        // Header letti dal proxy fidato: X-Forwarded-For/Host/Port/Proto (Cloudflare li imposta tutti).
        $middleware->trustProxies(
            at: ['127.0.0.1', '::1'],
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO,
        );

        // Host ammessi (anche quando arrivano da X-Forwarded-Host, che Cloudflare inoltra così
        // come lo manda il visitatore): il dominio di APP_URL con i sottodomini (www) e le prove
        // in locale. Un host diverso riceve 404 invece di finire negli URL assoluti delle pagine.
        // Non si applica con APP_ENV=local né nei test.
        $middleware->trustHosts(at: ['^localhost$', '^127\\.0\\.0\\.1$', '^\\[::1\\]$'], subdomains: true);

        // HTTP → HTTPS con 301 in produzione (vedi il middleware). Va prima di tutto il resto.
        $middleware->append(\App\Http\Middleware\ForceHttps::class);

        // Lingua: cookie "locale" → Accept-Language → inglese (config filedrop.locales).
        // Il cookie della lingua non è segreto: in chiaro, così lo leggono anche le API.
        $middleware->encryptCookies(except: ['locale']);
        $middleware->web(append: [\App\Http\Middleware\SetLocale::class]);
        $middleware->api(append: [\App\Http\Middleware\SetLocale::class]);

        // HSTS, CSP con nonce, anti-iframe, nosniff, niente X-Powered-By (vedi config/filedrop.php 'csp').
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);

        // L'host della verifica anti-bot serve solo il riquadro (dopo SecurityHeaders: anche i 404 hanno gli header).
        $middleware->append(\App\Http\Middleware\CaptchaHost::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Le API rispondono sempre in JSON, anche per 404/403/422.
        $exceptions->shouldRenderJsonWhen(fn ($request) => $request->is('api/*') || $request->expectsJson());
    })->create();

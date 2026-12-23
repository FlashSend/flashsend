<?php

namespace App\Http\Middleware;

use App\Services\Turnstile;
use App\Support\CaptchaFrame;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Header di sicurezza su tutte le risposte, più una Content-Security-Policy con nonce.
 *
 * La chiave di cifratura vive nel frammento #key dell'URL: uno script iniettato potrebbe
 * leggerla. La CSP permette solo gli script con il nonce di questa risposta (più gli host
 * elencati in config/filedrop.php, chiave 'csp': oggi nessuno). Cloudflare Turnstile sta in un iframe
 * di un'altra origine (App\Support\CaptchaFrame), con la sua policy. Il nonce viene aggiunto qui a ogni tag
 * <script> dell'HTML generato dalle view, così le view non vanno toccate: l'output delle
 * view è già escapato da Blade, quindi un "<script" scritto da un utente non arriva mai
 * qui come tag vero.
 *
 * Alpine.js è la build CSP (public/js/vendor/alpine-csp-*.js): le espressioni x-* sono
 * interpretate senza eval, quindi niente 'unsafe-eval'.
 * Stili: con il CSS statico (public/css/app.css) i tag <style> ricevono il nonce come gli
 * script e solo gli attributi style="" restano ammessi (style-src-attr). Se il file manca
 * il layout usa Tailwind browser dal CDN: allora servono jsDelivr e 'unsafe-inline'.
 * Gli attributi on*="" inline restano bloccati: usare Alpine o addEventListener.
 *
 * FILEDROP_CSP=enforce (default) | report (solo segnalazione in console) | off
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = base64_encode(random_bytes(18));

        /** @var Response $response */
        $response = $next($request);

        // PHP aggiunge "X-Powered-By: PHP/x.y.z" (expose_php): non serve dire la versione.
        if (! headers_sent()) {
            header_remove('X-Powered-By');
        }
        $response->headers->remove('X-Powered-By');

        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'no-referrer',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=()',
            'Cross-Origin-Opener-Policy' => 'same-origin',
        ];

        // Il riquadro anti-bot è l'unica pagina che va in un iframe: decide frame-ancestors.
        $isCaptcha = $request->is(CaptchaFrame::PATH) && $response->isOk();
        if ($isCaptcha) {
            unset($headers['X-Frame-Options']);
        }

        if ($request->isSecure()) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }

        foreach ($headers as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        $mode = config('filedrop.csp.mode', 'enforce');

        if ($mode !== 'off') {
            if ($this->isHtml($response)) {
                $this->addNonce($response, $nonce);
            }

            $response->headers->set(
                $mode === 'report' ? 'Content-Security-Policy-Report-Only' : 'Content-Security-Policy',
                $isCaptcha ? $this->captchaPolicy($nonce) : $this->policy($nonce),
            );
        }

        if ($this->isHtml($response)) {
            $this->forbidRewriting($request, $response);
        }

        return $response;
    }

    /**
     * no-transform: Cloudflare consegna l'HTML così com'è. Senza, può aggiungere script suoi
     * (Web Analytics, email nascoste) copiandoci il nonce della CSP, che quindi non li fermerebbe:
     * potrebbero leggere la chiave nell'URL. Con no-transform non comprime più nemmeno le pagine,
     * perciò lo facciamo qui.
     */
    private function forbidRewriting(Request $request, Response $response): void
    {
        $response->headers->set('Cache-Control', $response->headers->get('Cache-Control').', no-transform');

        if ($response->headers->has('Content-Encoding') || ! in_array('gzip', $request->getEncodings(), true)) {
            return;
        }

        $gzip = gzencode((string) $response->getContent(), 6);
        if ($gzip !== false) {
            $response->setContent($gzip);
            $response->headers->set('Content-Encoding', 'gzip');
            $response->headers->set('Vary', 'Accept-Encoding', false);
            $response->headers->remove('Content-Length');
        }
    }

    private function policy(string $nonce): string
    {
        $csp = config('filedrop.csp');
        $list = fn (string $key) => implode(' ', $csp[$key] ?? []);
        $staticCss = self::hasStaticCss();

        return implode('; ', array_filter([
            "default-src 'self'",
            // Senza 'self': vale solo il nonce, così si bloccano anche gli script che un proxy aggiunge
            // alla pagina dal nostro stesso dominio (es. /cdn-cgi/ di Cloudflare).
            trim("script-src 'nonce-{$nonce}' ".$list('script').($staticCss ? '' : ' https://cdn.jsdelivr.net')),
            $staticCss
                ? trim("style-src 'self' 'nonce-{$nonce}' ".$list('style'))
                : trim("style-src 'self' 'unsafe-inline' ".$list('style')),
            $staticCss ? "style-src-attr 'unsafe-inline'" : null,
            trim("font-src 'self' data: ".$list('font')),
            "img-src 'self' data: blob: ".$list('img'),
            "connect-src 'self' ".$list('connect'),
            "media-src 'self' blob: ".$list('media'),
            trim("frame-src 'self' blob: ".implode(' ', array_filter([Turnstile::enabled() ? CaptchaFrame::origin() : null, ...($csp['frame'] ?? [])]))),
            "worker-src 'self' blob:",
            "object-src 'none'",
            "base-uri 'none'",
            "form-action 'self'",
            "frame-ancestors 'none'",
            'upgrade-insecure-requests',
        ]));
    }

    /** Riquadro anti-bot: solo Turnstile, e solo dentro le nostre pagine. */
    private function captchaPolicy(string $nonce): string
    {
        $turnstile = 'https://challenges.cloudflare.com';

        return implode('; ', [
            "default-src 'none'",
            "script-src 'nonce-{$nonce}' {$turnstile}",
            "style-src 'unsafe-inline'",
            "img-src 'self' data: {$turnstile}",
            "connect-src 'self' {$turnstile}",
            "frame-src {$turnstile}",
            "base-uri 'none'",
            "form-action 'none'",
            'frame-ancestors '.(implode(' ', CaptchaFrame::parents()) ?: "'none'"),
        ]);
    }

    /** true se esiste il CSS di Tailwind generato (public/css/app.css). */
    public static function hasStaticCss(): bool
    {
        return is_file(public_path('css/app.css'));
    }

    private function isHtml(Response $response): bool
    {
        return str_contains((string) $response->headers->get('Content-Type'), 'text/html')
            && is_string($response->getContent());
    }

    private function addNonce(Response $response, string $nonce): void
    {
        $html = preg_replace_callback(
            '/<(script|style)\b(?![^>]*\bnonce=)/i',
            fn ($m) => '<'.$m[1].' nonce="'.$nonce.'"',
            (string) $response->getContent(),
        );

        if (is_string($html)) {
            $response->setContent($html);
        }
    }
}

<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * In produzione reindirizza (301) ogni richiesta HTTP alla stessa pagina in HTTPS.
 *
 * Dietro Cloudflare Tunnel il server locale riceve sempre HTTP: lo schema reale del
 * visitatore arriva nell'header X-Forwarded-Proto, letto da Laravel perché il proxy
 * (127.0.0.1) è fidato (bootstrap/app.php, trustProxies). Quindi isSecure() è true per chi
 * è già in HTTPS e non si creano loop di redirect.
 *
 * Le richieste dirette a localhost/127.0.0.1 (prove sul PC) non vengono toccate.
 * FILEDROP_FORCE_HTTPS=false lo spegne.
 */
class ForceHttps
{
    private const LOCAL_HOSTS = ['localhost', '127.0.0.1', '::1', '[::1]'];

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->shouldRedirect($request)) {
            $host = parse_url((string) config('app.url'), PHP_URL_HOST) ?: $request->getHost();

            // Solo il dominio configurato (o un suo sottodominio come www): niente open redirect
            // verso host arbitrari passati nell'header Host.
            $requested = strtolower($request->getHost());
            if ($requested === $host || str_ends_with($requested, '.'.$host)) {
                $host = $requested;
            }

            return redirect()->away('https://'.$host.$request->getRequestUri(), 301);
        }

        return $next($request);
    }

    private function shouldRedirect(Request $request): bool
    {
        return config('filedrop.force_https')
            && app()->isProduction()
            && ! $request->isSecure()
            && ! in_array(strtolower($request->getHost()), self::LOCAL_HOSTS, true)
            && ! $request->is('up');
    }
}

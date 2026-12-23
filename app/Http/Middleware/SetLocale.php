<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sceglie la lingua dell'interfaccia, in quest'ordine:
 *   0. lingua fissata dalla rotta (es. guide SEO in italiano: ->defaults('locale', 'it'))
 *   1. ?lang=xx nell'URL (selettore lingua): diventa anche la scelta salvata nel cookie
 *   2. cookie "locale" (scelta manuale precedente, 1 anno)
 *   3. header Accept-Language del browser
 *   4. config('filedrop.default_locale'), di default inglese
 *
 * Le lingue ammesse sono in config('filedrop.locales'): un valore diverso viene ignorato.
 */
class SetLocale
{
    public const COOKIE = 'locale';

    public function handle(Request $request, Closure $next): Response
    {
        $supported = array_keys(config('filedrop.locales', ['en' => 'EN']));
        $chosen = $this->supported($request->query('lang'), $supported);

        $locale = $this->supported($request->route()?->defaults['locale'] ?? null, $supported)
            ?? $chosen
            ?? $this->supported($request->cookie(self::COOKIE), $supported)
            ?? $this->fromAcceptLanguage($request, $supported)
            ?? $this->supported(config('filedrop.default_locale'), $supported)
            ?? $supported[0];

        app()->setLocale($locale);

        /** @var Response $response */
        $response = $next($request);

        if ($chosen !== null && $chosen !== $request->cookie(self::COOKIE)) {
            // Cookie tecnico (preferenza dell'utente), non serve consenso. Leggibile dalle API.
            $response->headers->setCookie(Cookie::make(self::COOKIE, $chosen, 60 * 24 * 365, '/', null, $request->isSecure(), false, false, 'lax'));
        }

        // Stesso URL, lingua diversa a seconda del browser: le cache devono tenerne conto.
        $response->headers->set('Vary', trim(implode(', ', array_unique(array_filter(array_map(
            'trim',
            array_merge(explode(',', (string) $response->headers->get('Vary')), ['Accept-Language', 'Cookie'])
        ))))));
        $response->headers->set('Content-Language', $locale);

        return $response;
    }

    private function supported(mixed $value, array $supported): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }
        $value = strtolower(substr($value, 0, 2));

        return in_array($value, $supported, true) ? $value : null;
    }

    /** "it-IT,it;q=0.9,en;q=0.8" → la prima lingua supportata, rispettando i pesi q. */
    private function fromAcceptLanguage(Request $request, array $supported): ?string
    {
        $header = (string) $request->header('Accept-Language');
        if ($header === '') {
            return null;
        }

        $candidates = [];
        foreach (array_slice(explode(',', $header), 0, 20) as $i => $part) {
            $bits = explode(';', trim($part));
            $tag = strtolower(trim($bits[0]));
            $q = 1.0;
            foreach (array_slice($bits, 1) as $param) {
                if (preg_match('/^\s*q=([0-9.]+)\s*$/', $param, $m)) {
                    $q = (float) $m[1];
                }
            }
            if ($tag !== '' && $tag !== '*' && $q > 0) {
                $candidates[] = [$tag, $q, $i];
            }
        }

        usort($candidates, fn ($a, $b) => [$b[1], $a[2]] <=> [$a[1], $b[2]]);

        foreach ($candidates as [$tag]) {
            if ($found = $this->supported($tag, $supported)) {
                return $found;
            }
        }

        return null;
    }
}

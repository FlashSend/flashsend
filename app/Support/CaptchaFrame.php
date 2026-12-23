<?php

namespace App\Support;

/**
 * Verifica anti-bot (Cloudflare Turnstile) isolata dalle pagine del sito.
 *
 * La chiave di cifratura sta nel #frammento dell'URL e nel localStorage: uno script esterno nella
 * pagina potrebbe leggerli. Turnstile gira quindi in un iframe servito da un host dedicato
 * (https://verifica.flashsend.it/captcha): per il browser è un'altra origine, e da lì non si leggono né
 * l'URL, né il contenuto, né il localStorage della pagina che lo contiene. Alla pagina arriva solo il token.
 *
 * L'host dedicato non serve nient'altro (App\Http\Middleware\CaptchaHost). Non usare www o il dominio
 * principale: sono origini in cui il sito può aver salvato delle chiavi.
 */
class CaptchaFrame
{
    public const PATH = 'captcha';

    /** Origine del riquadro, es. "https://verifica.flashsend.it". Vuota se APP_URL non ha un host. */
    public static function origin(): string
    {
        $configured = rtrim((string) config('services.turnstile.frame_origin'), '/');
        if ($configured !== '') {
            return $configured;
        }

        $host = self::siteHost();

        return $host === '' ? '' : 'https://verifica.'.$host;
    }

    public static function host(): string
    {
        return strtolower((string) parse_url(self::origin(), PHP_URL_HOST));
    }

    public static function url(): string
    {
        return self::origin().'/'.self::PATH;
    }

    /**
     * Pagine che possono contenere il riquadro (frame-ancestors) e ricevere il token.
     *
     * @return list<string>
     */
    public static function parents(): array
    {
        $url = (string) config('app.url');
        $host = self::siteHost();
        if ($host === '') {
            return [];
        }
        $scheme = parse_url($url, PHP_URL_SCHEME) ?: 'https';
        $port = parse_url($url, PHP_URL_PORT);
        $suffix = $port ? ':'.$port : '';

        return ["{$scheme}://{$host}{$suffix}", "{$scheme}://www.{$host}{$suffix}"];
    }

    private static function siteHost(): string
    {
        $host = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));

        return str_starts_with($host, 'www.') ? substr($host, 4) : $host;
    }
}

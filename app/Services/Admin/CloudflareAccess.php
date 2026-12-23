<?php

namespace App\Services\Admin;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Verifica il token di Cloudflare Access (header Cf-Access-Jwt-Assertion): firma RS256 con i
 * certificati del team, destinatario, emittente e scadenza. La sola presenza dell'header non
 * basta, perché chi raggiunge il server senza passare da Access potrebbe scriverlo da sé.
 */
class CloudflareAccess
{
    public static function enabled(): bool
    {
        return self::team() !== '' && self::audience() !== '';
    }

    /** Configurazione a metà: meglio chiudere che lasciare aperto. */
    public static function misconfigured(): bool
    {
        return (self::team() !== '') !== (self::audience() !== '');
    }

    public function allows(Request $request): bool
    {
        $parts = explode('.', (string) $request->header('Cf-Access-Jwt-Assertion'));
        if (count($parts) !== 3) {
            return false;
        }

        $header = json_decode(self::decode($parts[0]), true);
        $claims = json_decode(self::decode($parts[1]), true);
        if (! is_array($header) || ! is_array($claims) || ($header['alg'] ?? '') !== 'RS256' || ! is_string($header['kid'] ?? null)) {
            return false;
        }

        $certificate = $this->certificate($header['kid']);
        if ($certificate === null || openssl_verify($parts[0].'.'.$parts[1], self::decode($parts[2]), $certificate, OPENSSL_ALGO_SHA256) !== 1) {
            return false;
        }

        $now = time();

        return in_array(self::audience(), (array) ($claims['aud'] ?? []), true)
            && ($claims['iss'] ?? '') === 'https://'.self::team()
            && (int) ($claims['exp'] ?? 0) > $now
            && (int) ($claims['nbf'] ?? 0) <= $now + 60;
    }

    /**
     * Certificato con cui è firmato il token. Cloudflare cambia le chiavi ogni tanto: se $kid non è tra quelle
     * in cache si rileggono subito, ma al massimo una volta al minuto. Il token arriva da chiunque, e con kid
     * inventati si potrebbe altrimenti far partire una richiesta verso Cloudflare a ogni visita.
     */
    private function certificate(string $kid): ?string
    {
        $key = 'cf-access-certs:'.self::team();
        $certs = Cache::get($key);
        if (isset($certs[$kid])) {
            return $certs[$kid];
        }

        // Con la cache vuota si legge comunque: altrimenti due pagine aperte insieme allo scadere si ostacolerebbero.
        if (! Cache::add('cf-access-certs:refresh:'.self::team(), 1, 60) && is_array($certs)) {
            return null;
        }

        try {
            $fresh = collect(Http::timeout(5)->get('https://'.self::team().'/cdn-cgi/access/certs')->throw()->json('public_certs'))
                ->pluck('cert', 'kid')->all();
        } catch (\Throwable $e) {
            Log::warning('Cloudflare Access: certificati non letti', ['error' => $e->getMessage()]);

            return null;
        }
        if ($fresh === []) {
            return null; // risposta senza certificati: si tengono quelli di prima
        }
        Cache::put($key, $fresh, 3600);

        return $fresh[$kid] ?? null;
    }

    /** Solo il nome host, anche se nel .env è scritto come indirizzo (https://nome.cloudflareaccess.com/). */
    private static function team(): string
    {
        return trim((string) preg_replace('#^https?://#i', '', trim((string) config('admin.access_team_domain'))), "/ \t");
    }

    private static function audience(): string
    {
        return trim((string) config('admin.access_audience'));
    }

    private static function decode(string $part): string
    {
        return (string) base64_decode(strtr($part, '-_', '+/'));
    }
}

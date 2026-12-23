<?php

namespace App\Services\Admin;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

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

    private function certificate(string $kid): ?string
    {
        try {
            $certs = Cache::remember('cf-access-certs:'.self::team(), 3600, fn () => collect(
                Http::timeout(5)->get('https://'.self::team().'/cdn-cgi/access/certs')->throw()->json('public_certs')
            )->pluck('cert', 'kid')->all());
        } catch (\Throwable) {
            return null;
        }

        return $certs[$kid] ?? null;
    }

    private static function team(): string
    {
        return trim((string) config('admin.access_team_domain'));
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

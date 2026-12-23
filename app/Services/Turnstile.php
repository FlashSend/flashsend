<?php

namespace App\Services;

use App\Support\CaptchaFrame;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Cloudflare Turnstile (CAPTCHA senza puzzle).
 *
 * Attivo solo se nel .env ci sono TURNSTILE_SITE_KEY e TURNSTILE_SECRET_KEY
 * (e TURNSTILE_ENABLED non è false). Senza chiavi il sito funziona come prima.
 * Il token arriva dal browser nel campo "cf_turnstile_response" e vale una sola volta.
 * Lato server si controllano con siteverify: esito, hostname (solo i nostri domini)
 * e action (il widget di upload non vale per le segnalazioni e viceversa).
 */
class Turnstile
{
    private const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public static function enabled(): bool
    {
        return (bool) config('services.turnstile.enabled', true)
            && filled(config('services.turnstile.site_key'))
            && filled(config('services.turnstile.secret_key'));
    }

    public static function siteKey(): ?string
    {
        return self::enabled() ? (string) config('services.turnstile.site_key') : null;
    }

    /** Indirizzo del riquadro isolato con il widget, null se Turnstile è spento. */
    public static function frameUrl(): ?string
    {
        return self::enabled() ? CaptchaFrame::url() : null;
    }

    /**
     * Verifica il token. Non fa nulla se Turnstile è spento.
     *
     * @param  string  $action  action attesa ("upload" o "report"), uguale a quella del widget
     *
     * @throws ValidationException se la verifica fallisce
     */
    public function verify(mixed $token, ?string $ip, string $action): void
    {
        if (! self::enabled()) {
            return;
        }

        $fail = fn () => ValidationException::withMessages([
            'captcha' => __('Verifica anti-bot non riuscita: ricarica la pagina e riprova.'),
        ]);

        if (! is_string($token) || $token === '' || strlen($token) > 2048) {
            throw $fail();
        }

        try {
            $response = Http::asForm()->timeout(10)->post(self::VERIFY_URL, array_filter([
                'secret' => config('services.turnstile.secret_key'),
                'response' => $token,
                'remoteip' => $ip,
            ]));
        } catch (\Throwable $e) {
            // Se Cloudflare non risponde si blocca (fail closed): meglio un upload in meno che un bot in più.
            Log::warning('Turnstile non raggiungibile', ['error' => $e->getMessage()]);
            throw $fail();
        }

        if (! $response->successful() || $response->json('success') !== true) {
            throw $fail();
        }

        $hostname = strtolower((string) $response->json('hostname'));
        if (! in_array($hostname, self::allowedHostnames(), true)) {
            Log::warning('Turnstile: hostname non ammesso', ['hostname' => $hostname]);
            throw $fail();
        }

        if ($response->json('action') !== $action) {
            Log::warning('Turnstile: action errata', ['expected' => $action, 'got' => $response->json('action')]);
            throw $fail();
        }
    }

    /** @return list<string> */
    public static function allowedHostnames(): array
    {
        $configured = (array) config('services.turnstile.hostnames', []);
        if ($configured !== []) {
            return array_values(array_unique([...array_map('strtolower', $configured), CaptchaFrame::host()]));
        }

        $host = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        if ($host === '') {
            return [];
        }
        $bare = str_starts_with($host, 'www.') ? substr($host, 4) : $host;

        return array_values(array_unique([$bare, 'www.'.$bare, CaptchaFrame::host()]));
    }
}

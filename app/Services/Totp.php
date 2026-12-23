<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

/**
 * Codici a 6 cifre delle app di autenticazione (TOTP, RFC 6238: SHA-1, 30 secondi),
 * compatibili con Google Authenticator, Microsoft Authenticator, 1Password, Aegis…
 *
 * Il segreto (base32) sta nel .env come ADMIN_TOTP_SECRET; vuoto = secondo fattore spento.
 * Ogni codice vale una sola volta (anti replay) e si accetta ±1 intervallo per l'orologio.
 */
class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function generateSecret(int $bytes = 20): string
    {
        return self::base32Encode(random_bytes($bytes));
    }

    public static function uri(string $secret, string $account, string $issuer): string
    {
        return 'otpauth://totp/'.rawurlencode($issuer.':'.$account)
            .'?secret='.$secret.'&issuer='.rawurlencode($issuer).'&algorithm=SHA1&digits=6&period=30';
    }

    public static function code(string $secret, int $step): string
    {
        $key = self::base32Decode($secret);
        $hash = hash_hmac('sha1', pack('J', $step), $key, true);
        $offset = ord($hash[19]) & 0x0F;
        $value = ((ord($hash[$offset]) & 0x7F) << 24) | (ord($hash[$offset + 1]) << 16) | (ord($hash[$offset + 2]) << 8) | ord($hash[$offset + 3]);

        return str_pad((string) ($value % 1_000_000), 6, '0', STR_PAD_LEFT);
    }

    /** true se il codice è giusto e non è già stato usato. */
    public static function verify(string $secret, mixed $code, ?int $now = null): bool
    {
        if (! is_string($code) || ! preg_match('/^\d{6}$/', $code = str_replace(' ', '', $code)) || self::base32Decode($secret) === '') {
            return false;
        }

        $step = intdiv($now ?? time(), 30);
        foreach ([0, -1, 1] as $delta) {
            if (hash_equals(self::code($secret, $step + $delta), $code)) {
                // Anti replay: lo stesso intervallo non vale due volte.
                return Cache::add('admin-totp-used:'.hash('sha256', $secret).':'.($step + $delta), 1, 120);
            }
        }

        return false;
    }

    private static function base32Encode(string $data): string
    {
        $bits = '';
        foreach (str_split($data) as $c) {
            $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::ALPHABET[bindec(str_pad($chunk, 5, '0'))];
        }

        return $out;
    }

    private static function base32Decode(string $s): string
    {
        $s = strtoupper(preg_replace('/[\s=]/', '', $s));
        $bits = '';
        foreach (str_split($s) as $c) {
            $i = strpos(self::ALPHABET, $c);
            if ($i === false) {
                return '';
            }
            $bits .= str_pad(decbin($i), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr(bindec($byte));
            }
        }

        return $out;
    }
}

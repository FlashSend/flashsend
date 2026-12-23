<?php

namespace App\Support;

/**
 * "Chi è" un visitatore per limiti, quote e blocchi.
 *
 * IPv4: l'indirizzo intero. IPv6: il prefisso /64, perché una connessione domestica o una
 * VPS riceve un'intera /64 (2^64 indirizzi) e cambiando l'ultima parte si otterrebbero
 * limiti nuovi a volontà. Per le segnalazioni di abuso si usa un prefisso più largo
 * (reportBucket): /24 in IPv4 e /48 in IPv6.
 *
 * Il log di sicurezza continua a salvare l'IP completo.
 */
final class ClientIp
{
    /** Chiave per quote, rate limit, tentativi di password e blocchi. */
    public static function bucket(?string $ip): string
    {
        return self::prefix($ip, 32, 64);
    }

    /** Chiave per contare le segnalazioni "da connessioni diverse". */
    public static function reportBucket(?string $ip): string
    {
        return self::prefix($ip, 24, 48);
    }

    /** Indirizzo di rete di un CIDR qualsiasi, es. 203.0.113.77 e 24 → 203.0.113.0/24. */
    public static function network(string $ip, int $bits): string
    {
        return self::prefix($ip, $bits, $bits);
    }

    public static function isIpv6(?string $ip): bool
    {
        return is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
    }

    private static function prefix(?string $ip, int $v4Bits, int $v6Bits): string
    {
        $ip = (string) $ip;
        $packed = @inet_pton($ip);
        if ($packed === false) {
            return $ip;
        }

        // IPv4 scritto come IPv6 (::ffff:1.2.3.4): si tratta come IPv4.
        if (strlen($packed) === 16 && str_starts_with($packed, str_repeat("\0", 10)."\xff\xff")) {
            $packed = substr($packed, 12);
        }

        $bits = strlen($packed) === 4 ? $v4Bits : $v6Bits;
        if ($bits === strlen($packed) * 8) {
            return inet_ntop($packed); // indirizzo intero: stesso formato di sempre (hash e blocchi già salvati restano validi)
        }
        $bytes = intdiv($bits, 8);
        $masked = substr($packed, 0, $bytes);
        if ($bits % 8 !== 0) {
            $masked .= chr(ord($packed[$bytes]) & (0xFF << (8 - $bits % 8) & 0xFF));
        }
        $masked = str_pad($masked, strlen($packed), "\0");

        return inet_ntop($masked).'/'.$bits;
    }
}

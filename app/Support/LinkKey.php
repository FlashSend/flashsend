<?php

namespace App\Support;

/**
 * Toglie le chiavi di decifratura dai testi liberi (segnalazioni, feedback).
 *
 * Nel link la chiave sta dopo il # e il browser non la invia mai, ma chi incolla il link
 * completo in un campo di testo la manderebbe al server. Lo stesso filtro gira prima nel
 * browser (public/js/link-key.js): questo è la seconda barriera.
 */
final class LinkKey
{
    public const REPLACEMENT = '[chiave rimossa]';

    public static function strip(?string $text): ?string
    {
        if ($text === null || $text === '') {
            return $text;
        }

        // #key=…, #k=…&pk=…, #t=… (anche con # scritto come %23)
        $text = preg_replace('/(?:#|%23)\s*[a-z]{1,4}(?:=|%3D)[^\s<>"\']*/iu', '#'.self::REPLACEMENT, $text) ?? '';

        // Una chiave da sola: 32 byte in base64url sono 43 caratteri (un UUID ne ha 36).
        return preg_replace('/(?<![A-Za-z0-9_-])[A-Za-z0-9_-]{43}(?![A-Za-z0-9_-])/', self::REPLACEMENT, $text);
    }
}

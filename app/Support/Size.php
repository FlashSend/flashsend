<?php

namespace App\Support;

/**
 * Dimensioni leggibili.
 * Usa unità binarie (1 GB = 1024³ byte) come il resto dell'app.
 */
final class Size
{
    /**
     * Dimensione di un file, da "0 B" a "1,5 TB", senza l'estensione PHP intl (Number::fileSize la richiede).
     * Separatori della lingua $locale (default: quella corrente), come nella UI JavaScript.
     */
    public static function human(int|float $bytes, int $decimals = 1, ?string $locale = null): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $bytes = max(0, $bytes);
        $i = $bytes > 0 ? min(count($units) - 1, (int) floor(log($bytes, 1024))) : 0;

        [$dec, $thousands] = ($locale ?? app()->getLocale()) === 'it' ? [',', '.'] : ['.', ','];

        return number_format($bytes / (1024 ** $i), $i === 0 ? 0 : $decimals, $dec, $thousands).' '.$units[$i];
    }

    /** Limite tondo, senza decimali inutili: "30 GB", "1,5 TB", "500 MB". */
    public static function label(int $bytes): string
    {
        $dec = app()->getLocale() === 'it' ? ',' : '.';
        [$div, $unit] = match (true) {
            $bytes >= 1024 ** 4 => [1024 ** 4, 'TB'],
            $bytes >= 1024 ** 3 => [1024 ** 3, 'GB'],
            default => [1024 ** 2, 'MB'],
        };

        return rtrim(rtrim(number_format($bytes / $div, 1, $dec, ''), '0'), $dec).' '.$unit;
    }
}

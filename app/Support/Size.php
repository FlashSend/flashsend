<?php

namespace App\Support;

/**
 * Dimensioni leggibili per i limiti mostrati agli utenti: "30 GB", "1 TB", "1,5 TB".
 * Usa unità binarie (1 GB = 1024³ byte) come il resto dell'app.
 */
final class Size
{
    public static function label(int $bytes): string
    {
        $dec = app()->getLocale() === 'it' ? ',' : '.';
        [$div, $unit] = $bytes >= 1024 ** 4 ? [1024 ** 4, 'TB'] : [1024 ** 3, 'GB'];

        return rtrim(rtrim(number_format($bytes / $div, 1, $dec, ''), '0'), $dec).' '.$unit;
    }
}

<?php

namespace App\Support;

/**
 * Più copie del sito possono usare lo stesso bucket R2 con database diversi (es. una prova su
 * un nuovo server). Solo quella principale può cancellare: per le altre i file che non
 * conoscono sembrerebbero orfani o scaduti.
 *
 * FILEDROP_PRIMARY_HOST è il nome del computer, non un semplice sì/no: così un .env copiato
 * altrove non rende principale anche la copia. Si imposta con php artisan app:set-primary.
 */
final class PrimaryInstallation
{
    /** Dichiarata in modo esplicito come principale: serve per la pulizia degli orfani. */
    public static function confirmed(): bool
    {
        $host = trim((string) config('filedrop.primary_host'));

        return $host !== '' && strcasecmp($host, (string) gethostname()) === 0;
    }

    /** Una copia: è indicato un altro computer. */
    public static function isCopy(): bool
    {
        return trim((string) config('filedrop.primary_host')) !== '' && ! self::confirmed();
    }

    /** @throws \RuntimeException */
    public static function ensureCanDelete(): void
    {
        if (self::isCopy()) {
            throw new \RuntimeException('Questa è una copia del sito (FILEDROP_PRIMARY_HOST indica un altro computer): non può cancellare da R2.');
        }
    }
}

<?php

namespace App\Support;

/**
 * Pagine di testo lungo (legali, sicurezza): una vista per lingua invece di centinaia di
 * stringhe in lang/*.json. La versione italiana è la vista base (es. legal.terms), le altre
 * stanno in resources/views/{lingua}/… (es. en/legal/terms.blade.php).
 * Per una lingua senza la sua versione si usa l'inglese, poi l'italiano.
 */
class LocalizedView
{
    public static function name(string $view): string
    {
        $locale = app()->getLocale();
        if ($locale === 'it') {
            return $view;
        }

        foreach (array_unique([$locale, 'en']) as $candidate) {
            if (view()->exists("{$candidate}.{$view}")) {
                return "{$candidate}.{$view}";
            }
        }

        return $view;
    }
}

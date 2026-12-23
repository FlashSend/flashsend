<?php

namespace App\Support;

/**
 * Guide SEO (config/seo.php): ogni guida italiana ha la sua versione inglese con un indirizzo proprio.
 * Le due lingue sono collegate dalla chiave 'it' delle voci inglesi.
 */
class SeoGuides
{
    public const LOCALES = ['it', 'en'];

    /** @return array<string, array<string, string>> slug => dati della pagina */
    public static function pages(string $locale): array
    {
        return config($locale === 'it' ? 'seo.pages' : 'seo.pages_en', []);
    }

    public static function routeName(string $slug, string $locale): string
    {
        return ($locale === 'it' ? 'seo.' : 'seo.en.').$slug;
    }

    public static function view(string $slug, string $locale): string
    {
        return ($locale === 'it' ? 'seo.' : 'en.seo.').$slug;
    }

    public static function url(string $slug, string $locale): string
    {
        return route(self::routeName($slug, $locale));
    }

    /** @return array<string, string> lingua => indirizzo della stessa guida (compresa quella di partenza) */
    public static function alternates(string $slug, string $locale): array
    {
        $italian = $locale === 'it' ? $slug : (self::pages('en')[$slug]['it'] ?? null);
        $english = $locale === 'en' ? $slug : collect(self::pages('en'))->search(fn ($page) => $page['it'] === $slug);

        return array_filter([
            'it' => $italian ? self::url($italian, 'it') : null,
            'en' => $english ? self::url($english, 'en') : null,
        ]);
    }
}

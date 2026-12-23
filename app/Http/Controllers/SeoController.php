<?php

namespace App\Http\Controllers;

use App\Support\SeoGuides;
use Illuminate\Http\Response;

/**
 * Guide SEO (config/seo.php), in italiano e in inglese, e /sitemap.xml.
 */
class SeoController extends Controller
{
    public function page(string $slug, string $locale)
    {
        $pages = SeoGuides::pages($locale);
        abort_unless(isset($pages[$slug]), 404);

        return view(SeoGuides::view($slug, $locale), [
            'page' => $pages[$slug],
            'slug' => $slug,
            'related' => collect($pages)->except($slug),
        ]);
    }

    /**
     * Elenca la home e le guide SEO: solo pagine indicizzabili
     * (le pagine legali e quelle di download hanno noindex).
     */
    public function sitemap(): Response
    {
        $urls = collect([['loc' => url('/'), 'lastmod' => $this->lastModified('app')]]);
        foreach (SeoGuides::LOCALES as $locale) {
            foreach (array_keys(SeoGuides::pages($locale)) as $slug) {
                $urls->push(['loc' => SeoGuides::url($slug, $locale), 'lastmod' => $this->lastModified(SeoGuides::view($slug, $locale))]);
            }
        }

        return response()
            ->view('seo.sitemap', ['urls' => $urls])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    private function lastModified(string $view): ?string
    {
        return view()->exists($view) ? date('Y-m-d', filemtime(view()->getFinder()->find($view))) : null;
    }
}

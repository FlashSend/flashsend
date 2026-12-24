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
     * Elenca la home, le altre pagine pubbliche e le guide SEO: solo pagine indicizzabili
     * (le pagine legali e quelle di download hanno noindex).
     */
    public function sitemap(): Response
    {
        $urls = collect([
            ['loc' => url('/'), 'lastmod' => $this->lastModified('app')],
            ['loc' => route('requests.create'), 'lastmod' => $this->lastModified('requests.create')],
            ['loc' => route('requests.create.en'), 'lastmod' => $this->lastModified('requests.create')],
            // Stesso indirizzo in due lingue: conta la vista cambiata per ultima.
            ['loc' => route('security'), 'lastmod' => $this->lastModified('security', 'en.security')],
            ['loc' => route('project'), 'lastmod' => $this->lastModified('project', 'en.project')],
        ]);
        foreach (SeoGuides::LOCALES as $locale) {
            foreach (array_keys(SeoGuides::pages($locale)) as $slug) {
                $urls->push(['loc' => SeoGuides::url($slug, $locale), 'lastmod' => $this->lastModified(SeoGuides::view($slug, $locale))]);
            }
        }

        return response()
            ->view('seo.sitemap', ['urls' => $urls])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    private function lastModified(string ...$views): ?string
    {
        $times = array_map(fn ($view) => filemtime(view()->getFinder()->find($view)), array_filter($views, view()->exists(...)));

        return $times ? date('Y-m-d', max($times)) : null;
    }
}

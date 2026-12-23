<?php

use App\Http\Controllers\SeoController;
use App\Support\SeoGuides;
use Illuminate\Support\Facades\Route;

/*
| Guide SEO in italiano e in inglese (config/seo.php) e sitemap.
| Incluso da routes/web.php.
*/

foreach (SeoGuides::LOCALES as $guideLocale) {
    foreach (array_keys(SeoGuides::pages($guideLocale)) as $slug) {
        Route::get('/'.$slug, [SeoController::class, 'page'])
            ->defaults('slug', $slug)
            // Un indirizzo per lingua: lingua fissa, indipendente da browser e cookie (SetLocale).
            ->defaults('locale', $guideLocale)
            ->name(SeoGuides::routeName($slug, $guideLocale));
    }
}

Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('sitemap');

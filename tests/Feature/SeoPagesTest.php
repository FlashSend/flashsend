<?php

namespace Tests\Feature;

use Tests\TestCase;

class SeoPagesTest extends TestCase
{
    public function test_every_seo_page_renders_with_unique_meta(): void
    {
        $titles = [];

        foreach (config('seo.pages') + config('seo.pages_en') as $slug => $page) {
            $this->get('/'.$slug)
                ->assertOk()
                ->assertSee('<title>'.e($page['title']).'</title>', false)
                ->assertSee('<meta name="description" content="'.e($page['description']).'">', false)
                ->assertSee('content="index, follow"', false)
                ->assertSee('application/ld+json', false)
                ->assertSee(route('home'), false);

            $titles[] = $page['title'];
        }

        $this->assertSame(count($titles), count(array_unique($titles)));
    }

    public function test_sitemap_lists_home_and_guides(): void
    {
        $response = $this->get('/sitemap.xml')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8');

        foreach (array_keys(config('seo.pages') + config('seo.pages_en')) as $slug) {
            $response->assertSee('<loc>'.url($slug).'</loc>', false);
        }
        $response->assertDontSee('/api/', false);
    }

    public function test_sitemap_lists_the_other_public_pages_and_they_are_indexable(): void
    {
        $xml = simplexml_load_string($this->get('/sitemap.xml')->assertOk()->getContent());
        $lastmod = [];
        foreach ($xml->url as $url) {
            $lastmod[(string) $url->loc] = (string) $url->lastmod;
        }
        $this->assertCount(count($xml->url), $lastmod, 'nessun indirizzo ripetuto');

        foreach (['/richiedi', '/request', '/sicurezza', '/progetto'] as $path) {
            $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\d$/', $lastmod[url($path)] ?? '', $path);
            foreach (['it', 'en'] as $locale) {
                $this->withHeader('Accept-Language', $locale)->get($path)->assertOk()
                    ->assertSee('content="index, follow"', false)
                    ->assertSee('<link rel="canonical" href="'.url($path).'">', false);
            }
        }
    }

    public function test_home_is_indexable(): void
    {
        $this->get('/')->assertOk()->assertSee('content="index, follow"', false);
    }

    public function test_every_guide_is_paired_with_its_translation(): void
    {
        $this->assertEqualsCanonicalizing(array_keys(config('seo.pages')), array_column(config('seo.pages_en'), 'it'));
        $this->assertEmpty(array_intersect_key(config('seo.pages'), config('seo.pages_en')));

        foreach (config('seo.pages_en') as $en => $page) {
            foreach (['it' => $page['it'], 'en' => $en] as $locale => $slug) {
                $other = $locale === 'it' ? 'en' : 'it';
                // La lingua segue l'indirizzo, qualunque sia il browser.
                $html = $this->withHeader('Accept-Language', $other)->get('/'.$slug)->assertOk()
                    ->assertSee('<html lang="'.$locale.'"', false)
                    ->assertSee('<link rel="canonical" href="'.url($slug).'">', false)
                    ->assertSee('<link rel="alternate" hreflang="it" href="'.url($page['it']).'">', false)
                    ->assertSee('<link rel="alternate" hreflang="en" href="'.url($en).'">', false)
                    ->assertSee('<link rel="alternate" hreflang="x-default" href="'.url($en).'">', false)
                    ->assertSee('href="'.url($other === 'en' ? $en : $page['it']).'?lang='.$other.'"', false)
                    ->getContent();
                // Gli altri link alle guide restano nella stessa lingua.
                $visible = preg_replace(['#<script\b.*?</script>#s', '#<nav data-lang-switch.*?</nav>#s', '#<link rel="alternate".*?>#'], '', $html);
                foreach (array_keys(config($locale === 'it' ? 'seo.pages_en' : 'seo.pages')) as $foreign) {
                    $this->assertStringNotContainsString('href="'.url($foreign).'"', $visible, $slug);
                }
            }
        }
        $this->get('/swisstransfer-alternative?lang=en')->assertCookie('locale', 'en', false);
    }

    public function test_footer_lists_guides_in_the_page_language(): void
    {
        $this->withHeader('Accept-Language', 'en')->get('/')->assertSee(url('send-large-files-free'), false)->assertDontSee(url('inviare-file-grandi-gratis'), false);
        $this->withHeader('Accept-Language', 'it')->get('/')->assertSee(url('inviare-file-grandi-gratis'), false)->assertDontSee(url('send-large-files-free'), false);
    }
}

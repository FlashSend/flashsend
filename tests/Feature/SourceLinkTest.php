<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Link al codice sorgente pubblico in Sicurezza e "Il progetto". */
class SourceLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_link_al_codice_in_italiano_e_inglese(): void
    {
        config(['filedrop.source_url' => 'https://example.test/codice']);

        foreach (['/sicurezza' => 'GitHub', '/progetto' => 'open source, con licenza AGPL-3.0'] as $url => $text) {
            $this->get($url)->assertOk()->assertSee('href="https://example.test/codice"', false)->assertSee('AGPL-3.0')->assertSee($text);
        }
        foreach (['/sicurezza' => 'on GitHub', '/progetto' => 'open source, under the AGPL-3.0 licence'] as $url => $text) {
            $this->get($url.'?lang=en')->assertOk()->assertSee('href="https://example.test/codice"', false)->assertSee($text);
        }
    }

    public function test_icona_nella_navbar_e_link_nel_footer_di_ogni_pagina(): void
    {
        config(['filedrop.source_url' => 'https://example.test/codice']);
        foreach (['it' => 'Codice su GitHub', 'en' => 'Code on GitHub'] as $locale => $label) {
            foreach (['/', '/privacy', '/termini', '/richiedi'] as $path) {
                $html = $this->get($path.'?lang='.$locale)->assertOk()->getContent();
                $this->assertSame(2, substr_count($html, 'href="https://example.test/codice" target="_blank" rel="noopener noreferrer"'), $path);
                $this->assertStringContainsString('aria-label="'.$label.'"', $html);
                $this->assertStringContainsString('</svg>'.$label.'</a>', preg_replace('/>\s+/', '>', $html));
            }
            $this->get('/privacy?lang='.$locale)->assertSee('github-general-privacy-statement');
        }
    }

    public function test_senza_indirizzo_non_si_parla_di_codice_pubblico(): void
    {
        config(['filedrop.source_url' => null]);

        foreach (['/?lang=it', '/privacy', '/sicurezza', '/progetto', '/sicurezza?lang=en', '/progetto?lang=en'] as $url) {
            $html = $this->get($url)->assertOk()->assertDontSee('AGPL')->getContent();
            // Il JSON delle traduzioni contiene sempre la voce "Codice su GitHub"
            $this->assertStringNotContainsString('GitHub', preg_replace('#<script[^>]*application/json.*?</script>#s', '', $html));
        }
    }
}

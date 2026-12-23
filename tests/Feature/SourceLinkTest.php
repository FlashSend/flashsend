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

    public function test_senza_indirizzo_non_si_parla_di_codice_pubblico(): void
    {
        config(['filedrop.source_url' => null]);

        foreach (['/sicurezza', '/progetto', '/sicurezza?lang=en', '/progetto?lang=en'] as $url) {
            $this->get($url)->assertOk()->assertDontSee('AGPL')->assertDontSee('GitHub');
        }
    }
}

<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PositioningTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_shows_the_three_reasons_before_the_form(): void
    {
        foreach (['it' => ['Niente email', 'Cifratura end-to-end', 'Spariscono da soli', 'Dopo 1-30 giorni, scegli tu'], 'en' => ['No email needed', 'End-to-end encrypted', 'Self-deleting', 'You pick: 1 to 30 days']] as $locale => $reasons) {
            $this->withHeader('Accept-Language', $locale)->get('/')->assertOk()
                ->assertSeeInOrder([...$reasons, '<form'], false);
        }
    }

    public function test_switch_links_home_and_file_requests(): void
    {
        foreach (['it' => 'requests.create', 'en' => 'requests.create.en'] as $locale => $route) {
            $this->withHeader('Accept-Language', $locale);
            foreach (['home' => '/', $route => route($route)] as $current => $path) {
                $html = $this->get($path)->assertOk()->getContent();
                preg_match('/<nav data-mode-switch.*?<\/nav>/s', $html, $m);
                $this->assertStringContainsString('href="'.route('home').'"', $m[0]);
                $this->assertStringContainsString('href="'.route($route).'"', $m[0]);
                $this->assertStringContainsString('href="'.route($current).'"  aria-current="page"', $m[0]);
                $this->assertSame(1, substr_count($m[0], 'aria-current="page"'));
            }
        }
    }

    public function test_swisstransfer_comparison_states_both_sides_and_its_sources(): void
    {
        $this->get('/alternativa-swisstransfer')->assertOk()
            ->assertSee('50 GB')->assertSee('Da 1 a 30 giorni')
            ->assertSee('Quando scegliere SwissTransfer')
            ->assertSee('https://www.swisstransfer.com/it')->assertSee('faq/2557')
            ->assertSee('registro di sicurezza');
    }
}

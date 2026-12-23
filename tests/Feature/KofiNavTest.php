<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KofiNavTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'https://ko-fi.com/esempio';

    public function test_plain_link_in_the_navbar_of_every_page(): void
    {
        config(['filedrop.donate_url' => self::URL]);
        foreach (['it' => 'Supporta il progetto', 'en' => 'Support the project'] as $locale => $label) {
            $this->withHeader('Accept-Language', $locale);
            foreach (['/', '/privacy', '/sicurezza', '/richiedi'] as $path) {
                $html = $this->get($path)->assertOk()->getContent();
                $this->assertSame(1, substr_count($html, 'data-kofi-nav href="'.self::URL.'" target="_blank" rel="noopener noreferrer"'), $path);
                $this->assertDoesNotMatchRegularExpression('/<(script|iframe|img)[^>]+ko-fi/i', $html);
            }
            $this->get('/')->assertSee('aria-label="'.$label.'"', false);
            $this->get('/privacy')->assertSee('https://more.ko-fi.com/privacy');
        }
    }

    public function test_hidden_when_not_configured(): void
    {
        config(['filedrop.donate_url' => null]);
        $this->get('/')->assertOk()->assertDontSee('data-kofi-nav', false);
        $this->get('/privacy')->assertOk()->assertDontSee('ko-fi.com');
    }
}

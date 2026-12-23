<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TelegramLinkTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'https://t.me/+esempio';

    public function test_icon_in_navbar_and_link_in_footer(): void
    {
        config(['filedrop.telegram_url' => self::URL]);
        foreach (['it' => 'Entra nel gruppo Telegram', 'en' => 'Join the Telegram group'] as $locale => $label) {
            $this->withHeader('Accept-Language', $locale);
            $html = $this->get('/')->assertOk()->assertSee($label)->getContent();
            $this->assertSame(2, substr_count($html, 'href="'.self::URL.'" target="_blank" rel="noopener noreferrer"'));
            $this->assertStringContainsString('data-telegram-nav href="'.self::URL.'"', $html);
            $this->assertStringContainsString('aria-label="'.$label.'"', $html);
            $this->get('/termini')->assertOk()->assertSee('href="'.self::URL.'"', false);
            $this->get('/privacy')->assertOk()->assertSee('https://telegram.org/privacy');
        }
    }

    public function test_hidden_when_not_configured(): void
    {
        config(['filedrop.telegram_url' => '']);
        $this->get('/')->assertOk()->assertDontSee('href="https://t.me', false)->assertDontSee('data-telegram-nav', false);
        $this->get('/privacy')->assertOk()->assertDontSee('telegram.org');
    }
}

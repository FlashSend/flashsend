<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LogoTest extends TestCase
{
    use RefreshDatabase;

    public function test_logo_and_tab_icon_on_public_and_admin_pages(): void
    {
        config(['admin.password_hash' => password_hash('Segreta-Lunga-123', PASSWORD_BCRYPT, ['cost' => 4])]);
        foreach (['/', '/privacy', '/richiedi', '/crittografia-end-to-end', '/'.config('admin.path').'/login'] as $page) {
            $html = $this->get($page)->assertOk()->getContent();
            foreach (['rel="icon"', 'rel="apple-touch-icon"'] as $tag) {
                $this->assertStringContainsString($tag, $html, $page);
            }
            preg_match_all('#(?:href|src)="[^"]*?/((?:img/[^"?]+|favicon\.ico))\?v=(\d+)"#', $html, $files);
            $this->assertContains('img/simbolo.svg', $files[1], $page);
            foreach ($files[1] as $i => $file) {
                $this->assertGreaterThan(0, filesize(public_path($file)));
                $this->assertNotSame('0', $files[2][$i]);
            }
        }
        $this->get('/')->assertSee('<img src="'.asset('img/simbolo.svg'), false);
    }
}

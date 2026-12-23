<?php

namespace Tests\Feature;

use App\Models\Transfer;
use App\Services\SiteStats;
use App\Services\StorageBrake;
use App\Support\Size;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Viste che reggono valori imprevisti, testi che seguono la configurazione, query della panoramica. */
class ViewsHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function transfer(string $status, int $size): Transfer
    {
        $t = new Transfer;
        $t->forceFill(['object_key' => 'transfers/7d/'.uniqid(), 'size_bytes' => $size, 'is_encrypted' => true, 'chunk_size_bytes' => 1000, 'parts_count' => 1, 'encrypted_meta' => 'AbC',
            'upload_token_hash' => str_repeat('a', 64), 'status' => $status, 'expires_at' => now()->addDays(7)])->save();

        return $t;
    }

    public function test_overview_passes_the_uploading_bytes_to_the_brake(): void
    {
        config(['filedrop.long_expiry_max_stored_bytes' => 1500]);
        $this->transfer(Transfer::STATUS_UPLOADING, 2000);
        $separate = fn () => collect(DB::getQueryLog())->filter(fn ($q) => preg_match('/^select sum\("size_bytes"\)/i', $q['query']))->count();

        DB::enableQueryLog();
        $this->assertTrue(app(StorageBrake::class)->active());
        $this->assertSame(1, $separate(), 'da solo il freno conta gli upload in corso');

        DB::flushQueryLog();
        $o = app(SiteStats::class)->overview();
        $this->assertSame(0, $separate());
        $this->assertSame([true, 2000], [$o['storage_brake'], $o['uploading_bytes']]);

        // Zero è un totale valido, non "da calcolare".
        $this->assertFalse(app(StorageBrake::class)->active(storedBytes: 0, uploadingBytes: 0));
    }

    public function test_audit_page_shows_an_unexpected_outcome(): void
    {
        config(['admin.username' => 'titolare', 'admin.password_hash' => password_hash('Segreta-Lunga-123', PASSWORD_BCRYPT, ['cost' => 4]), 'admin.totp_secret' => '', 'admin.require_totp' => false]);
        $base = '/'.config('admin.path');
        $this->post($base.'/login', ['username' => 'titolare', 'password' => 'Segreta-Lunga-123'])->assertRedirect($base);
        DB::table('admin_audit_log')->update(['outcome' => 'inatteso']);
        $this->get($base.'/registro')->assertOk()->assertSee('inatteso');
    }

    public function test_badge_falls_back_to_a_known_color(): void
    {
        $this->assertStringContainsString('bg-slate-500/20', Blade::render('<x-admin-badge color="fucsia">x</x-admin-badge>'));
    }

    public function test_robots_leaves_out_private_pages(): void
    {
        $lines = file(public_path('robots.txt'), FILE_IGNORE_NEW_LINES);
        foreach (['/api/', '/t/', '/r/', '/ricevuta/'] as $path) {
            $this->assertContains('Disallow: '.$path, $lines);
        }
    }

    public function test_upload_pages_show_the_limit_without_useless_decimals(): void
    {
        config(['filedrop.max_size_bytes' => 30 * 1024 ** 3]);
        $this->get('/')->assertOk()->assertSee('Fino a 30 GB, anche più file')->assertSee('fino a 30 GB in totale');
        config(['filedrop.max_size_bytes' => (int) (1.5 * 1024 ** 3)]);
        $this->withHeader('Accept-Language', 'en')->get('/')->assertOk()->assertSee('1.5 GB')->assertDontSee('30.0 GB');
        $this->assertSame('500 MB', Size::label(500 * 1024 ** 2));
    }

    public function test_security_and_receipt_follow_the_configuration(): void
    {
        config(['admin.security_log_days' => 17, 'filedrop.chunk_size_bytes' => 24 * 1048576]);
        $t = $this->transfer(Transfer::STATUS_READY, 1000);

        foreach (['it' => ['di norma dopo 17 giorni', 'a blocchi da 24 MB'], 'en' => ['normally deleted after 17 days', 'in 24 MB blocks']] as $locale => [$days, $blocks]) {
            $this->withHeader('Accept-Language', $locale);
            $this->get(route('security'))->assertOk()->assertSee($days)->assertSee($blocks);
            $this->get(route('transfers.receipt', $t))->assertOk()->assertSee($days);
        }
    }
}

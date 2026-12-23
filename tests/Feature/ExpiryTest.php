<?php

namespace Tests\Feature;

use App\Models\FileRequest;
use App\Models\Transfer;
use App\Services\R2Multipart;
use App\Support\SeoGuides;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

require_once __DIR__.'/TransferFlowTest.php';

/** Scadenze da 1 a 30 giorni. */
class ExpiryTest extends TestCase
{
    use RefreshDatabase;

    private FakeR2Multipart $r2;

    protected function setUp(): void
    {
        parent::setUp();
        config(['filedrop.chunk_size_bytes' => 5 * 1024 * 1024, 'services.turnstile.site_key' => null, 'services.turnstile.secret_key' => null]);
        $this->r2 = new FakeR2Multipart;
        $this->app->instance(R2Multipart::class, $this->r2);
    }

    private function upload(array $extra): Transfer
    {
        $i = $this->postJson('/api/transfers/multipart/init', $extra + ['size_bytes' => 12 * 1024 * 1024, 'encrypted_meta' => 'AbC'])->assertCreated()->json();
        $this->postJson("/api/transfers/{$i['uuid']}/multipart/complete", ['upload_token' => $i['upload_token'], 'parts' => array_map(fn ($n) => ['PartNumber' => $n, 'ETag' => "e{$n}"], [1, 2, 3])])->assertOk();

        return Transfer::findOrFail($i['uuid']);
    }

    public function test_each_expiry_has_its_own_prefix_and_lives_as_long_as_chosen(): void
    {
        $this->assertSame([1, 3, 7, 15, 30], config('filedrop.expiry_days'));
        $this->assertSame(3, config('filedrop.default_expiry_days'));

        foreach ([1, 3, 7, 15, 30] as $days) {
            $this->freezeSecond();
            $t = $this->upload(['expiry_days' => $days]);
            $this->assertSame("transfers/{$days}d/{$t->uuid}/payload.enc", $t->object_key);
            $this->assertEquals(now()->addDays($days), $t->expires_at);

            // Un'ora prima della scadenza si scarica ancora e la pulizia non lo tocca.
            $this->travel($days * 24 - 1)->hours();
            $this->artisan('app:prune-transfers')->assertSuccessful();
            $this->postJson("/t/{$t->uuid}/download")->assertOk();

            $this->travel(2)->hours();
            $this->postJson("/t/{$t->uuid}/download")->assertStatus(410);
            $this->artisan('app:prune-transfers')->assertSuccessful();
            $this->assertNull(Transfer::find($t->uuid));
            $this->assertArrayNotHasKey($t->object_key, $this->r2->objects);
            $this->travelBack();
        }

        foreach ([0, 2, 14, 31] as $days) {
            $this->postJson('/api/transfers/multipart/init', ['size_bytes' => 10, 'encrypted_meta' => 'x', 'expiry_days' => $days])->assertUnprocessable();
        }
    }

    public function test_file_requests_keep_three_days_and_disappear_a_few_days_after_expiring(): void
    {
        $r = $this->postJson('/api/requests', ['encrypted_meta' => 'TiTolo_-', 'expiry_days' => 7])->assertCreated()->json();
        $t = $this->upload(['request_uuid' => $r['uuid'], 'wrapped_key' => 'WrApPeD', 'expiry_days' => 30]);
        $this->assertStringStartsWith('transfers/3d/', $t->object_key);

        $this->travel(10)->days(); // un file arrivato l'ultimo giorno sarebbe ancora nella casella
        $this->artisan('app:prune-transfers')->assertSuccessful();
        $this->assertNotNull(FileRequest::find($r['uuid']));
        $this->travel(2)->days();
        $this->artisan('app:prune-transfers')->assertSuccessful();
        $this->assertNull(FileRequest::find($r['uuid']));
    }

    public function test_storage_brake_leaves_only_short_expiries_until_space_frees_up(): void
    {
        $this->assertSame(2 * 1024 ** 4, config('filedrop.long_expiry_max_stored_bytes'));
        config(['filedrop.long_expiry_max_stored_bytes' => 30 * 1024 * 1024]);
        $init = fn (int $days) => $this->postJson('/api/transfers/multipart/init', ['size_bytes' => 12 * 1024 * 1024, 'encrypted_meta' => 'AbC', 'expiry_days' => $days]);

        $first = $this->upload(['expiry_days' => 30]);
        $init(7)->assertCreated(); // 24 MB su 30, compreso quello ancora in corso

        // Il terzo supererebbe il limite: scadenze lunghe rifiutate senza consumare la quota, brevi accettate.
        $quota = \Illuminate\Support\Facades\DB::table('upload_quotas')->get()->toJson();
        foreach ([7, 15, 30] as $days) {
            $init($days)->assertUnprocessable()->assertJsonValidationErrors(['expiry_days' => '1 o 3 giorni']);
        }
        $this->assertSame($quota, \Illuminate\Support\Facades\DB::table('upload_quotas')->get()->toJson());
        $this->get('/?lang=it')->assertOk()->assertDontSee('quasi pieno');
        $init(3)->assertCreated();
        $init(1)->assertCreated();

        $this->get('/?lang=it')->assertOk()->assertSee('quasi pieno')->assertSee('expiryOptions\u0022:[1,3],', false);
        $this->get('/?lang=en')->assertOk()->assertSee('an expiry of 1 or 3 days');
        $this->postJson("/t/{$first->uuid}/download")->assertOk(); // i link già creati non cambiano

        Transfer::query()->delete();
        $init(30)->assertCreated();
        $this->get('/?lang=it')->assertDontSee('quasi pieno');

        config(['filedrop.long_expiry_max_stored_bytes' => 0]);
        $init(30)->assertCreated();
        $init(30)->assertCreated();
        $this->get('/termini?lang=it')->assertOk()->assertDontSee('scadenze più brevi');
    }

    public function test_storage_brake_is_in_the_terms(): void
    {
        $this->get('/termini?lang=it')->assertSee('superano 2 TB in tutto')->assertSee('(1 o 3 giorni)');
        $this->get('/termini?lang=en')->assertSee('exceed 2 TB in total')->assertSee('(1 or 3 days)');
    }

    public function test_public_pages_say_one_to_thirty_days(): void
    {
        $urls = ['/?lang=it', '/?lang=en', '/termini?lang=it', '/termini?lang=en', '/privacy?lang=it', '/privacy?lang=en'];
        foreach (SeoGuides::LOCALES as $locale) {
            foreach (array_keys(SeoGuides::pages($locale)) as $slug) {
                $urls[] = SeoGuides::url($slug, $locale);
            }
        }
        foreach ($urls as $url) {
            $html = str_replace(['(1 o 3 giorni)', '(1 or 3 days)'], '', $this->get($url)->assertOk()->getContent()); // il freno, nei Termini
            $this->assertDoesNotMatchRegularExpression('/1 o 3 giorni|1 or 3 days|giorno oppure 3|1 day or 3/', $html, $url);
            $this->assertMatchesRegularExpression('/1-30 giorni|1 a 30 giorni|1 to 30 days/', $html, $url);
        }
    }
}

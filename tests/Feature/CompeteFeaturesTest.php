<?php

namespace Tests\Feature;

use App\Models\Feedback;
use App\Models\FileRequest;
use App\Models\Transfer;
use App\Services\R2Multipart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

require_once __DIR__.'/TransferFlowTest.php';

/** Richieste di file, ricevute, autodistruzione, feedback, pagine nuove. */
class CompeteFeaturesTest extends TestCase
{
    use RefreshDatabase;

    private FakeR2Multipart $r2;

    protected function setUp(): void
    {
        parent::setUp();
        config(['filedrop.chunk_size_bytes' => 5 * 1024 * 1024]);
        $this->r2 = new FakeR2Multipart;
        $this->app->instance(R2Multipart::class, $this->r2);
    }

    private function upload(array $overrides = []): array
    {
        $init = $this->postJson('/api/transfers/multipart/init', array_merge([
            'size_bytes' => 6 * 1024 * 1024,
            'encrypted_meta' => 'AbC-_123',
            'expiry_days' => 3,
        ], $overrides))->assertCreated()->json();

        $this->postJson("/api/transfers/{$init['uuid']}/multipart/complete", [
            'upload_token' => $init['upload_token'],
            'parts' => [['PartNumber' => 1, 'ETag' => '"a"'], ['PartNumber' => 2, 'ETag' => '"b"']],
        ])->assertOk();

        return $init;
    }

    private function createRequest(): array
    {
        return $this->postJson('/api/requests', ['encrypted_meta' => 'TiTolo_-', 'expiry_days' => 7])->assertCreated()->json();
    }

    public function test_long_encrypted_meta_for_bundles_is_accepted(): void
    {
        $this->upload(['encrypted_meta' => str_repeat('a', 200000)]);
        $this->postJson('/api/transfers/multipart/init', ['size_bytes' => 10, 'encrypted_meta' => str_repeat('a', 500000)])
            ->assertStatus(422);
    }

    public function test_file_request_flow(): void
    {
        $req = $this->createRequest();
        $this->assertStringContainsString('/r/'.$req['uuid'], $req['upload_url']);
        $this->assertDatabaseHas('file_requests', ['uuid' => $req['uuid'], 'owner_token_hash' => hash('sha256', $req['owner_token'])]);

        $this->get('/r/'.$req['uuid'])->assertOk()->assertSee('requestUpload', false)->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/r/'.$req['uuid'].'/casella')->assertOk();

        // Caricamento con chiave avvolta; password e limite vengono ignorati.
        $init = $this->upload(['request_uuid' => $req['uuid'], 'wrapped_key' => 'WrApPeD_key-1', 'password' => 'segreta123', 'max_downloads' => 1]);
        $t = Transfer::find($init['uuid']);
        $this->assertSame($req['uuid'], $t->request_uuid);
        $this->assertNull($t->password_hash);
        $this->assertNull($t->max_downloads);

        // wrapped_key senza request_uuid (e viceversa) non va.
        $this->postJson('/api/transfers/multipart/init', ['size_bytes' => 10, 'encrypted_meta' => 'a', 'wrapped_key' => 'x'])->assertStatus(422);

        // Casella: solo con il token giusto.
        $this->postJson("/api/requests/{$req['uuid']}/inbox", ['owner_token' => 'sbagliato'])->assertNotFound();
        $inbox = $this->postJson("/api/requests/{$req['uuid']}/inbox", ['owner_token' => $req['owner_token']])->assertOk()->json();
        $this->assertTrue($inbox['open']);
        $this->assertCount(1, $inbox['files']);
        $this->assertSame('WrApPeD_key-1', $inbox['files'][0]['wrapped_key']);
        $this->assertSame(1, $inbox['uploads_count']);
        $this->assertArrayNotHasKey('object_key', $inbox['files'][0]);

        // Chiusa: niente più caricamenti.
        $this->postJson("/api/requests/{$req['uuid']}/close", ['owner_token' => $req['owner_token']])->assertOk();
        $this->postJson('/api/transfers/multipart/init', ['size_bytes' => 10, 'encrypted_meta' => 'a', 'request_uuid' => $req['uuid'], 'wrapped_key' => 'x'])
            ->assertStatus(422)->assertJsonValidationErrors('request_uuid');
        $this->get('/r/'.$req['uuid'])->assertStatus(410);
    }

    public function test_request_max_uploads(): void
    {
        config(['filedrop.request_max_uploads' => 1]);
        $req = $this->createRequest();
        $this->upload(['request_uuid' => $req['uuid'], 'wrapped_key' => 'k']);
        $this->postJson('/api/transfers/multipart/init', ['size_bytes' => 10, 'encrypted_meta' => 'a', 'request_uuid' => $req['uuid'], 'wrapped_key' => 'k'])
            ->assertStatus(422);
    }

    public function test_receipt_and_delete(): void
    {
        $init = $this->upload(['max_downloads' => 2]);
        $uuid = $init['uuid'];

        $this->postJson("/api/transfers/{$uuid}/status", ['upload_token' => 'no'])->assertNotFound();
        $s = $this->postJson("/api/transfers/{$uuid}/status", ['upload_token' => $init['upload_token']])->assertOk()->json();
        $this->assertSame(0, $s['download_count']);
        $this->assertNull($s['first_downloaded_at']);
        $this->assertSame('active', $s['state']);

        $this->postJson("/t/{$uuid}/download")->assertOk();
        $this->travel(5)->minutes();
        $this->postJson("/t/{$uuid}/download")->assertOk();

        $s = $this->postJson("/api/transfers/{$uuid}/status", ['upload_token' => $init['upload_token']])->json();
        $this->assertSame(2, $s['download_count']);
        $this->assertSame('used_up', $s['state']);
        $this->assertNotSame($s['first_downloaded_at'], $s['last_downloaded_at']);

        $this->get("/ricevuta/{$uuid}")->assertOk()->assertSee('Ricevuta di download');

        $this->postJson("/api/transfers/{$uuid}/delete", ['upload_token' => $init['upload_token']])->assertOk();
        $this->assertNull(Transfer::find($uuid));
        $this->get("/t/{$uuid}")->assertNotFound();
    }

    public function test_self_destruct_prunes_object_after_grace(): void
    {
        $init = $this->upload(['max_downloads' => 1]);
        $key = Transfer::find($init['uuid'])->object_key;
        $this->postJson("/t/{$init['uuid']}/download")->assertOk();
        $this->postJson("/t/{$init['uuid']}/download")->assertStatus(410);

        $this->artisan('app:prune-transfers')->assertSuccessful();
        $this->assertNotNull(Transfer::find($init['uuid']), 'resta durante il periodo di grazia');

        $this->travel(7)->hours();
        $this->artisan('app:prune-transfers')->assertSuccessful();
        $this->assertNull(Transfer::find($init['uuid']));
        $this->assertArrayNotHasKey($key, $this->r2->objects);
        $this->assertSame(0, $this->earlyDeletes(), 'non è un\'eliminazione del mittente');

        $init = $this->upload(['max_downloads' => 2]);
        $this->postJson("/api/transfers/{$init['uuid']}/delete", ['upload_token' => $init['upload_token']])->assertOk();
        $this->assertSame(1, $this->earlyDeletes());
    }

    private function earlyDeletes(): int
    {
        // Il test può passare la mezzanotte.
        return array_sum(array_map(fn ($at) => (int) \Illuminate\Support\Facades\Cache::get('stats:'.\App\Services\SiteStats::day($at).':early_deletes'), [now(), now()->subDay()]));
    }

    public function test_feedback_is_stored_without_ip(): void
    {
        $this->postJson('/api/feedback', ['positive' => true, 'comment' => '  ottimo  '])->assertCreated();
        $this->postJson('/api/feedback', ['positive' => false])->assertCreated();
        $this->postJson('/api/feedback', ['comment' => 'x'])->assertStatus(422);

        $this->assertSame(2, Feedback::count());
        $this->assertSame('ottimo', Feedback::where('positive', true)->first()->comment);
        $this->assertSame(['id', 'positive', 'comment', 'context', 'created_at', 'updated_at', 'handled_at'], array_keys(Feedback::first()->getAttributes()));

        $this->artisan('app:feedback')->expectsOutputToContain('2 feedback, 1 👍 e 1 👎')->assertSuccessful();
    }

    public function test_pages_render(): void
    {
        config(['filedrop.donate_url' => null]);
        $this->get('/')->assertOk()->assertSee('js/bundle.js')->assertSee('I tuoi invii recenti')->assertSee('Autodistruzione')->assertDontSee('ko-fi.com', false);
        config(['filedrop.donate_url' => 'https://ko-fi.com/esempio']);
        $this->get('/')->assertSee('ko-fi.com', false);

        $this->get('/richiedi')->assertOk()->assertSee('Chiedi un file a chiunque');
        $this->get('/sicurezza')->assertOk()->assertSee('SHA-256')->assertSee(hash_file('sha256', public_path('js/filedrop-crypto.js')));

        $init = $this->upload(['max_downloads' => 1]);
        $this->get('/t/'.$init['uuid'])->assertOk()->assertSee('uso singolo')->assertSee('js/bundle.js');
    }

    public function test_prune_old_requests(): void
    {
        $req = $this->createRequest();
        $this->travel(12)->days();
        $this->artisan('app:prune-transfers')->assertSuccessful();
        $this->assertNull(FileRequest::find($req['uuid']));
    }
}

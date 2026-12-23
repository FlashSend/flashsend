<?php

namespace Tests\Feature;

use App\Models\Transfer;
use App\Services\R2Multipart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

require_once __DIR__.'/TransferFlowTest.php';

/** Percentuale degli upload in corso nell'admin: letta da R2 solo con "Aggiorna". */
class UploadProgressTest extends TestCase
{
    use RefreshDatabase;

    private FakeR2Multipart $r2;

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();
        config(['filedrop.chunk_size_bytes' => 5 * 1024 * 1024, 'services.turnstile.site_key' => null, 'services.turnstile.secret_key' => null,
            'admin.username' => 'titolare', 'admin.password_hash' => password_hash('Segreta-Lunga-123', PASSWORD_BCRYPT, ['cost' => 4]),
            'admin.totp_secret' => '', 'admin.require_totp' => false]);
        $this->r2 = new class extends FakeR2Multipart
        {
            public int $listCalls = 0;

            public function listParts(string $key, string $uploadId): array
            {
                $this->listCalls++;

                return parent::listParts($key, $uploadId);
            }
        };
        $this->app->instance(R2Multipart::class, $this->r2);
        $this->base = '/'.config('admin.path');
        $this->post($this->base.'/login', ['username' => 'titolare', 'password' => 'Segreta-Lunga-123'])->assertRedirect($this->base);
    }

    private function uploading(): Transfer
    {
        $i = $this->postJson('/api/transfers/multipart/init', ['size_bytes' => 20 * 1024 * 1024, 'encrypted_meta' => 'AbC', 'expiry_days' => 1])->assertCreated()->json();

        return Transfer::findOrFail($i['uuid']);
    }

    public function test_reads_r2_only_on_button_and_marks_stalled_uploads(): void
    {
        $t = $this->uploading();
        $show = $this->base.'/link/'.$t->uuid;

        $this->get($show)->assertOk()->assertSee('Percentuale non ancora letta')->assertSee('Aggiorna');
        $this->get($this->base.'/link?filtro=in-corso')->assertOk()->assertSee('Percentuale non ancora letta');
        $this->assertSame(0, $this->r2->listCalls);

        $recent = now()->subMinutes(2)->getTimestamp();
        $this->r2->partList[$t->r2_upload_id] = [
            ['PartNumber' => 1, 'ETag' => 'a', 'Size' => 5 * 1024 * 1024, 'Modified' => $recent - 60],
            ['PartNumber' => 2, 'ETag' => 'b', 'Size' => 5 * 1024 * 1024, 'Modified' => $recent],
        ];
        $this->from($show)->post($show.'/avanzamento')->assertRedirect($show);
        $this->assertSame(1, $this->r2->listCalls);
        $this->get($show)->assertOk()->assertSee('50%')->assertDontSee('Fermo dalle');
        $this->assertSame(1, $this->r2->listCalls); // aprire la pagina non rilegge

        $this->r2->partList[$t->r2_upload_id][1]['Modified'] = now()->subMinutes(30)->getTimestamp();
        $this->r2->partList[$t->r2_upload_id][0]['Modified'] = now()->subMinutes(31)->getTimestamp();
        $this->post($show.'/avanzamento');
        $this->get($show)->assertSee('Fermo dalle');
    }

    public function test_only_for_uploads_in_progress_and_survives_r2_errors(): void
    {
        $t = $this->uploading();
        $this->r2 = new class extends FakeR2Multipart
        {
            public function listParts(string $key, string $uploadId): array
            {
                throw new \RuntimeException('down');
            }
        };
        $this->app->instance(R2Multipart::class, $this->r2);
        $show = $this->base.'/link/'.$t->uuid;
        $this->from($show)->post($show.'/avanzamento')->assertRedirect($show)->assertSessionHasErrors('progress');

        $t->update(['status' => Transfer::STATUS_READY]);
        $this->post($show.'/avanzamento')->assertNotFound();
        $this->get($show)->assertOk()->assertDontSee('Avanzamento dell\'upload');
    }
}

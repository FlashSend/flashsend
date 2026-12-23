<?php

namespace Tests\Feature;

use App\Models\Transfer;
use App\Services\R2Multipart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * R2 finto in memoria: registra le chiamate multipart senza rete.
 */
class FakeR2Multipart extends R2Multipart
{
    public array $uploads = [];   // uploadId => key
    public array $objects = [];   // key => size
    public array $aborted = [];
    public ?int $forceSize = null;

    public function create(string $key): string
    {
        $id = 'up-'.count($this->uploads);
        $this->uploads[$id] = $key;

        return $id;
    }

    public array $lengths = [];   // partNumber => Content-Length firmato

    public function presignPart(string $key, string $uploadId, int $partNumber, int $ttlMinutes, ?int $contentLength = null): string
    {
        $this->lengths[$partNumber] = $contentLength;

        return "https://r2.test/{$key}?uploadId={$uploadId}&partNumber={$partNumber}";
    }

    public function complete(string $key, string $uploadId, array $parts): void
    {
        $t = Transfer::where('object_key', $key)->firstOrFail();
        $this->objects[$key] = $this->forceSize ?? $t->encryptedSizeBytes();
        unset($this->uploads[$uploadId]);
    }

    public function abort(string $key, string $uploadId): void
    {
        $this->aborted[] = $uploadId;
        unset($this->uploads[$uploadId]);
    }

    public function size(string $key): ?int
    {
        return $this->objects[$key] ?? null;
    }

    public array $partBytes = [];   // uploadId => byte caricati (ListParts)

    public function uploadedBytes(string $key, string $uploadId): int
    {
        return $this->partBytes[$uploadId] ?? 0;
    }

    public array $partList = [];   // uploadId => parti su R2 (ListParts)

    public function listParts(string $key, string $uploadId): array
    {
        return $this->partList[$uploadId] ?? [];
    }

    public array $listing = [];   // prefisso => oggetti

    public array $openUploads = [];

    public function listObjects(string $prefix): \Generator
    {
        yield $this->listing[$prefix] ?? [];
    }

    public function listMultipartUploads(string $prefix): \Generator
    {
        yield $this->openUploads;
    }

    public bool $copyFails = false;

    public function copy(string $from, string $to, int $size, int $partSize = 268435456): void
    {
        if ($this->copyFails) {
            throw new \RuntimeException('R2 non risponde');
        }
        $this->objects[$to] = $this->objects[$from];
    }

    public function delete(string $key): void
    {
        unset($this->objects[$key]);
    }

    public function presignGet(string $key, int $ttlMinutes, array $options = []): string
    {
        return "https://r2.test/{$key}?get=1";
    }
}

class TransferFlowTest extends TestCase
{
    use RefreshDatabase;

    private FakeR2Multipart $r2;

    protected function setUp(): void
    {
        parent::setUp();
        config(['filedrop.chunk_size_bytes' => 5 * 1024 * 1024, 'filedrop.max_size_bytes' => 32212254400]);
        $this->r2 = new FakeR2Multipart;
        $this->app->instance(R2Multipart::class, $this->r2);
    }

    private function init(array $overrides = []): array
    {
        return $this->postJson('/api/transfers/multipart/init', array_merge([
            'size_bytes' => 12 * 1024 * 1024,       // 3 parti da 5 MiB
            'encrypted_meta' => 'AbC-_123',
            'expiry_days' => 3,
        ], $overrides))->assertCreated()->json();
    }

    private function parts(int $n): array
    {
        return array_map(fn ($i) => ['PartNumber' => $i, 'ETag' => "\"etag{$i}\""], range(1, $n));
    }

    public function test_full_encrypted_flow(): void
    {
        $i = $this->init();
        $this->assertSame(3, $i['parts_count']);
        $t = Transfer::findOrFail($i['uuid']);
        $this->assertSame('uploading', $t->status);
        $this->assertTrue($t->is_encrypted);
        $this->assertNull($t->original_name);
        $this->assertSame("transfers/3d/{$i['uuid']}/payload.enc", $t->object_key);

        $this->get("/t/{$i['uuid']}")->assertNotFound();

        $tok = ['upload_token' => $i['upload_token']];
        $this->postJson("/api/transfers/{$i['uuid']}/multipart/presign-part", $tok + ['part_number' => 2])
            ->assertOk()->assertJsonPath('part_number', 2);
        $this->postJson("/api/transfers/{$i['uuid']}/multipart/presign-part", $tok + ['part_number' => 4])->assertUnprocessable();
        $this->postJson("/api/transfers/{$i['uuid']}/multipart/presign-part", ['upload_token' => 'x', 'part_number' => 1])->assertForbidden();
        $this->postJson("/api/transfers/{$i['uuid']}/multipart/presign-part", $tok + ['part_numbers' => [1, 2, 3]])
            ->assertOk()->assertJsonCount(3, 'urls');

        // Parti mancanti o duplicate → 422
        $this->postJson("/api/transfers/{$i['uuid']}/multipart/complete", $tok + ['parts' => $this->parts(2)])->assertUnprocessable();
        $dup = $this->parts(3); $dup[2]['PartNumber'] = 2;
        $this->postJson("/api/transfers/{$i['uuid']}/multipart/complete", $tok + ['parts' => $dup])->assertUnprocessable();

        $this->postJson("/api/transfers/{$i['uuid']}/multipart/complete", $tok + ['parts' => array_reverse($this->parts(3))])
            ->assertOk()
            ->assertJsonPath('share_url', url("/t/{$i['uuid']}"));

        $t->refresh();
        $this->assertSame('ready', $t->status);
        $this->assertNull($t->r2_upload_id);
        $this->assertSame(12 * 1024 * 1024 + 3 * 28, $t->encryptedSizeBytes());

        // Dopo il complete gli endpoint multipart non sono più usabili.
        $this->postJson("/api/transfers/{$i['uuid']}/multipart/abort", $tok)->assertStatus(409);

        $this->get("/t/{$i['uuid']}")->assertOk()->assertSee('Cifrato end-to-end')->assertSee('AbC-_123');

        $this->postJson("/t/{$i['uuid']}/download")->assertOk()->assertJsonPath('url', "https://r2.test/{$t->object_key}?get=1");
        $this->assertSame(1, $t->fresh()->download_count);
    }

    public function test_password_and_limit_json(): void
    {
        $i = $this->init(['password' => 'segreta42', 'max_downloads' => 1]);
        $this->postJson("/api/transfers/{$i['uuid']}/multipart/complete", ['upload_token' => $i['upload_token'], 'parts' => $this->parts(3)])->assertOk();

        $this->postJson("/t/{$i['uuid']}/download", ['password' => 'no'])->assertStatus(422)->assertJsonPath('errors.password.0', 'Password non corretta.');
        $this->assertSame(0, Transfer::find($i['uuid'])->download_count);

        $this->postJson("/t/{$i['uuid']}/download", ['password' => 'segreta42'])->assertOk();
        $this->postJson("/t/{$i['uuid']}/download", ['password' => 'segreta42'])->assertStatus(410);
        $this->get("/t/{$i['uuid']}")->assertStatus(410);
    }

    public function test_password_requirements(): void
    {
        foreach ([['abc1', 'almeno 8 caratteri'], ['solelettere', 'una lettera e un numero'], ['12345678', 'una lettera e un numero']] as [$pw, $msg]) {
            $this->postJson('/api/transfers/multipart/init', ['size_bytes' => 10, 'encrypted_meta' => 'x', 'password' => $pw])
                ->assertUnprocessable()
                ->assertJsonPath('errors.password.0', fn ($m) => str_contains($m, $msg));
        }
        $this->init(['password' => 'pàssword9']);
    }

    public function test_size_mismatch_and_abort(): void
    {
        $i = $this->init();
        $this->r2->forceSize = 123;
        $this->postJson("/api/transfers/{$i['uuid']}/multipart/complete", ['upload_token' => $i['upload_token'], 'parts' => $this->parts(3)])->assertUnprocessable();
        $this->assertNull(Transfer::find($i['uuid']));

        $j = $this->init();
        $this->postJson("/api/transfers/{$j['uuid']}/multipart/abort", ['upload_token' => $j['upload_token']])->assertNoContent();
        $this->assertNull(Transfer::find($j['uuid']));
        $this->assertContains($j['upload_id'], $this->r2->aborted);
    }

    public function test_validation_limits(): void
    {
        $this->postJson('/api/transfers/multipart/init', ['size_bytes' => 32212254401, 'encrypted_meta' => 'x'])->assertUnprocessable();
        $this->postJson('/api/transfers/multipart/init', ['size_bytes' => 10, 'encrypted_meta' => 'not base64!'])->assertUnprocessable();
        $this->postJson('/api/transfers/multipart/init', ['size_bytes' => 10, 'encrypted_meta' => 'x', 'expiry_days' => 31])->assertUnprocessable();
        // 30 GB con chunk da 50 MB = 615 parti: ammesso.
        config(['filedrop.chunk_size_bytes' => 52428800]);
        $this->init(['size_bytes' => 32212254400]);
        $this->assertSame(615, Transfer::first()->parts_count);
    }

    public function test_prune_aborts_stuck_uploads(): void
    {
        $stuck = $this->init();
        Transfer::whereKey($stuck['uuid'])->update(['created_at' => now()->subHours(25)]);

        $expired = $this->init();
        $this->postJson("/api/transfers/{$expired['uuid']}/multipart/complete", ['upload_token' => $expired['upload_token'], 'parts' => $this->parts(3)]);
        Transfer::whereKey($expired['uuid'])->update(['expires_at' => now()->subMinute()]);

        $alive = $this->init();

        $this->artisan('app:prune-transfers')->assertSuccessful();

        $this->assertNull(Transfer::find($stuck['uuid']));
        $this->assertNull(Transfer::find($expired['uuid']));
        $this->assertNotNull(Transfer::find($alive['uuid']));
        $this->assertContains($stuck['upload_id'], $this->r2->aborted);
    }

    public function test_presigned_parts_carry_exact_size(): void
    {
        // 12 MiB a chunk da 5 MiB: 5 + 5 + 2 MiB, ognuna +28 byte di IV e tag.
        $i = $this->init();
        $this->postJson("/api/transfers/{$i['uuid']}/multipart/presign-part", ['upload_token' => $i['upload_token'], 'part_numbers' => [1, 2, 3]])->assertOk();

        $mib = 1024 * 1024;
        $this->assertSame([1 => 5 * $mib + 28, 2 => 5 * $mib + 28, 3 => 2 * $mib + 28], $this->r2->lengths);
    }

    public function test_real_signer_signs_content_length(): void
    {
        config(['filesystems.disks.r2' => [
            'driver' => 's3', 'key' => 'AKIDTEST', 'secret' => 'secret', 'region' => 'auto',
            'bucket' => 'bucket-di-prova', 'endpoint' => 'https://acc123.r2.cloudflarestorage.com',
            'use_path_style_endpoint' => false,
            'request_checksum_calculation' => 'when_required', 'response_checksum_validation' => 'when_required',
        ]]);
        $r2 = new R2Multipart('r2');

        $signed = $r2->presignPart('transfers/3d/x/payload.enc', 'UP1', 2, 15, 5242908);
        parse_str(parse_url($signed, PHP_URL_QUERY), $q);
        $this->assertSame('content-length;host', $q['X-Amz-SignedHeaders']);
        $this->assertSame('2', $q['partNumber']);
        $this->assertStringStartsWith('https://bucket-di-prova.acc123.r2.cloudflarestorage.com/transfers/3d/x/payload.enc?', $signed);
        $this->assertArrayNotHasKey('x-amz-checksum-crc32', array_change_key_case($q));

        // Senza lunghezza resta il comportamento di prima.
        parse_str(parse_url($r2->presignPart('k', 'UP1', 1, 15), PHP_URL_QUERY), $q2);
        $this->assertSame('host', $q2['X-Amz-SignedHeaders']);
    }

    public function test_daily_quota_per_ip_and_global(): void
    {
        $gib = 1024 ** 3;
        config(['filedrop.max_size_bytes' => 40 * $gib, 'filedrop.chunk_size_bytes' => 52428800, 'filedrop.daily_upload_limit_per_ip_bytes' => 30 * $gib, 'filedrop.traffic_limit_bytes' => 100 * $gib]);

        // Stesso IP: 20 + 10 GB ok, poi anche 1 byte è troppo.
        $this->init(['size_bytes' => 20 * $gib]);
        $this->init(['size_bytes' => 10 * $gib]);
        $this->postJson('/api/transfers/multipart/init', ['size_bytes' => 1, 'encrypted_meta' => 'x'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.size_bytes.0', 'Hai raggiunto il limite di upload giornaliero (30 GB). Riprova domani.');

        // Altri IP fino al tetto globale di 100 GB (già usati 30).
        foreach (['10.0.0.2', '10.0.0.3'] as $ip) {
            $this->withServerVariables(['REMOTE_ADDR' => $ip]);
            $this->init(['size_bytes' => 30 * $gib]);
        }
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.4']);
        $this->init(['size_bytes' => 10 * $gib]); // 100 GB esatti
        $this->postJson('/api/transfers/multipart/init', ['size_bytes' => 1, 'encrypted_meta' => 'x'])
            ->assertStatus(429)
            ->assertJsonPath('code', 'traffic_limit')
            ->assertJsonPath('errors.size_bytes.0', 'Con questo file il servizio supererebbe il limite di caricamenti (100 GB). Potrai riprovare dal '.\App\Services\TrafficCap::resetsAt()->locale('it')->isoFormat('D MMMM').' alle 00:00, ora italiana. I link già creati restano scaricabili.');
        $this->assertSame(5, Transfer::count());

        // Il giorno dopo i contatori ripartono.
        $this->travel(1)->days();
        $this->init(['size_bytes' => 30 * $gib]);
    }

    public function test_rejected_upload_does_not_consume_global_quota(): void
    {
        $gib = 1024 ** 3;
        config(['filedrop.max_size_bytes' => 40 * $gib, 'filedrop.chunk_size_bytes' => 52428800, 'filedrop.daily_upload_limit_per_ip_bytes' => 30 * $gib, 'filedrop.traffic_limit_bytes' => 40 * $gib]);

        $this->init(['size_bytes' => 30 * $gib]);
        // Rifiutato dal limite per IP: non deve consumare il globale.
        $this->postJson('/api/transfers/multipart/init', ['size_bytes' => 5 * $gib, 'encrypted_meta' => 'x'])->assertUnprocessable();
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.9']);
        $this->init(['size_bytes' => 10 * $gib]);
    }

    public function test_home_renders(): void
    {
        $this->get('/')->assertOk()->assertSee('Genera link di condivisione')->assertSee('js/uploader.js');
    }
}

<?php

namespace Tests\Feature;

use App\Jobs\DeleteStoredObject;
use App\Models\AbuseReport;
use App\Models\Transfer;
use App\Services\HealthCheck;
use App\Services\R2Multipart;
use App\Services\StorageReconciler;
use App\Services\UploadQuota;
use App\Support\LinkKey;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

require_once __DIR__.'/TransferFlowTest.php';

/** Chiave mai sul server, limiti atomici, coda, /health, orfani su R2. */
class ResilienceTest extends TestCase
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

    private function ready(): Transfer
    {
        $i = $this->postJson('/api/transfers/multipart/init', ['size_bytes' => 12 * 1024 * 1024, 'encrypted_meta' => 'AbC', 'expiry_days' => 1])->assertCreated()->json();
        $this->postJson("/api/transfers/{$i['uuid']}/multipart/complete", ['upload_token' => $i['upload_token'], 'parts' => array_map(fn ($n) => ['PartNumber' => $n, 'ETag' => "e{$n}"], [1, 2, 3])])->assertOk();

        return Transfer::findOrFail($i['uuid']);
    }

    public function test_key_is_stripped_from_free_text(): void
    {
        $t = $this->ready();
        $key = str_repeat('aB3_-', 8).'xyz';
        $link = "https://flashsend.it/t/{$t->uuid}#key={$key}";
        $this->postJson("/t/{$t->uuid}/report", ['reason' => 'phishing', 'details' => "Guardate {$link} grazie. Chiave: {$key}"])->assertCreated();
        $details = AbuseReport::first()->details;
        $this->assertStringNotContainsString($key, $details);
        $this->assertStringContainsString($t->uuid, $details);
        $this->assertStringContainsString('grazie', $details);

        $this->assertStringNotContainsString($key, LinkKey::strip("x%23key%3D{$key}"));
        $this->assertStringNotContainsString('segreto', LinkKey::strip('/r/1/casella#k=segreto&pk=segreto&t=segreto'));
        $this->assertSame('Fattura #12, tutto ok', LinkKey::strip('Fattura #12, tutto ok'));
    }

    public function test_quota_is_reserved_atomically_and_given_back_once(): void
    {
        config(['filedrop.traffic_limit_bytes' => 100, 'filedrop.daily_upload_limit_per_ip_bytes' => 60]);
        $q = app(UploadQuota::class);
        $keys = $q->reserve('1.1.1.1', 60);
        try {
            $q->reserve('1.1.1.1', 1);
            $this->fail('limite per IP superato');
        } catch (ValidationException) {
        }
        try {
            $q->reserve('2.2.2.2', 41);
            $this->fail('limite del sito superato');
        } catch (HttpResponseException) {
        }
        $q->reserve('2.2.2.2', 40); // il rifiuto precedente non ha consumato la quota del secondo IP
        $this->assertSame(100, app(\App\Services\TrafficCap::class)->status()['used']);

        $q->remember('u', $keys, 60);
        $this->assertSame(50, $q->releaseUnused('u', 10));
        $q->remember('u', $keys, 60);
        $this->assertSame(0, $q->releaseUnused('u', 10));
        $this->assertSame(50, app(\App\Services\TrafficCap::class)->status()['used']);

        $this->travel(3)->days();
        $q->prune();
        $this->assertSame(0, DB::table('upload_quotas')->count());
    }

    public function test_expired_file_is_deleted_from_r2_by_a_retrying_job(): void
    {
        $t = $this->ready();
        Queue::fake();
        $this->travel(2)->days();
        $this->artisan('app:prune-transfers')->assertSuccessful();
        Queue::assertPushed(DeleteStoredObject::class, fn ($job) => $job->objectKey === $t->object_key && $job->tries === 5);
        (new DeleteStoredObject($t->object_key))->handle($this->r2);
        $this->assertArrayNotHasKey($t->object_key, $this->r2->objects);

        // Un file ancora in uso non si tocca.
        $alive = $this->ready();
        (new DeleteStoredObject($alive->object_key))->handle($this->r2);
        $this->assertArrayHasKey($alive->object_key, $this->r2->objects);
    }

    public function test_health_endpoint(): void
    {
        $this->getJson('/health')->assertStatus(503)->assertExactJson(['status' => 'error']); // scheduler mai avviato
        Cache::put(HealthCheck::HEARTBEAT, time());
        $this->getJson('/health')->assertOk()->assertExactJson(['status' => 'ok']);

        config(['filedrop.health_token' => 'gettone']);
        $this->getJson('/health', ['Authorization' => 'Bearer sbagliato'])->assertExactJson(['status' => 'ok']);
        $this->getJson('/health', ['Authorization' => 'Bearer gettone'])->assertJsonPath('checks.storage.ok', true)->assertJsonPath('checks.queue.ok', true);
    }

    public function test_reconcile_lists_then_deletes_only_old_orphans(): void
    {
        $t = $this->ready();
        $old = now()->subDays(2)->getTimestamp();
        $object = fn ($key, $at) => ['key' => $key, 'size' => 10, 'modified' => $at];
        $this->r2->listing = [
            'transfers/' => [$object($t->object_key, $old), $object('transfers/1d/orfano/payload.enc', $old), $object('transfers/1d/nuovo/payload.enc', time())],
            'quarantine/' => [$object('quarantine/x/payload.enc', $old)],
        ];
        foreach ($this->r2->listing as $page) {
            foreach ($page as $o) {
                $this->r2->objects[$o['key']] = 10;
            }
        }
        $this->r2->openUploads = [['key' => 'transfers/1d/y/payload.enc', 'upload_id' => 'vecchio', 'initiated' => $old], ['key' => 'k', 'upload_id' => 'recente', 'initiated' => time()]];

        $this->artisan('app:reconcile-storage')->assertSuccessful();
        $r = StorageReconciler::lastReport();
        $this->assertSame([4, 40, 1, 1, 1], [$r['objects'], $r['bytes'], $r['orphans'], $r['uploads'], $r['quarantine_orphans']]);
        $this->assertCount(4, $this->r2->objects);
        $this->assertSame([], $this->r2->aborted);

        // Senza un'installazione principale dichiarata, o su una copia del sito, non si elimina nulla.
        foreach (['', 'un-altro-computer'] as $host) {
            config(['filedrop.primary_host' => $host]);
            try {
                app(StorageReconciler::class)->run(true);
                $this->fail('eliminazione non rifiutata');
            } catch (\RuntimeException) {
            }
        }
        $this->assertCount(4, $this->r2->objects);

        config(['filedrop.primary_host' => gethostname()]);
        $this->artisan('app:reconcile-storage', ['--delete' => true])->assertSuccessful();
        $this->assertArrayNotHasKey('transfers/1d/orfano/payload.enc', $this->r2->objects);
        $this->assertCount(3, $this->r2->objects);
        $this->assertSame(['vecchio'], $this->r2->aborted);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Transfer;
use App\Services\R2Multipart;
use App\Services\TrafficCap;
use App\Services\UploadQuota;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

require_once __DIR__.'/TransferFlowTest.php';

/** Pausa e ripresa di upload e download. */
class PauseResumeTest extends TestCase
{
    use RefreshDatabase;

    private const MB = 1024 * 1024;

    private const PART = 5 * self::MB + 28;

    private FakeR2Multipart $r2;

    protected function setUp(): void
    {
        parent::setUp();
        config(['filedrop.chunk_size_bytes' => 5 * self::MB, 'services.turnstile.site_key' => null, 'services.turnstile.secret_key' => null]);
        $this->r2 = new FakeR2Multipart;
        $this->app->instance(R2Multipart::class, $this->r2);
    }

    private function init(array $extra = []): array
    {
        return $this->postJson('/api/transfers/multipart/init', $extra + ['size_bytes' => 12 * self::MB, 'encrypted_meta' => 'AbC', 'expiry_days' => 3])->assertCreated()->json();
    }

    /** Parti $numbers già su R2 per l'upload $i. */
    private function uploaded(array $i, array $numbers, int $size = self::PART): void
    {
        $id = Transfer::findOrFail($i['uuid'])->r2_upload_id;
        $this->r2->partList[$id] = array_map(fn ($n) => ['PartNumber' => $n, 'ETag' => "\"e{$n}\"", 'Size' => $size], $numbers);
        $this->r2->partBytes[$id] = count($numbers) * $size;
    }

    private function mp(array $i, string $action, array $body = [])
    {
        return $this->postJson("/api/transfers/{$i['uuid']}/multipart/{$action}", $body + ['upload_token' => $i['upload_token']]);
    }

    private function ready(array $extra = []): array
    {
        $i = $this->init($extra);
        $this->mp($i, 'complete', ['parts' => array_map(fn ($n) => ['PartNumber' => $n, 'ETag' => "e{$n}"], [1, 2, 3])])->assertOk();

        return $i;
    }

    private function used(): int
    {
        return app(TrafficCap::class)->status()['upload'];
    }

    public function test_resume_lists_parts_already_on_r2(): void
    {
        $i = $this->init();
        $this->assertSame(now()->addDay()->timestamp, strtotime($i['resume_until']));
        $this->uploaded($i, [1, 3]);

        // La parte 3 ha la dimensione sbagliata (l'ultima è più corta): va ricaricata.
        $this->mp($i, 'resume')->assertOk()
            ->assertJsonPath('completed', false)->assertJsonPath('parts_count', 3)->assertJsonPath('size_bytes', 12 * self::MB)
            ->assertJsonCount(1, 'parts')->assertJsonPath('parts.0.PartNumber', 1)->assertJsonPath('parts.0.ETag', '"e1"');

        $this->mp($i, 'resume', ['upload_token' => str_repeat('x', 48)])->assertForbidden();
        $this->mp($i, 'abort')->assertNoContent();
        $this->mp($i, 'resume')->assertNotFound();
    }

    public function test_resume_after_a_lost_complete_answer_returns_the_link(): void
    {
        $i = $this->ready();
        $this->mp($i, 'resume')->assertOk()->assertJsonPath('completed', true)->assertJsonPath('result.uuid', $i['uuid'])
            ->assertJsonPath('result.share_url', route('transfers.show', $i['uuid']));
        $this->mp($i, 'resume', ['upload_token' => str_repeat('x', 48)])->assertForbidden();
    }

    public function test_long_pause_gives_quota_back_and_resume_takes_only_what_is_missing(): void
    {
        $i = $this->init();
        $this->assertSame(12 * self::MB, $this->used());
        $this->uploaded($i, [1]);
        $this->artisan('app:release-stale-uploads');
        $this->travel(31)->minutes();
        $this->artisan('app:release-stale-uploads'); // prima lettura: la parte 1 è nuova
        $this->travel(31)->minutes();
        $this->artisan('app:release-stale-uploads');

        $quota = app(UploadQuota::class);
        $this->assertTrue($quota->isParked($i['uuid']));
        $this->assertSame(self::PART, $this->used());
        $this->assertSame([], $this->r2->aborted);
        $this->mp($i, 'presign-part', ['part_number' => 2])->assertStatus(409)->assertJsonPath('code', 'upload_parked');
        $this->mp($i, 'complete')->assertStatus(409)->assertJsonPath('code', 'upload_parked');

        // Tetto raggiunto nel frattempo: si resta in pausa, senza perdere nulla.
        config(['filedrop.traffic_limit_bytes' => 6 * self::MB]);
        $this->mp($i, 'resume')->assertStatus(429)->assertJsonPath('code', 'traffic_limit');
        $this->assertTrue($quota->isParked($i['uuid']));
        $this->assertSame(self::PART, $this->used());

        config(['filedrop.traffic_limit_bytes' => 100 * self::MB]);
        $this->mp($i, 'resume')->assertOk()->assertJsonCount(1, 'parts');
        $this->mp($i, 'resume')->assertOk(); // la seconda volta non prenota di nuovo
        $this->assertSame(12 * self::MB, $this->used());
        $this->mp($i, 'presign-part', ['part_number' => 2])->assertOk();

        // Appena ripreso non è "fermo"; annullando restano contati solo i byte caricati.
        $this->artisan('app:release-stale-uploads');
        $this->assertFalse($quota->isParked($i['uuid']));
        $this->uploaded($i, [1, 2]);
        $this->mp($i, 'abort')->assertNoContent();
        $this->assertSame(2 * self::PART, $this->used());
    }

    public function test_download_resumes_without_password_and_without_counting_again(): void
    {
        $i = $this->ready(['max_downloads' => 1, 'password' => 'segreta123']);
        $ticket = $this->postJson("/t/{$i['uuid']}/download", ['password' => 'segreta123'])->assertOk()->json('resume_ticket');
        $url = "/api/transfers/{$i['uuid']}/download/resume";

        $this->postJson("/t/{$i['uuid']}/download", ['password' => 'segreta123'])->assertStatus(410);
        $this->postJson($url, ['ticket' => $ticket])->assertOk()->assertJsonStructure(['url', 'expires_in']);
        $this->assertSame(1, Transfer::findOrFail($i['uuid'])->download_count);

        $this->postJson($url)->assertStatus(410);
        $this->postJson($url, ['ticket' => 'inventato'])->assertStatus(410);
        $other = $this->ready();
        $this->postJson("/api/transfers/{$other['uuid']}/download/resume", ['ticket' => $ticket])->assertStatus(410);

        // Dopo l'autodistruzione (6 ore) il biglietto non vale più.
        $this->travel(6)->hours();
        $this->travel(1)->minutes();
        $this->postJson($url, ['ticket' => $ticket])->assertStatus(410);
    }

    public function test_disabled_or_deleted_file_cannot_be_resumed(): void
    {
        $i = $this->ready();
        $ticket = $this->postJson("/t/{$i['uuid']}/download")->assertOk()->json('resume_ticket');
        $this->travel(2)->days(); // senza limite di download vale fino alla scadenza
        $this->postJson("/api/transfers/{$i['uuid']}/download/resume", ['ticket' => $ticket])->assertOk();

        Transfer::findOrFail($i['uuid'])->forceFill(['disabled_at' => now()])->save();
        $this->postJson("/api/transfers/{$i['uuid']}/download/resume", ['ticket' => $ticket])->assertStatus(410);
        Transfer::whereKey($i['uuid'])->delete();
        $this->postJson("/api/transfers/{$i['uuid']}/download/resume", ['ticket' => $ticket])->assertNotFound();
    }

    public function test_pages_explain_pause_and_resume(): void
    {
        foreach (['it' => ['Pausa e ripresa', 'invio interrotto', 'Se un invio si interrompe'], 'en' => ['Pause and resume', 'interrupted upload', 'If an upload is interrupted']] as $locale => $texts) {
            foreach (['/sicurezza', '/privacy', '/cookie'] as $n => $page) {
                $this->withHeader('Accept-Language', $locale)->get($page)->assertOk()->assertSee($texts[$n]);
            }
        }
        $this->get('/inviare-file-grandi-gratis')->assertOk()->assertSee('entro 24 ore', false);
    }
}

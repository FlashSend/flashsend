<?php

namespace Tests\Feature;

use App\Models\AbuseReport;
use App\Models\BlockedUploader;
use App\Models\Transfer;
use App\Services\R2Multipart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

require_once __DIR__.'/TransferFlowTest.php';

class AbuseTest extends TestCase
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

    private function readyTransfer(array $init = []): Transfer
    {
        $i = $this->postJson('/api/transfers/multipart/init', array_merge([
            'size_bytes' => 12 * 1024 * 1024, 'encrypted_meta' => 'AbC', 'expiry_days' => 1,
        ], $init))->assertCreated()->json();
        $parts = array_map(fn ($n) => ['PartNumber' => $n, 'ETag' => "e{$n}"], [1, 2, 3]);
        $this->postJson("/api/transfers/{$i['uuid']}/multipart/complete", ['upload_token' => $i['upload_token'], 'parts' => $parts])->assertOk();

        return Transfer::findOrFail($i['uuid']);
    }

    public function test_legal_pages_and_footer(): void
    {
        config(['filedrop.legal.abuse_email' => 'abuse@example.test']);
        foreach (['/termini', '/privacy', '/cookie', '/segnalazioni'] as $url) {
            $this->get($url)->assertOk()->assertSee('Segnala un abuso')->assertSee('/privacy', false);
        }
        $this->get('/termini')->assertSee('abuse@example.test')->assertDontSee('[DA COMPILARE]');
        $this->get('/')->assertOk()->assertSee('Termini di servizio')->assertDontSee('challenges.cloudflare.com');
    }

    public function test_download_page_shows_warning_and_report_button(): void
    {
        $t = $this->readyTransfer();
        $this->get("/t/{$t->uuid}")->assertOk()
            ->assertSee('Non sappiamo chi ti ha inviato questo file')
            ->assertSee('Segnala questo file');
        $this->assertNotNull($t->uploader_ip_hash);
    }

    public function test_report_dedup_and_auto_disable(): void
    {
        config(['filedrop.auto_disable_after_reports' => 2]);
        $t = $this->readyTransfer();
        $url = "/t/{$t->uuid}/report";

        $this->postJson($url, ['reason' => 'nope'])->assertUnprocessable();
        $this->postJson($url, ['reason' => 'malware', 'email' => 'x@y.it'])->assertCreated();
        $this->postJson($url, ['reason' => 'malware'])->assertStatus(409)->assertJsonPath('code', 'already_reported'); // stesso IP: non conta due volte
        $this->assertFalse($t->fresh()->isDisabled());

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])->postJson($url, ['reason' => 'phishing'])->assertCreated();
        $t->refresh();
        $this->assertTrue($t->isDisabled());
        $this->assertSame(2, AbuseReport::count());
        $this->assertArrayHasKey($t->object_key, $this->r2->objects); // auto: file NON eliminato

        $this->get("/t/{$t->uuid}")->assertStatus(410)->assertSee('Questo file è stato rimosso')->assertDontSee('Segnala questo file');
        $this->postJson("/t/{$t->uuid}/download")->assertStatus(410);
    }

    public function test_disable_command_deletes_blocks_and_enable(): void
    {
        $t = $this->readyTransfer();
        $this->postJson("/t/{$t->uuid}/report", ['reason' => 'malware'])->assertCreated();

        $this->artisan('app:reports')->expectsOutputToContain($t->uuid)->assertSuccessful();

        $this->artisan('app:disable-transfer', ['transfer' => "https://flashsend.it/t/{$t->uuid}#key=abc", '--block' => true, '--force' => true])
            ->assertSuccessful();

        $t->refresh();
        $this->assertTrue($t->isDisabled());
        $this->assertArrayNotHasKey($t->object_key, $this->r2->objects);
        $this->assertSame(AbuseReport::STATUS_RESOLVED, AbuseReport::first()->status);
        $this->assertSame(1, BlockedUploader::count());

        // Lo stesso IP non può più caricare.
        $this->postJson('/api/transfers/multipart/init', ['size_bytes' => 10, 'encrypted_meta' => 'AbC'])->assertForbidden();
        // Un altro IP sì.
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.9'])
            ->postJson('/api/transfers/multipart/init', ['size_bytes' => 10, 'encrypted_meta' => 'AbC'])->assertCreated();

        $this->artisan('app:disable-transfer', ['transfer' => $t->uuid, '--enable' => true])->assertSuccessful();
        $this->assertFalse($t->fresh()->isDisabled());
        $this->artisan('app:reports', ['--unblock-all' => true])->assertSuccessful();
        $this->assertSame(0, BlockedUploader::count());
    }

    public function test_turnstile_required_when_configured(): void
    {
        config(['services.turnstile.site_key' => 'site', 'services.turnstile.secret_key' => 'secret', 'app.url' => 'https://flashsend.it']);
        Http::fake(['challenges.cloudflare.com/*' => fn ($req) => Http::response(match ($req['response']) {
            'ok' => ['success' => true, 'hostname' => 'www.flashsend.it', 'action' => 'upload'],
            'other-host' => ['success' => true, 'hostname' => 'evil.example', 'action' => 'upload'],
            'wrong-action' => ['success' => true, 'hostname' => 'flashsend.it', 'action' => 'report'],
            default => ['success' => false],
        })]);

        $body = ['size_bytes' => 10, 'encrypted_meta' => 'AbC'];
        $this->postJson('/api/transfers/multipart/init', $body)->assertUnprocessable()->assertJsonValidationErrors('captcha');
        $this->postJson('/api/transfers/multipart/init', $body + ['cf_turnstile_response' => 'bad'])->assertUnprocessable();
        $this->postJson('/api/transfers/multipart/init', $body + ['cf_turnstile_response' => 'other-host'])->assertUnprocessable()->assertJsonValidationErrors('captcha');
        $this->postJson('/api/transfers/multipart/init', $body + ['cf_turnstile_response' => 'wrong-action'])->assertUnprocessable()->assertJsonValidationErrors('captcha');
        $this->postJson('/api/transfers/multipart/init', $body + ['cf_turnstile_response' => ['array']])->assertUnprocessable();
        $this->postJson('/api/transfers/multipart/init', $body + ['cf_turnstile_response' => 'ok'])->assertCreated();

        Http::assertSent(fn ($req) => $req['secret'] === 'secret');
        $this->get('/')->assertSee('verifica.flashsend.it')->assertDontSee('challenges.cloudflare.com');

        config(['services.turnstile.enabled' => false]);
        $this->postJson('/api/transfers/multipart/init', $body)->assertCreated();
    }

    public function test_prune_removes_old_reports(): void
    {
        AbuseReport::create(['transfer_uuid' => 'x', 'reason' => 'other', 'reporter_ip_hash' => 'h'])
            ->forceFill(['created_at' => now()->subDays(400)])->save();
        AbuseReport::create(['transfer_uuid' => 'y', 'reason' => 'other', 'reporter_ip_hash' => 'h']);

        $this->artisan('app:prune-transfers')->assertSuccessful();
        $this->assertSame(['y'], AbuseReport::pluck('transfer_uuid')->all());
    }
}

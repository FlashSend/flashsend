<?php

namespace App\Jobs;

use App\Models\Transfer;
use App\Services\R2Multipart;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Elimina da R2 un file cifrato non più necessario. Ritenta con attese crescenti; se fallisce
 * sempre resta tra i job falliti, e per transfers/ interviene comunque la lifecycle rule.
 */
class DeleteStoredObject implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(public readonly string $objectKey) {}

    /** @return array<int, int> secondi tra un tentativo e l'altro */
    public function backoff(): array
    {
        return [60, 300, 900, 3600];
    }

    public function handle(R2Multipart $r2): void
    {
        // Mai un file che un transfer usa ancora (es. messo in quarantena nel frattempo).
        if (Transfer::where('object_key', $this->objectKey)->exists()) {
            return;
        }

        $r2->delete($this->objectKey);
    }
}

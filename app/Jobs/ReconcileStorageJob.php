<?php

namespace App\Jobs;

use App\Services\StorageReconciler;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Controllo di R2 in coda: con molti file può durare diversi minuti. */
class ReconcileStorageJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $uniqueFor = 3600;

    public function __construct(public readonly bool $delete = false) {}

    public function uniqueId(): string
    {
        return $this->delete ? 'delete' : 'report';
    }

    public function backoff(): array
    {
        return [60, 300, 900, 3600];
    }

    public function handle(StorageReconciler $reconciler): void
    {
        $reconciler->run($this->delete);
    }
}

<?php

namespace App\Jobs;

use App\Exceptions\TelegramException;
use App\Services\Admin\TelegramAlerts;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/** Manda un avviso su Telegram. In coda: chi segnala non aspetta Telegram, e se non risponde si riprova. */
class SendAdminAlert implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(public readonly string $text) {}

    /** @return array<int, int> secondi tra un tentativo e l'altro */
    public function backoff(): array
    {
        return [60, 300, 900, 3600];
    }

    public function handle(TelegramAlerts $telegram): void
    {
        try {
            $telegram->send($this->text);
        } catch (TelegramException $e) {
            $telegram->failed($e->getMessage());
            if ($e->isPermanent()) {
                Log::error('Avviso su Telegram non inviato: ricollega il bot dall\'area admin', ['error' => $e->getMessage()]);

                return;
            }
            if ($e->retryAfter > 0 && $this->attempts() < $this->tries) {
                $this->release($e->retryAfter);

                return;
            }

            throw $e;
        }
    }
}

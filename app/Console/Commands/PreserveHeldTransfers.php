<?php

namespace App\Console\Commands;

use App\Jobs\DeleteStoredObject;
use App\Models\Transfer;
use App\Services\AbuseGuard;
use App\Services\R2Multipart;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Copia i file conservati per le autorità fuori dai prefissi con lifecycle rule,
 * così R2 non li cancella alla scadenza. Ogni minuto (routes/console.php).
 *
 * La copia avviene dentro R2 ed è del file cifrato: nessun byte passa da questo PC
 * e nessuno può aprirlo senza la chiave, che il server non ha.
 */
class PreserveHeldTransfers extends Command
{
    private const MISSING = 'il file non è più su R2 (già scaduto o eliminato).';

    protected $signature = 'app:preserve-held-transfers';

    protected $description = 'Copia i file conservati per le autorità dove R2 non li cancella alla scadenza';

    public function handle(R2Multipart $r2): int
    {
        $failed = 0;

        $pending = Transfer::query()
            ->whereNotNull('held_at')
            ->whereNull('held_object_key')
            // Se l'originale non c'è più è inutile riprovare; per gli altri errori sì.
            ->where(fn ($q) => $q->whereNull('held_error')->orWhere('held_error', '!=', self::MISSING))
            ->orderBy('expires_at')
            ->get();

        foreach ($pending as $transfer) {
            $key = AbuseGuard::heldKey($transfer);

            try {
                $size = $r2->size($transfer->object_key);
                if ($size === null) {
                    $this->markFailed($transfer, self::MISSING);
                    $failed++;

                    continue;
                }

                // Già in quarantena: dopo un "Falso positivo" il file resta lì, e poi il link è stato conservato di nuovo.
                // Niente copia su sé stesso e niente eliminazione dell'originale, che è questo stesso file.
                if ($transfer->object_key === $key) {
                    Transfer::whereKey($transfer->uuid)->whereNotNull('held_at')
                        ->update(['held_object_key' => $key, 'held_error' => null]);
                    $this->info("{$transfer->uuid}: già in {$key}.");

                    continue;
                }

                $r2->copy($transfer->object_key, $key, $size);

                if ($r2->size($key) !== $size) {
                    throw new \RuntimeException('la copia ha una dimensione diversa dall\'originale.');
                }
            } catch (\Throwable $e) {
                $this->markFailed($transfer, 'errore di R2, nuovo tentativo tra un minuto ('.class_basename($e).').');
                Log::error('Copia per le autorità non riuscita', ['uuid' => $transfer->uuid, 'error' => $e->getMessage()]);
                $failed++;

                continue;
            }

            // Se nel frattempo la conservazione è stata terminata, la copia appena fatta va tolta.
            $saved = Transfer::whereKey($transfer->uuid)->whereNotNull('held_at')
                ->update(['held_object_key' => $key, 'object_key' => $key, 'held_error' => null]);
            if ($saved === 0) {
                $r2->delete($key);

                continue;
            }

            // Da ora il transfer usa la copia. Senza l'originale smettono di valere anche i link R2 già firmati.
            DeleteStoredObject::dispatch($transfer->object_key);

            $this->info("{$transfer->uuid}: copia conservata in {$key}.");
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function markFailed(Transfer $transfer, string $error): void
    {
        Transfer::whereKey($transfer->uuid)->whereNotNull('held_at')->update(['held_error' => $error]);
        $this->warn("{$transfer->uuid}: {$error}");
    }
}

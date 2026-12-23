<?php

namespace App\Console\Commands;

use App\Jobs\DeleteStoredObject;
use App\Models\Transfer;
use App\Services\AbuseGuard;
use App\Services\R2Multipart;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Sposta i file da conservare fuori dai prefissi con lifecycle rule, così R2 non li cancella alla
 * scadenza. Ogni minuto (routes/console.php). Riguarda i file in quarantena e quelli con una segnalazione
 * per abusi su minori ancora aperta: questi restano scaricabili, dalla nuova posizione, finché l'admin non decide.
 *
 * La copia avviene dentro R2 ed è del file cifrato: nessun byte passa da questo PC
 * e nessuno può aprirlo senza la chiave, che il server non ha.
 */
class PreserveHeldTransfers extends Command
{
    private const MISSING = 'il file non è più su R2 (già scaduto o eliminato).';

    protected $signature = 'app:preserve-held-transfers';

    protected $description = 'Sposta i file da conservare dove R2 non li cancella alla scadenza';

    public function handle(R2Multipart $r2): int
    {
        $failed = 0;

        $pending = Transfer::query()
            ->toPreserve()
            // Già al sicuro: niente da fare, a meno che la quarantena non sia ancora da registrare.
            ->where(fn ($q) => $q->where('object_key', 'not like', config('filedrop.hold_prefix').'/%')
                ->orWhere(fn ($q) => $q->whereNotNull('held_at')->whereNull('held_object_key')))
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
            // Vale lo stesso se la segnalazione è stata archiviata o il transfer non c'è più.
            $saved = Transfer::whereKey($transfer->uuid)->toPreserve()->update(['object_key' => $key, 'held_error' => null]);
            if ($saved === 0) {
                // Mai la copia che il transfer usa già (es. comando lanciato due volte insieme).
                if (! Transfer::where('object_key', $key)->exists()) {
                    $r2->delete($key);
                }

                continue;
            }
            // Solo per la quarantena. Se ci si ferma qui, il prossimo giro la registra (vedi "già in" sopra).
            Transfer::whereKey($transfer->uuid)->whereNotNull('held_at')->update(['held_object_key' => $key]);

            // Da ora il transfer usa la copia. Senza l'originale smettono di valere anche i link R2 già firmati.
            // Con il link attivo si aspetta che scadano: chi ha appena iniziato a scaricare non deve accorgersene.
            $wait = Transfer::whereKey($transfer->uuid)->whereNotNull('disabled_at')->exists() ? null : now()->addMinutes((int) config('filedrop.download_url_ttl_minutes') + 1);
            DeleteStoredObject::dispatch($transfer->object_key)->delay($wait);

            $this->info("{$transfer->uuid}: copia conservata in {$key}.");
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function markFailed(Transfer $transfer, string $error): void
    {
        Transfer::whereKey($transfer->uuid)->toPreserve()->update(['held_error' => $error]);
        $this->warn("{$transfer->uuid}: {$error}");
    }
}

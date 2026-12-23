<?php

namespace App\Console\Commands;

use App\Models\Transfer;
use App\Services\UploadLifecycle;
use Illuminate\Console\Command;

/**
 * Ripulisce i transfer scaduti e gli upload rimasti bloccati.
 *
 * - Scaduti ("ready"): si cancella il record e un job elimina l'oggetto da R2 (con nuovi
 *   tentativi). Le Object Lifecycle Rules restano come rete di sicurezza.
 * - Bloccati in "uploading" da più di 24 ore: AbortMultipartUpload su R2, così
 *   le parti già caricate non restano a pagamento, poi si cancella il record.
 * - Limite di download raggiunto ("autodistruzione"): l'oggetto su R2 si elimina subito,
 *   qualche ora dopo l'ultimo download (filedrop.self_destruct_grace_hours).
 * - Bloccati in "pending" (vecchio upload singolo): si cancella l'eventuale oggetto.
 */
class PruneTransfers extends Command
{
    protected $signature = 'app:prune-transfers
                            {--dry-run : Mostra cosa verrebbe eliminato senza eliminare nulla}';

    protected $description = 'Elimina i transfer scaduti e annulla gli upload multipart abbandonati';

    public function handle(UploadLifecycle $uploads, \App\Services\UploadQuota $quota): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $stats = ['records' => 0, 'aborted' => 0, 'objects' => 0];

        Transfer::query()->prunable()->chunkById(200, function ($transfers) use ($uploads, $dryRun, &$stats) {
            foreach ($transfers as $transfer) {
                if ($dryRun) {
                    $this->line(sprintf('  [dry-run] %s  %s', $transfer->uuid, $transfer->status));
                    $stats['records']++;

                    continue;
                }

                if ($transfer->status === Transfer::STATUS_UPLOADING && $transfer->r2_upload_id) {
                    // Abort su R2 + quota non usata restituita + record eliminato.
                    if ($uploads->cancel($transfer) === null) {
                        continue; // completato proprio adesso
                    }
                    $stats['aborted']++;
                    $stats['records']++;

                    continue;
                }

                $transfer->delete();
                \App\Jobs\DeleteStoredObject::dispatch($transfer->object_key);
                $stats['objects']++;
                $stats['records']++;
            }
        }, 'uuid');

        if (! $dryRun) {
            $quota->prune();
        }

        // Richieste di file scadute (i file caricati sono già scaduti da soli).
        $requests = \App\Models\FileRequest::query()->prunable();
        $oldRequests = $dryRun ? $requests->count() : $requests->delete();
        if ($oldRequests > 0) {
            $this->line(sprintf('%s %d richieste di file scadute.', $dryRun ? 'Da eliminare:' : 'Eliminate:', $oldRequests));
        }

        // Feedback più vecchi di 24 mesi (vedi Privacy).
        $feedback = \App\Models\Feedback::where('created_at', '<', now()->subMonths(24));
        $dryRun ? $feedback->count() : $feedback->delete();

        // Storico dei link cancellati. Se il record esiste ancora (disattivato) la data resta con lui.
        if (! $dryRun) {
            \Illuminate\Support\Facades\DB::table('deleted_transfers')
                ->where('deleted_at', '<', now()->subDays((int) config('filedrop.deleted_history_days')))
                ->whereNotIn('uuid', Transfer::query()->select('uuid'))
                ->delete();
        }

        // Segnalazioni più vecchie del periodo di conservazione (vedi Privacy).
        $reports = \App\Models\AbuseReport::where('created_at', '<', now()->subDays((int) config('filedrop.report_retention_days')))
            ->whereNotIn('transfer_uuid', Transfer::query()->whereNotNull('held_at')->select('uuid'));
        $oldReports = $dryRun ? $reports->count() : $reports->delete();
        if ($oldReports > 0) {
            $this->line(sprintf('%s %d segnalazioni vecchie.', $dryRun ? 'Da eliminare:' : 'Eliminate:', $oldReports));
        }

        $this->info(sprintf(
            '%s %d transfer, %d multipart annullati, %d oggetti eliminati.',
            $dryRun ? 'Da eliminare:' : 'Eliminati:',
            $stats['records'], $stats['aborted'], $stats['objects'],
        ));

        return self::SUCCESS;
    }
}

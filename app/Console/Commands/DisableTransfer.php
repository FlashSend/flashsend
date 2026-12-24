<?php

namespace App\Console\Commands;

use App\Models\AbuseReport;
use App\Models\BlockedUploader;
use App\Models\Transfer;
use App\Services\AbuseGuard;
use Illuminate\Console\Command;

/**
 * Disattiva un link segnalato (o lo riattiva con --enable).
 *
 * Esempi:
 *   php artisan app:disable-transfer https://flashsend.it/t/0193...#key=...
 *   php artisan app:disable-transfer 0193... --reason="Malware" --block
 *   php artisan app:disable-transfer 0193... --keep-file      (solo disattiva, file conservato)
 *   php artisan app:disable-transfer 0193... --enable         (segnalazione infondata)
 */
class DisableTransfer extends Command
{
    protected $signature = 'app:disable-transfer
                            {transfer : UUID del transfer oppure il link completo}
                            {--reason=Violazione dei Termini di servizio : Motivo (resta nel database)}
                            {--keep-file : Non eliminare il file da R2 (es. se le autorità chiedono di conservarlo)}
                            {--block : Blocca anche nuovi upload dall\'IP di chi ha caricato il file}
                            {--enable : Riattiva il link (solo se il file non è stato eliminato)}
                            {--force : Non chiedere conferma}';

    protected $description = 'Disattiva (o riattiva) un link segnalato, elimina il file da R2 e chiude le segnalazioni';

    public function handle(AbuseGuard $abuse): int
    {
        $uuid = self::parseUuid((string) $this->argument('transfer'));
        $transfer = $uuid ? Transfer::find($uuid) : null;

        if (! $transfer) {
            $this->error('Transfer non trovato (forse è già scaduto ed è stato eliminato).');

            return self::FAILURE;
        }

        $this->line("Transfer {$transfer->uuid} · {$transfer->humanSize()} · scade {$transfer->expires_at->toDateTimeString()}");
        $this->line('Segnalazioni aperte: '.AbuseReport::where('transfer_uuid', $transfer->uuid)->where('status', AbuseReport::STATUS_OPEN)->count());

        if (($this->option('enable') || ! $this->option('keep-file')) && $transfer->isHeld()) {
            $this->error('File conservato per le autorità: per eliminarlo o riattivare il link termina prima la conservazione dalla pagina Segnalazioni dell\'admin.');

            return self::FAILURE;
        }

        // Come nell'admin (Moderation): decide una persona dalla pagina Segnalazioni, anche prima della quarantena.
        $minorsReport = $transfer->hasOpenMinorsReport();
        if ($minorsReport && ($this->option('enable') || ! $this->option('keep-file'))) {
            $this->error('C\'è una segnalazione per abusi su minori da esaminare: gestisci il caso dalla pagina Segnalazioni dell\'admin. Con --keep-file puoi intanto disattivare il link senza eliminare il file.');

            return self::FAILURE;
        }

        if ($this->option('enable')) {
            return $this->enable($transfer);
        }

        $deleteObject = ! $this->option('keep-file');
        $question = $deleteObject
            ? 'Disattivo il link ed ELIMINO il file da R2 (non si può annullare)?'
            : 'Disattivo il link (il file resta su R2)?';

        if (! $this->option('force') && ! $this->confirm($question, true)) {
            return self::FAILURE;
        }

        try {
            $abuse->disable($transfer, (string) $this->option('reason'), $deleteObject);
        } catch (\Throwable $e) {
            $this->warn('Link disattivato, ma il file su R2 non è stato eliminato: '.$e->getMessage());
        }

        // Quelle per abusi su minori restano aperte: chiuse, il file non sarebbe più conservato oltre la scadenza.
        $closed = AbuseReport::where('transfer_uuid', $transfer->uuid)
            ->where('status', AbuseReport::STATUS_OPEN)
            ->when($minorsReport, fn ($q) => $q->whereNotIn('reason', (array) config('filedrop.hold_min_days_reasons')))
            ->update(['status' => AbuseReport::STATUS_RESOLVED, 'resolved_at' => now()]);

        $this->info('Link disattivato'.($deleteObject ? ' e file eliminato' : '').". Segnalazioni chiuse: {$closed}.");
        if ($minorsReport) {
            $this->warn('La segnalazione per abusi su minori resta aperta: il file è conservato finché non la esamini dalla pagina Segnalazioni dell\'admin.');
        }

        if ($this->option('block')) {
            if ($transfer->uploader_ip_hash) {
                BlockedUploader::firstOrCreate(['ip_hash' => $transfer->uploader_ip_hash], ['reason' => (string) $this->option('reason')]);
                $this->info('IP di chi ha caricato il file bloccato per i nuovi upload.');
            } else {
                $this->warn('IP di chi ha caricato il file non disponibile (transfer creato prima di questa versione).');
            }
        }

        return self::SUCCESS;
    }

    private function enable(Transfer $transfer): int
    {
        $transfer->forceFill(['disabled_at' => null, 'disabled_reason' => null])->save();

        AbuseReport::where('transfer_uuid', $transfer->uuid)
            ->where('status', AbuseReport::STATUS_OPEN)
            ->update(['status' => AbuseReport::STATUS_RESOLVED, 'resolved_at' => now()]);

        $this->info('Link riattivato e segnalazioni chiuse. Se il file era stato eliminato da R2 il download non funzionerà.');

        return self::SUCCESS;
    }

    /** Accetta "uuid" oppure "https://dominio/t/uuid#key=…". */
    public static function parseUuid(string $input): ?string
    {
        return preg_match('/([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})/i', $input, $m)
            ? strtolower($m[1])
            : null;
    }
}

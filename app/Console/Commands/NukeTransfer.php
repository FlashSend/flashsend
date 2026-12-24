<?php

namespace App\Console\Commands;

use App\Models\AbuseReport;
use App\Models\BlockedUploader;
use App\Models\Transfer;
use App\Services\AbuseGuard;
use App\Services\SecurityLog;
use Illuminate\Console\Command;

/**
 * Rimozione immediata per abuso, senza domande: pensata per agire in pochi secondi
 * dopo una segnalazione a abuse@ o una richiesta delle autorità.
 *
 *   php artisan transfers:nuke 0193…                       (UUID)
 *   php artisan transfers:nuke "https://flashsend.it/t/0193…#key=…"
 *   php artisan transfers:nuke 0193… --block --reason="Malware"
 *
 * 1. annulla il multipart in corso o elimina l'oggetto cifrato su Cloudflare R2;
 * 2. segna il transfer come rimosso per abuso (la pagina risponde 410 Gone, il download è bloccato);
 * 3. chiude le segnalazioni aperte e registra l'azione nel registro di sicurezza.
 *
 * Il record resta (senza file) fino alla scadenza: serve a mostrare "rimosso" e come prova.
 * Per disattivare senza eliminare il file usa app:disable-transfer --keep-file. Se il file è conservato per le
 * autorità, o ha una segnalazione per abusi su minori da esaminare, il comando si rifiuta: si decide dall'admin.
 */
class NukeTransfer extends Command
{
    protected $signature = 'transfers:nuke
                            {transfer : UUID del transfer oppure il link completo}
                            {--reason=Rimosso per abuso : Motivo (resta nel database)}
                            {--block : Blocca anche i nuovi upload dall\'IP di chi ha caricato il file}';

    protected $description = 'Rimuove subito un transfer per abuso: elimina il file da R2, blocca il link (410) e lo registra';

    public function handle(AbuseGuard $abuse, SecurityLog $log): int
    {
        $uuid = DisableTransfer::parseUuid((string) $this->argument('transfer'));
        $transfer = $uuid ? Transfer::find($uuid) : null;

        if (! $transfer) {
            $this->error('Transfer non trovato (forse è già scaduto ed è stato eliminato).');

            return self::FAILURE;
        }

        if ($transfer->isHeld()) {
            $this->error('File conservato per le autorità: per eliminarlo o riattivare il link termina prima la conservazione dalla pagina Segnalazioni dell\'admin.');

            return self::FAILURE;
        }

        // Come nell'admin (Moderation): il file va conservato anche prima che la quarantena sia confermata.
        if ($transfer->hasOpenMinorsReport()) {
            $this->error('C\'è una segnalazione per abusi su minori da esaminare: il file non si può eliminare. Gestisci il caso dalla pagina Segnalazioni dell\'admin.');

            return self::FAILURE;
        }

        $reason = (string) $this->option('reason');
        $r2Deleted = true;

        try {
            $abuse->disable($transfer, $reason, deleteObject: true);
        } catch (\Throwable $e) {
            // Il link è comunque già bloccato (disabled_at salvato prima di toccare R2).
            $r2Deleted = false;
            $this->warn('Link bloccato, ma R2 non ha confermato l\'eliminazione: '.$e->getMessage());
            $this->warn('Riprova il comando tra poco: è sicuro ripeterlo.');
        }

        $closed = AbuseReport::where('transfer_uuid', $transfer->uuid)
            ->where('status', AbuseReport::STATUS_OPEN)
            ->update(['status' => AbuseReport::STATUS_RESOLVED, 'resolved_at' => now()]);

        $log->record('admin_nuke', null, $transfer->uuid, $r2Deleted ? 410 : 500);

        $this->info("Transfer {$transfer->uuid} rimosso per abuso: la pagina risponde 410 Gone.");
        $this->line($r2Deleted ? 'File cifrato eliminato da R2 (o multipart annullato).' : 'File su R2: eliminazione da ripetere.');
        $this->line("Segnalazioni chiuse: {$closed}.");

        if ($this->option('block')) {
            if ($transfer->uploader_ip_hash) {
                BlockedUploader::firstOrCreate(['ip_hash' => $transfer->uploader_ip_hash], ['reason' => $reason]);
                $log->record('admin_block_ip', null, $transfer->uuid);
                $this->info('Nuovi upload dall\'IP di chi ha caricato il file: bloccati.');
            } else {
                $this->warn('IP di chi ha caricato il file non disponibile (transfer creato prima della gestione abusi).');
            }
        }

        return $r2Deleted ? self::SUCCESS : self::FAILURE;
    }
}

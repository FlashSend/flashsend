<?php

namespace App\Services;

use App\Models\AbuseReport;
use App\Models\Transfer;
use App\Services\Admin\ReportAlerts;
use App\Support\ClientIp;
use App\Support\LinkKey;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Funzioni comuni per la gestione abusi: hash degli IP, blocco degli uploader,
 * disattivazione dei transfer.
 */
class AbuseGuard
{
    /** Motivo di disattivazione: il mittente voleva eliminare il file, ma c'è una segnalazione per abusi su minori. */
    public const DELETE_REQUESTED = 'Eliminazione chiesta dal mittente, con una segnalazione per abusi su minori da esaminare';

    public function __construct(private readonly R2Multipart $r2) {}

    /**
     * HMAC dell'IP con la APP_KEY: permette di riconoscere lo stesso IP
     * senza salvarlo in chiaro. Cambiando APP_KEY gli hash non corrispondono più.
     */
    public static function hashIp(?string $ip): string
    {
        return hash_hmac('sha256', (string) $ip, (string) config('app.key'));
    }

    /** Blocca la richiesta (403) se l'IP è stato bloccato dal gestore. */
    public function ensureNotBlocked(?string $ip): void
    {
        if (app(BanList::class)->isBanned($ip)) {
            abort(Response::HTTP_FORBIDDEN, __('Il caricamento di file da questa connessione è stato bloccato per violazione dei Termini di servizio.'));
        }
    }

    /**
     * Registra una segnalazione. Dopo filedrop.auto_disable_after_reports segnalazioni gravi da connessioni
     * diverse il link si disattiva da solo e il file va in quarantena.
     *
     * @return bool false se da questa connessione il link era già stato segnalato (non cambia nulla)
     */
    public function report(Transfer $transfer, string $reason, ?string $details, ?string $email, ?string $ip): bool
    {
        // Una segnalazione per "connessione": IPv4 /24, IPv6 /48 (App\Support\ClientIp).
        $report = AbuseReport::firstOrCreate(
            ['transfer_uuid' => $transfer->uuid, 'reporter_ip_hash' => self::hashIp(ClientIp::reportBucket($ip))],
            ['reason' => $reason, 'details' => LinkKey::strip($details), 'reporter_email' => $email],
        );
        if (! $report->wasRecentlyCreated) {
            return false;
        }

        $context = ['report' => $report->id, 'transfer' => $transfer->uuid, 'reason' => $report->reason];
        Log::warning('Nuova segnalazione di abuso', $context);
        if (in_array($reason, (array) config('filedrop.hold_min_days_reasons'), true)) {
            // Riga a parte, facile da sorvegliare. Entro un minuto app:preserve-held-transfers mette il file al sicuro
            // in quarantine/, ma il link resta attivo finché l'admin non decide (o si arriva alla soglia qui sotto).
            Log::critical('SEGNALAZIONE CSAM da esaminare: il link è ancora attivo', $context + ['expires_at' => $transfer->expires_at->toIso8601String()]);
        }

        // Si disattiva da solo solo per i motivi gravi (abusi su minori, malware, phishing):
        // per gli altri decide il gestore dall'area admin, così 3 segnalazioni di comodo
        // non bastano a far sparire il file di qualcun altro.
        $threshold = (int) config('filedrop.auto_disable_after_reports');
        $count = AbuseReport::where('transfer_uuid', $transfer->uuid)
            ->where('status', AbuseReport::STATUS_OPEN)
            ->whereIn('reason', (array) config('filedrop.auto_disable_reasons', []))
            ->count();

        $blocked = $threshold > 0 && $count >= $threshold && ! $transfer->isDisabled();
        if ($blocked) {
            // Il file resta su R2 (si può riattivare se le segnalazioni sono infondate) ma è già
            // inaccessibile: si scarica solo con un URL firmato che il server ora rifiuta (410),
            // il bucket non è pubblico e gli URL già emessi scadono entro download_url_ttl_minutes.
            $this->disable($transfer, "Disattivato in automatico dopo {$count} segnalazioni", deleteObject: false);
            app(SecurityLog::class)->record('auto_disabled', $ip, $transfer->uuid, 410);
            // Qualunque sia il motivo, il file cifrato si conserva prima che R2 lo cancelli alla scadenza.
            $this->hold($transfer, $transfer->disabled_reason);
            app(SecurityLog::class)->record('auto_hold', null, $transfer->uuid);
            Log::warning('Transfer disattivato in automatico', ['transfer' => $transfer->uuid, 'reports' => $count]);
        }

        // Un problema con l'avviso non deve far fallire la segnalazione, che è già registrata.
        rescue(fn () => app(ReportAlerts::class)->reported($transfer, $report, $blocked));

        return true;
    }

    /**
     * Disattiva un transfer: la pagina mostra "rimosso" e il download è bloccato.
     * Con $deleteObject elimina anche il file cifrato da R2 (irreversibile).
     */
    public function disable(Transfer $transfer, string $reason, bool $deleteObject): void
    {
        if ($deleteObject && $transfer->isHeld()) {
            throw new \LogicException('Il file è conservato per le autorità: termina prima la conservazione.');
        }

        $transfer->forceFill([
            'disabled_at' => $transfer->disabled_at ?? now(),
            // La richiesta del mittente non si perde se poi l'admin conferma la quarantena: vedi Moderation::falsePositive.
            'disabled_reason' => $transfer->senderAskedDeletion() ? self::DELETE_REQUESTED : mb_substr($reason, 0, 255),
        ])->save();

        if ($deleteObject) {
            try {
                if ($transfer->status === Transfer::STATUS_UPLOADING && $transfer->r2_upload_id) {
                    $this->r2->abort($transfer->object_key, $transfer->r2_upload_id);
                } else {
                    $this->r2->delete($transfer->object_key);
                }
            } catch (\Throwable $e) {
                Log::warning('Eliminazione oggetto R2 non riuscita', ['uuid' => $transfer->uuid, 'error' => $e->getMessage()]);
                throw $e;
            }

            self::recordDeletion($transfer);
        }
    }

    /** Elimina subito file e link (irreversibile). Se R2 non conferma lancia un'eccezione e non cambia nulla. */
    public function destroy(Transfer $transfer): void
    {
        if ($transfer->isHeld()) {
            throw new \LogicException('Il file è conservato per le autorità: termina prima la conservazione.');
        }

        $this->r2->delete($transfer->object_key);

        // Solo in memoria: così le statistiche non lo contano tra i file eliminati dal mittente.
        $transfer->disabled_at ??= now();
        $transfer->delete();
    }

    /** Data di cancellazione per la pagina "Link" dell'admin (solo upload completati). Vale la prima. */
    public static function recordDeletion(Transfer $transfer): void
    {
        if (! $transfer->isReady()) {
            return;
        }

        try {
            DB::table('deleted_transfers')->insertOrIgnore([
                'uuid' => $transfer->uuid,
                'uploaded_at' => $transfer->completed_at ?? $transfer->created_at,
                'deleted_at' => now(),
            ]);
        } catch (\Throwable $e) {
            // Lo storico non deve impedire una cancellazione.
            Log::warning('Storico dei link non aggiornato', ['uuid' => $transfer->uuid, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Conserva il file cifrato per le autorità (art. 14-ter L. 269/1998: almeno 45 giorni).
     *
     * Disattiva il link e segna il transfer come conservato. La copia fuori dalle lifecycle
     * rule la fa app:preserve-held-transfers entro un minuto (con file da 30 GB può durare
     * diversi minuti). Il contenuto non viene mai aperto: il server non ha la chiave.
     */
    public function hold(Transfer $transfer, string $reason): void
    {
        if (! $transfer->isReady()) {
            throw new \LogicException('L\'upload non è completo: non c\'è un file da conservare.');
        }

        $this->disable($transfer, $reason, deleteObject: false);

        if (! $transfer->isHeld()) {
            $transfer->forceFill(['held_at' => now(), 'held_object_key' => null, 'held_error' => null])->save();
        }
    }

    /**
     * Termina la conservazione ed elimina la copia (irreversibile). Il link resta disattivato.
     * Se R2 non risponde lancia un'eccezione e il transfer resta conservato.
     */
    public function releaseHold(Transfer $transfer): void
    {
        if (! $transfer->isHeld()) {
            return;
        }

        // Sempre il percorso calcolato: una copia può essere finita su R2 senza essere stata registrata.
        $this->r2->delete(self::heldKey($transfer));
        if ($transfer->held_object_key === null) {
            $this->r2->delete($transfer->object_key); // non ancora spostato in quarantena
        }
        $transfer->forceFill(['held_at' => null, 'held_object_key' => null, 'held_error' => null])->save();
        self::recordDeletion($transfer);
    }

    /** Percorso della copia: fuori da transfers/, quindi nessuna lifecycle rule la cancella. */
    public static function heldKey(Transfer $transfer): string
    {
        return config('filedrop.hold_prefix').'/'.$transfer->uuid.'/payload.enc';
    }
}

<?php

namespace App\Services;

use App\Models\Transfer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Funzioni comuni per la gestione abusi: hash degli IP, blocco degli uploader,
 * disattivazione dei transfer.
 */
class AbuseGuard
{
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
            'disabled_reason' => mb_substr($reason, 0, 255),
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

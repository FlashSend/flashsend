<?php

namespace App\Services;

use App\Jobs\DeleteStoredObject;
use App\Models\FileRequest;
use App\Models\Transfer;
use Aws\Exception\AwsException;
use Illuminate\Support\Facades\Log;

/**
 * Chiusura degli upload multipart che non arrivano in fondo: annullati dall'utente, fermi, abbandonati o
 * mai partiti. Restituisce quota e posto nella richiesta di file e non lascia nulla su R2.
 */
class UploadLifecycle
{
    public function __construct(
        private readonly R2Multipart $r2,
        private readonly UploadQuota $quota,
    ) {}

    /**
     * Annulla un upload in corso: abort su R2, restituzione della quota non usata, posto libero nella
     * richiesta di file, record eliminato.
     *
     * @return int|null byte di quota restituiti; null se nel frattempo l'upload è stato completato (il file resta)
     */
    public function cancel(Transfer $transfer): ?int
    {
        $uploaded = 0;
        try {
            if ($transfer->r2_upload_id) {
                $uploaded = $this->r2->uploadedBytes($transfer->object_key, $transfer->r2_upload_id);
            }
        } catch (\Throwable) {
            // Se non sappiamo quanto è stato caricato, non restituiamo nulla (prudenza).
            $uploaded = PHP_INT_MAX;
        }

        try {
            if ($transfer->r2_upload_id) {
                $this->r2->abort($transfer->object_key, $transfer->r2_upload_id);
            }
        } catch (AwsException $e) {
            // Non bloccante: app:prune-transfers e la lifecycle rule "abort incomplete multipart" ci riprovano.
            Log::warning('AbortMultipartUpload fallito', ['uuid' => $transfer->uuid, 'error' => $e->getAwsErrorCode()]);
        }

        // Solo se è ancora in corso: un "complete" arrivato nel frattempo ha già dato il link al mittente.
        $deleted = Transfer::whereKey($transfer->uuid)->where('status', Transfer::STATUS_UPLOADING)->delete();
        if ($deleted === 0) {
            // Se il record non c'è più lo ha già annullato un'altra richiesta, che ha restituito quota e posto.
            return Transfer::whereKey($transfer->uuid)->exists() ? null : 0;
        }

        $released = $this->quota->releaseUnused($transfer->uuid, $uploaded);
        $this->freeRequestSlot($transfer->request_uuid);

        return $released;
    }

    /**
     * L'upload non è mai partito: annulla quanto già fatto da init. Ogni passo è indipendente e nessuno lancia
     * eccezioni, così arriva a chi chiama l'errore originale.
     *
     * @param  array<int, string>  $quotaKeys
     */
    public function rollback(string $uuid, string $objectKey, ?string $uploadId, array $quotaKeys, int $size, ?string $requestUuid): void
    {
        $steps = [
            'record' => fn () => Transfer::whereKey($uuid)->delete(),
            'multipart' => fn () => $uploadId === null ? null : $this->r2->abort($objectKey, $uploadId),
            'quota' => fn () => $this->quota->release($quotaKeys, $size),
            'prenotazione' => fn () => $this->quota->settle($uuid),
            'richiesta' => fn () => $this->freeRequestSlot($requestUuid),
        ];

        foreach ($steps as $step => $undo) {
            try {
                $undo();
            } catch (\Throwable $e) {
                Log::warning('Annullamento di init non completo', ['uuid' => $uuid, 'passo' => $step, 'error' => $e->getMessage()]);
            }
        }
    }

    /** File completato su R2 ma il cui record è stato annullato nel frattempo: non lo può più usare nessuno. */
    public function discardCompleted(Transfer $transfer): void
    {
        try {
            $this->r2->delete($transfer->object_key);
        } catch (\Throwable $e) {
            Log::warning('File senza record non eliminato, si ritenta in coda', ['uuid' => $transfer->uuid, 'error' => $e->getMessage()]);
            DeleteStoredObject::dispatch($transfer->object_key);
        }

        $this->quota->settle($transfer->uuid);
    }

    private function freeRequestSlot(?string $requestUuid): void
    {
        if ($requestUuid !== null) {
            FileRequest::whereKey($requestUuid)->where('uploads_count', '>', 0)->decrement('uploads_count');
        }
    }
}

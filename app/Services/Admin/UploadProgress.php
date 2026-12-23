<?php

namespace App\Services\Admin;

use App\Models\Transfer;
use App\Services\R2Multipart;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Avanzamento degli upload in corso, per l'area admin.
 *
 * Si legge da R2 (ListParts: le parti già arrivate, nessun byte trasferito) solo quando un
 * amministratore preme "Aggiorna": una richiesta di classe A, pochi millesimi di centesimo.
 * L'ultima lettura resta in cache per mostrarla alle visite successive, con la sua ora.
 * Nessun dato personale: solo byte, numero di parti e orari.
 */
class UploadProgress
{
    /** Senza nuove parti da tanto: l'upload è fermo (chiuso, in pausa o rete persa). */
    public const STALLED_MINUTES = 10;

    private const TTL_DAYS = 3;

    public function __construct(private R2Multipart $r2) {}

    public static function applies(?Transfer $t): bool
    {
        return $t !== null && $t->status === Transfer::STATUS_UPLOADING && $t->r2_upload_id && $t->object_key;
    }

    /**
     * Ultima lettura salvata, o null se nessuno ha mai premuto "Aggiorna".
     *
     * @return array{bytes:int, parts:int, size:int, percent:float, checked_at:int, last_part_at:?int, stalled:bool}|null
     */
    public function last(Transfer $t): ?array
    {
        $r = Cache::get($this->key($t));

        return is_array($r) ? $r + ['stalled' => $this->stalled($r)] : null;
    }

    /** Legge da R2 e salva. Null se R2 non risponde (il motivo va nel log, senza dati del file). */
    public function refresh(Transfer $t): ?array
    {
        if (! self::applies($t)) {
            return null;
        }

        try {
            $parts = $this->r2->listParts($t->object_key, $t->r2_upload_id);
        } catch (\Throwable $e) {
            Log::warning('Avanzamento upload: lettura da R2 non riuscita', ['error' => $e::class]);

            return null;
        }

        $bytes = array_sum(array_column($parts, 'Size'));
        $times = array_filter(array_column($parts, 'Modified'));
        $size = max(1, (int) $t->size_bytes);
        $r = [
            'bytes' => $bytes,
            'parts' => count($parts),
            'size' => $size,
            'percent' => min(100, round($bytes / $size * 100, 1)),
            'checked_at' => now()->getTimestamp(),
            'last_part_at' => $times ? max($times) : null,
        ];
        Cache::put($this->key($t), $r, now()->addDays(self::TTL_DAYS));

        return $r + ['stalled' => $this->stalled($r)];
    }

    private function stalled(array $r): bool
    {
        $since = $r['last_part_at'] ?? null;

        return $since !== null && $r['checked_at'] - $since >= self::STALLED_MINUTES * 60;
    }

    private function key(Transfer $t): string
    {
        return 'admin:upload-progress:'.$t->uuid;
    }
}

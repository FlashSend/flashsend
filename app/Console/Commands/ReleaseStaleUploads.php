<?php

namespace App\Console\Commands;

use App\Models\Transfer;
use App\Services\R2Multipart;
use App\Services\SecurityLog;
use App\Services\UploadLifecycle;
use App\Services\UploadQuota;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Upload multipart fermi: restituisce la quota prenotata e mai usata, annulla quelli mai iniziati.
 *
 * init prenota sulla quota giornaliera i byte dichiarati. Senza questo comando bastava
 * dichiarare 4 file da 30 GB, senza caricare nulla, per esaurire la quota giornaliera del sito fino
 * a mezzanotte. Ogni 10 minuti (routes/console.php) per ogni upload in corso da più di
 * filedrop.stale_upload_minutes si leggono i byte già su R2 (ListParts): se non sono
 * aumentati in quel tempo:
 *  - se non è mai arrivata una parte, l'upload viene annullato come con "Annulla";
 *  - se qualche parte c'è già, la quota non usata torna disponibile ma l'upload resta, così chi l'ha
 *    messo in pausa può riprenderlo. Dopo filedrop.pending_ttl_hours lo elimina app:prune-transfers.
 */
class ReleaseStaleUploads extends Command
{
    protected $signature = 'app:release-stale-uploads {--dry-run : Mostra cosa verrebbe annullato}';

    protected $description = 'Restituisce la quota non usata degli upload fermi e annulla quelli mai iniziati';

    public function handle(R2Multipart $r2, UploadQuota $quota, UploadLifecycle $uploads, SecurityLog $log): int
    {
        $minutes = max(5, (int) config('filedrop.stale_upload_minutes', 30));
        $now = now()->getTimestamp();
        $cancelled = 0;
        $parked = 0;

        Transfer::query()
            ->where('status', Transfer::STATUS_UPLOADING)
            ->whereNotNull('r2_upload_id')
            ->where('created_at', '<', now()->subMinutes($minutes))
            ->chunkById(100, function ($transfers) use ($r2, $quota, $uploads, $log, $minutes, $now, &$cancelled, &$parked) {
                foreach ($transfers as $transfer) {
                    if ($quota->isParked($transfer->uuid)) {
                        continue; // quota già restituita, aspetta che l'utente riprenda
                    }

                    try {
                        $bytes = $r2->uploadedBytes($transfer->object_key, $transfer->r2_upload_id);
                    } catch (\Throwable $e) {
                        $this->warn("R2 ({$transfer->uuid}): {$e->getMessage()}");

                        continue;
                    }

                    $key = 'upload-progress:'.$transfer->uuid;
                    $seen = Cache::get($key);

                    if (! is_array($seen)) {
                        // Prima lettura: il punto di partenza è la creazione dell'upload.
                        $seen = ['bytes' => 0, 'at' => $transfer->created_at->getTimestamp()];
                    }

                    if ($bytes > $seen['bytes']) {
                        Cache::put($key, ['bytes' => $bytes, 'at' => $now], now()->addDays(2));

                        continue; // sta andando avanti
                    }

                    if ($now - (int) $seen['at'] < $minutes * 60) {
                        Cache::put($key, $seen, now()->addDays(2));

                        continue;
                    }

                    if ($this->option('dry-run')) {
                        $this->line("  [dry-run] {$transfer->uuid}  fermo con ".number_format($bytes).' byte');

                        continue;
                    }

                    if ($bytes > 0) {
                        $released = $quota->park($transfer->uuid, $bytes);
                        $log->record('upload_parked', null, $transfer->uuid);
                        $this->line("  {$transfer->uuid}: in pausa, ".number_format($released).' byte di quota restituiti');
                        $parked++;

                        continue;
                    }

                    $released = $uploads->cancel($transfer);
                    Cache::forget($key);
                    if ($released === null) {
                        continue; // completato proprio adesso
                    }
                    $log->record('upload_stalled', null, $transfer->uuid);
                    $this->line("  {$transfer->uuid}: annullato, ".number_format($released).' byte di quota restituiti');
                    $cancelled++;
                }
            }, 'uuid');

        $this->info("Upload fermi annullati: {$cancelled}. In pausa, da riprendere: {$parked}.");

        return self::SUCCESS;
    }
}

<?php

namespace App\Services;

use App\Models\AbuseReport;
use App\Models\BlockedUploader;
use App\Models\Feedback;
use App\Models\FileRequest;
use App\Models\Transfer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Statistiche del sito per l'area admin.
 *
 * Privacy: qui non entrano mai nomi di file (sono cifrati nel browser) né IP.
 * I contatori giornalieri sono solo numeri (quanti transfer, quanti byte, quanti download),
 * salvati nella cache (CACHE_STORE=database) con una chiave per giorno: restano anche
 * dopo che app:prune-transfers ha cancellato i transfer scaduti.
 */
class SiteStats
{
    public const METRICS = ['transfers_created', 'bytes_created', 'parts_created', 'transfers_completed', 'bytes_completed', 'downloads', 'requests_created', 'request_uploads', 'early_deletes'];

    /** Per quanti giorni si tengono i contatori giornalieri. */
    private const KEEP_DAYS = 400;

    public static function timezone(): string
    {
        return (string) config('filedrop.quota_timezone', 'Europe/Rome');
    }

    public static function day(?Carbon $at = null): string
    {
        return ($at ?? now())->copy()->timezone(self::timezone())->format('Y-m-d');
    }

    private static function key(string $day, string $metric): string
    {
        return "stats:{$day}:{$metric}";
    }

    /** Incrementa un contatore di oggi. Non lancia mai eccezioni: le statistiche non devono rompere upload e download. */
    public function record(string $metric, int $by = 1): void
    {
        if ($by <= 0) {
            return;
        }

        try {
            $key = self::key(self::day(), $metric);
            Cache::add($key, 0, now()->addDays(self::KEEP_DAYS));
            Cache::increment($key, $by);
        } catch (\Throwable $e) {
            Log::warning('Statistiche: contatore non aggiornato', ['metric' => $metric, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Serie giornaliera degli ultimi $days giorni (il più vecchio per primo).
     * Per i transfer ancora nel database si usa il massimo tra contatore e conteggio reale,
     * così i giorni prima dell'installazione dell'area admin non risultano vuoti.
     *
     * @return array<string, array<string, int>>
     */
    public function daily(int $days = 30): array
    {
        $tz = self::timezone();
        $today = now($tz)->startOfDay();
        $series = [];

        for ($i = $days - 1; $i >= 0; $i--) {
            $day = $today->copy()->subDays($i)->format('Y-m-d');
            $keys = array_map(fn ($m) => self::key($day, $m), self::METRICS);
            $values = Cache::many($keys);
            $series[$day] = array_combine(self::METRICS, array_map(fn ($k) => (int) ($values[$k] ?? 0), $keys));
        }

        $from = $today->copy()->subDays($days - 1)->utc();
        Transfer::query()
            ->where('created_at', '>=', $from)
            ->select(['created_at', 'completed_at', 'size_bytes', 'status'])
            ->orderBy('created_at')
            ->chunk(1000, function ($rows) use (&$series, $tz) {
                $created = [];
                $completed = [];
                foreach ($rows as $t) {
                    $d = $t->created_at->copy()->timezone($tz)->format('Y-m-d');
                    $created[$d]['n'] = ($created[$d]['n'] ?? 0) + 1;
                    $created[$d]['b'] = ($created[$d]['b'] ?? 0) + $t->size_bytes;
                    if ($t->status === Transfer::STATUS_READY && $t->completed_at) {
                        $c = $t->completed_at->copy()->timezone($tz)->format('Y-m-d');
                        $completed[$c]['n'] = ($completed[$c]['n'] ?? 0) + 1;
                        $completed[$c]['b'] = ($completed[$c]['b'] ?? 0) + $t->size_bytes;
                    }
                }
                foreach ($created as $d => $v) {
                    if (isset($series[$d])) {
                        $series[$d]['transfers_created'] = max($series[$d]['transfers_created'], $v['n']);
                        $series[$d]['bytes_created'] = max($series[$d]['bytes_created'], $v['b']);
                    }
                }
                foreach ($completed as $d => $v) {
                    if (isset($series[$d])) {
                        $series[$d]['transfers_completed'] = max($series[$d]['transfers_completed'], $v['n']);
                        $series[$d]['bytes_completed'] = max($series[$d]['bytes_completed'], $v['b']);
                    }
                }
            });

        return $series;
    }

    /** Somma di una metrica dal primo giorno del mese corrente a oggi. */
    public function monthTotal(string $metric): int
    {
        $tz = self::timezone();
        $start = now($tz)->startOfMonth();
        $keys = [];
        for ($d = $start->copy(); $d->lte(now($tz)); $d->addDay()) {
            $keys[] = self::key($d->format('Y-m-d'), $metric);
        }

        return (int) array_sum(array_map('intval', Cache::many($keys)));
    }

    /** Tutti i numeri mostrati nella dashboard. */
    public function overview(): array
    {
        $now = now();

        $active = Transfer::query()->where('status', Transfer::STATUS_READY)->whereNull('disabled_at')->where('expires_at', '>', $now);
        $storedBytes = app(StorageBrake::class)->storedBytes();
        $uploadingBytes = (int) Transfer::query()->where('status', Transfer::STATUS_UPLOADING)->sum('size_bytes');

        $todayStart = now(self::timezone())->startOfDay()->utc();
        $weekStart = now(self::timezone())->startOfDay()->subDays(6)->utc();

        $sizeBuckets = [
            '< 100 MB' => [0, 100 * 1024 ** 2],
            '100 MB – 1 GB' => [100 * 1024 ** 2, 1024 ** 3],
            '1 – 10 GB' => [1024 ** 3, 10 * 1024 ** 3],
            '> 10 GB' => [10 * 1024 ** 3, PHP_INT_MAX],
        ];
        $sizes = [];
        foreach ($sizeBuckets as $label => [$min, $max]) {
            $sizes[$label] = (clone $active)->where('size_bytes', '>=', $min)->where('size_bytes', '<', $max)->count();
        }

        $activeCount = (clone $active)->count();

        return [
            'active' => $activeCount,
            'active_protected' => (clone $active)->whereNotNull('password_hash')->count(),
            'active_download_limited' => (clone $active)->whereNotNull('max_downloads')->count(),
            'active_downloads' => (int) (clone $active)->sum('download_count'),
            'active_downloaded' => (clone $active)->whereNotNull('first_downloaded_at')->count(),
            'active_from_requests' => (clone $active)->whereNotNull('request_uuid')->count(),
            'active_by_days' => collect(config('filedrop.expiry_days'))->mapWithKeys(fn (int $d) => [
                $d => (clone $active)->where('object_key', 'like', config('filedrop.key_prefix')."/{$d}d/%")->count(),
            ])->all(),
            'storage_brake' => app(StorageBrake::class)->active(),
            'uploading' => Transfer::query()->where('status', Transfer::STATUS_UPLOADING)->count(),
            'expired_waiting' => Transfer::query()->where('expires_at', '<=', $now)->count(),
            'disabled' => Transfer::query()->whereNotNull('disabled_at')->count(),
            'sizes' => $sizes,
            'stored_bytes' => $storedBytes,
            'uploading_bytes' => $uploadingBytes,
            'uploaders_today' => Transfer::query()->where('created_at', '>=', $todayStart)->whereNotNull('uploader_ip_hash')->distinct()->count('uploader_ip_hash'),
            'uploaders_week' => Transfer::query()->where('created_at', '>=', $weekStart)->whereNotNull('uploader_ip_hash')->distinct()->count('uploader_ip_hash'),
            'blocked_uploaders' => BlockedUploader::active()->count(),
            'reports_open' => AbuseReport::query()->where('status', AbuseReport::STATUS_OPEN)->count(),
            'reports_30d' => AbuseReport::query()->where('created_at', '>=', $now->copy()->subDays(30))->count(),
            'requests_open' => FileRequest::query()->whereNull('closed_at')->where('expires_at', '>', $now)->whereColumn('uploads_count', '<', 'max_uploads')->count(),
            'requests_30d' => FileRequest::query()->where('created_at', '>=', $now->copy()->subDays(30))->count(),
            'requests_uploads' => (int) FileRequest::query()->sum('uploads_count'),
            'traffic' => app(TrafficCap::class)->status(),
            'feedback_new' => Feedback::query()->whereNull('handled_at')->count(),
        ];
    }

    /**
     * Feedback 👍/👎 (anonimi, senza IP né legame col file).
     *
     * @return array{days: array<int, array{up: int, down: int}>, by_context: array<string, array{up: int, down: int}>, comments: \Illuminate\Support\Collection}
     */
    public function feedback(): array
    {
        $days = [];
        foreach ([7, 30] as $d) {
            $q = Feedback::query()->where('created_at', '>=', now()->subDays($d));
            $days[$d] = ['up' => (clone $q)->where('positive', true)->count(), 'down' => (clone $q)->where('positive', false)->count()];
        }

        $byContext = [];
        Feedback::query()->where('created_at', '>=', now()->subDays(30))
            ->selectRaw('context, positive, COUNT(*) AS n')->groupBy('context', 'positive')->get()
            ->each(function ($row) use (&$byContext) {
                $byContext[$row->context][$row->positive ? 'up' : 'down'] = (int) $row->n;
            });

        return [
            'days' => $days,
            'by_context' => $byContext,
            'comments' => Feedback::query()->whereNotNull('comment')->latest()->limit(30)->get(),
        ];
    }

    /**
     * Stima dei costi R2 del mese. Spazio: quanto costerebbe un mese intero con
     * l'occupazione attuale. Operazioni: contatori del mese corrente.
     */
    public function costEstimate(int $storedBytes): array
    {
        $p = config('admin.r2_pricing');
        $gb = $storedBytes / 1024 ** 3;

        // Classe A: CreateMultipartUpload + una PUT per parte + CompleteMultipartUpload.
        $classA = $this->monthTotal('parts_created') + 2 * $this->monthTotal('transfers_created');
        // Classe B: un GET per download (il browser scarica il file intero con un solo URL firmato).
        $classB = $this->monthTotal('downloads');

        $storageCost = max(0, $gb - $p['free_storage_gb']) * $p['storage_gb_month'];
        $aCost = max(0, $classA - $p['free_class_a']) / 1_000_000 * $p['class_a_per_million'];
        $bCost = max(0, $classB - $p['free_class_b']) / 1_000_000 * $p['class_b_per_million'];

        return [
            'gb' => $gb,
            'storage_cost' => $storageCost,
            'storage_cost_no_free' => $gb * $p['storage_gb_month'],
            'class_a' => $classA,
            'class_b' => $classB,
            'ops_cost' => $aCost + $bCost,
            'total' => $storageCost + $aCost + $bCost,
            'pricing' => $p,
        ];
    }

    /** Formato italiano senza intl (come Transfer::humanSize). */
    public static function bytes(int|float $bytes, int $decimals = 1): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $bytes = max(0, $bytes);
        $i = $bytes > 0 ? min(count($units) - 1, (int) floor(log($bytes, 1024))) : 0;

        return number_format($bytes / (1024 ** $i), $i === 0 ? 0 : $decimals, ',', '.').' '.$units[$i];
    }

    public static function money(float $usd): string
    {
        return '$ '.number_format($usd, 2, ',', '.');
    }

    public static function int(int $n): string
    {
        return number_format($n, 0, ',', '.');
    }
}

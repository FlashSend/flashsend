<?php

namespace App\Services;

use App\Jobs\DeleteStoredObject;
use App\Models\Transfer;
use App\Support\PrimaryInstallation;
use Illuminate\Support\Facades\Cache;

/**
 * Confronta R2 con il database: file "orfani" (su R2 ma senza transfer) e upload multipart
 * abbandonati. Considera solo ciò che ha più di MIN_AGE_HOURS ore, per non toccare un upload
 * che si sta concludendo. In quarantine/ segnala e basta: non elimina mai nulla.
 */
class StorageReconciler
{
    public const REPORT = 'storage:report';

    private const MIN_AGE_HOURS = 24;

    private const SAMPLE = 100;

    public function __construct(private readonly R2Multipart $r2) {}

    /**
     * @return array{at:int, objects:int, bytes:int, orphans:int, orphan_bytes:int, uploads:int, quarantine_orphans:int, sample:array<int,string>, deleted:bool}
     */
    public function run(bool $delete = false): array
    {
        if ($delete && ! PrimaryInstallation::confirmed()) {
            throw new \RuntimeException('Eliminazione degli orfani rifiutata: questo computer non è l\'installazione principale (php artisan app:set-primary).');
        }

        $limit = now()->subHours(self::MIN_AGE_HOURS)->getTimestamp();
        $prefix = config('filedrop.key_prefix').'/';
        $report = ['at' => time(), 'objects' => 0, 'bytes' => 0, 'orphans' => 0, 'orphan_bytes' => 0, 'uploads' => 0, 'quarantine_orphans' => 0, 'sample' => [], 'deleted' => $delete];

        foreach ([$prefix, config('filedrop.hold_prefix').'/'] as $where) {
            foreach ($this->r2->listObjects($where) as $page) {
                $known = Transfer::whereIn('object_key', array_column($page, 'key'))->pluck('object_key')->flip();

                foreach ($page as $object) {
                    $report['objects']++;
                    $report['bytes'] += $object['size'];

                    if (isset($known[$object['key']]) || $object['modified'] > $limit) {
                        continue;
                    }
                    if ($where !== $prefix) {
                        $report['quarantine_orphans']++;

                        continue;
                    }

                    $report['orphans']++;
                    $report['orphan_bytes'] += $object['size'];
                    if (count($report['sample']) < self::SAMPLE) {
                        $report['sample'][] = $object['key'];
                    }
                    if ($delete) {
                        DeleteStoredObject::dispatch($object['key']);
                    }
                }
            }
        }

        foreach ($this->r2->listMultipartUploads($prefix) as $page) {
            $known = Transfer::whereIn('r2_upload_id', array_column($page, 'upload_id'))->pluck('r2_upload_id')->flip();

            foreach ($page as $upload) {
                if (isset($known[$upload['upload_id']]) || $upload['initiated'] > $limit) {
                    continue;
                }
                $report['uploads']++;
                if ($delete) {
                    $this->r2->abort($upload['key'], $upload['upload_id']);
                }
            }
        }

        Cache::forever(self::REPORT, $report);

        return $report;
    }

    /** Ultimo controllo, null se non è mai stato fatto. */
    public static function lastReport(): ?array
    {
        $report = Cache::get(self::REPORT);

        return is_array($report) ? $report : null;
    }
}

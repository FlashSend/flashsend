<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Stato di database, coda, scheduler e R2. Usato da /health e dalla panoramica dell'admin. */
class HealthCheck
{
    public const HEARTBEAT = 'health:scheduler';

    public function __construct(private readonly R2Multipart $r2) {}

    /** @return array<string, array{ok: bool, info: string}> */
    public function run(): array
    {
        return [
            'database' => $this->check(function () {
                DB::select('select 1');

                return [true, 'raggiungibile'];
            }),
            'scheduler' => $this->check(function () {
                $last = (int) Cache::get(self::HEARTBEAT, 0);
                $age = time() - $last;

                // Le operazioni lunghe possono far saltare qualche minuto.
                return [$last > 0 && $age < 600, $last > 0 ? 'ultimo avvio '.max(0, intdiv($age, 60)).' min fa' : 'mai avviato'];
            }),
            'queue' => $this->check(function () {
                $oldest = DB::table('jobs')->whereNull('reserved_at')->where('available_at', '<=', time())->min('available_at');
                $age = $oldest ? time() - (int) $oldest : 0;
                $failed = DB::table('failed_jobs')->count();

                return [$age < 1800, DB::table('jobs')->count().' in coda, '.$failed.' falliti'];
            }),
            'storage' => $this->check(function () {
                // In cache 5 minuti: chi interroga /health non genera operazioni su R2.
                $ok = Cache::remember('health:r2', 300, function () {
                    try {
                        $this->r2->size('health-check');

                        return 'ok';
                    } catch (\Throwable) {
                        return 'error';
                    }
                });

                return [$ok === 'ok', $ok === 'ok' ? 'raggiungibile' : 'non risponde'];
            }),
        ];
    }

    private function check(callable $probe): array
    {
        try {
            [$ok, $info] = $probe();
        } catch (\Throwable) {
            [$ok, $info] = [false, 'controllo non riuscito'];
        }

        return ['ok' => $ok, 'info' => $info];
    }
}

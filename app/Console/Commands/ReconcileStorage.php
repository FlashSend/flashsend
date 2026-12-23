<?php

namespace App\Console\Commands;

use App\Services\StorageReconciler;
use Illuminate\Console\Command;

/** Cerca su R2 file e upload che non sono nel database. Senza --delete fa solo l'elenco. */
class ReconcileStorage extends Command
{
    protected $signature = 'app:reconcile-storage {--delete : Elimina gli orfani trovati (mai quelli in quarantena)}';

    protected $description = 'Confronta i file su R2 con il database e segnala gli orfani';

    public function handle(StorageReconciler $reconciler): int
    {
        $r = $reconciler->run((bool) $this->option('delete'));

        $this->info(sprintf('%d file su R2 (%d byte). Orfani: %d (%d byte), upload abbandonati: %d, senza record in quarantena: %d.',
            $r['objects'], $r['bytes'], $r['orphans'], $r['orphan_bytes'], $r['uploads'], $r['quarantine_orphans']));
        foreach ($r['sample'] as $key) {
            $this->line('  '.$key);
        }
        $this->line($r['deleted'] ? 'Eliminazione avviata.' : 'Solo elenco: nulla è stato eliminato.');

        return self::SUCCESS;
    }
}

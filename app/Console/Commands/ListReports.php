<?php

namespace App\Console\Commands;

use App\Models\AbuseReport;
use App\Models\BlockedUploader;
use Illuminate\Console\Command;

/**
 * Elenco delle segnalazioni di abuso.
 *
 *   php artisan app:reports              (solo aperte)
 *   php artisan app:reports --all
 *   php artisan app:reports --resolve=12 (chiude la segnalazione 12 senza toccare il link)
 *   php artisan app:reports --unblock-all (rimuove tutti i blocchi IP)
 */
class ListReports extends Command
{
    protected $signature = 'app:reports
                            {--all : Mostra anche quelle chiuse}
                            {--resolve= : Chiude la segnalazione con questo ID}
                            {--unblock-all : Rimuove tutti gli IP bloccati}';

    protected $description = 'Mostra le segnalazioni di abuso ricevute';

    public function handle(): int
    {
        if ($id = $this->option('resolve')) {
            $n = AbuseReport::whereKey($id)->update(['status' => AbuseReport::STATUS_RESOLVED, 'resolved_at' => now()]);
            $n ? $this->info("Segnalazione {$id} chiusa.") : $this->error("Segnalazione {$id} non trovata.");

            return $n ? self::SUCCESS : self::FAILURE;
        }

        if ($this->option('unblock-all')) {
            $this->info('IP sbloccati: '.BlockedUploader::query()->delete());

            return self::SUCCESS;
        }

        $reports = AbuseReport::with('transfer')
            ->when(! $this->option('all'), fn ($q) => $q->where('status', AbuseReport::STATUS_OPEN))
            ->latest()
            ->limit(200)
            ->get();

        if ($reports->isEmpty()) {
            $this->info('Nessuna segnalazione'.($this->option('all') ? '.' : ' aperta.'));

            return self::SUCCESS;
        }

        $this->table(
            ['ID', 'Data', 'Transfer', 'Motivo', 'Stato link', 'Email', 'Dettagli'],
            $reports->map(fn (AbuseReport $r) => [
                $r->id,
                $r->created_at->timezone('Europe/Rome')->format('d/m H:i'),
                $r->transfer_uuid,
                $r->reasonLabel().($r->status === AbuseReport::STATUS_RESOLVED ? ' (chiusa)' : ''),
                match (true) {
                    ! $r->transfer => 'scaduto',
                    $r->transfer->isDisabled() => 'DISATTIVATO',
                    default => 'attivo',
                },
                $r->reporter_email ?? '—',
                mb_strimwidth((string) $r->details, 0, 60, '…'),
            ])->all(),
        );

        $this->line('Per rimuovere un link: php artisan app:disable-transfer <transfer> [--block]');

        return self::SUCCESS;
    }
}

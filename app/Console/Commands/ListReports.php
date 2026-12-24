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
 *   php artisan app:reports --resolve=12 (chiude la segnalazione 12 senza toccare il link; per abusi su minori si decide dall'admin)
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
            return $this->resolve($id);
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

    private function resolve(string $id): int
    {
        $report = AbuseReport::with('transfer')->find($id);
        if (! $report) {
            $this->error("Segnalazione {$id} non trovata.");

            return self::FAILURE;
        }

        // L'esito già deciso nell'admin (es. falso positivo) non si sovrascrive.
        if ($report->status !== AbuseReport::STATUS_OPEN) {
            $this->info("Segnalazione {$id} già chiusa.");

            return self::SUCCESS;
        }

        // Chiusa da qui, il file non sarebbe più conservato oltre la scadenza (Transfer::scopeToPreserve).
        if (in_array($report->reason, (array) config('filedrop.hold_min_days_reasons'), true) && $report->transfer && ! $report->transfer->isHeld()) {
            $this->error('È una segnalazione per abusi su minori da esaminare: gestisci il caso dalla pagina Segnalazioni dell\'admin.');

            return self::FAILURE;
        }

        $report->forceFill(['status' => AbuseReport::STATUS_RESOLVED, 'resolution' => 'closed', 'resolved_at' => now()])->save();
        $this->info("Segnalazione {$id} chiusa.");

        return self::SUCCESS;
    }
}

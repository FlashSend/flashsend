<?php

namespace App\Services\Admin;

use App\Jobs\SendAdminAlert;
use App\Models\AbuseReport;
use App\Models\Transfer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Avviso al titolare quando arriva una segnalazione. Passa da Telegram, quindi dice solo il motivo e lo stato del
 * link: mai il link o il suo codice, la descrizione, l'email o l'IP di chi segnala, né l'indirizzo dell'area admin.
 */
class ReportAlerts
{
    /** Avvisi all'ora, separati: una raffica di segnalazioni qualsiasi non deve nascondere quelle per abusi su minori. */
    private const PER_HOUR = ['urgent' => 30, 'other' => 10];

    public function __construct(private readonly TelegramAlerts $telegram) {}

    public function reported(Transfer $transfer, AbuseReport $report, bool $justBlocked): void
    {
        if (! $this->telegram->enabled()) {
            return;
        }

        $kind = in_array($report->reason, (array) config('filedrop.hold_min_days_reasons'), true) ? 'urgent' : 'other';

        // Più segnalazioni dello stesso link: un avviso all'ora, più quello del blocco automatico.
        if (! Cache::add("report-alert:{$transfer->uuid}:{$kind}", 1, 3600) && ! $justBlocked) {
            return;
        }

        $count = RateLimiter::hit("report-alert:{$kind}", 3600);
        if ($count > self::PER_HOUR[$kind] + 1) {
            return;
        }

        SendAdminAlert::dispatch($count > self::PER_HOUR[$kind]
            ? $this->title($kind)."stanno arrivando molte segnalazioni.\nPer un'ora non mando altri avvisi di questo tipo: controlla l'area admin."
            : $this->text($transfer, $report, $kind, $justBlocked));
    }

    private function text(Transfer $transfer, AbuseReport $report, string $kind, bool $justBlocked): string
    {
        $state = match (true) {
            $justBlocked => 'Dopo più segnalazioni il link si è bloccato da solo e il file va in quarantena.',
            ! $transfer->isAvailable() => 'Il link non è più scaricabile.',
            $kind === 'urgent' => 'Il file si mette al sicuro da solo, ma il link resta attivo finché non decidi.',
            default => 'Il link è ancora attivo.',
        };

        return $this->title($kind)."nuova segnalazione.\nMotivo: {$report->reasonLabel()}.\n{$state}\nApri l'area admin, pagina \"Abusi e quarantena\".";
    }

    private function title(string $kind): string
    {
        return ($kind === 'urgent' ? '🚨 URGENTE, ' : '⚠️ ').config('filedrop.brand').': ';
    }
}

<?php

namespace App\Services\Admin;

use App\Models\AbuseReport;
use App\Models\Transfer;
use App\Services\AbuseGuard;
use App\Services\BanList;
use App\Services\SecurityLog;
use Illuminate\Support\Facades\Log;

/**
 * Azioni dell'admin su un transfer. Ogni metodo restituisce il messaggio da mostrare e scrive
 * nel registro delle azioni, anche quando l'azione viene rifiutata.
 */
class Moderation
{
    public function __construct(
        private readonly AbuseGuard $abuse,
        private readonly AuditLog $audit,
        private readonly SecurityLog $security,
        private readonly BanList $bans,
    ) {}

    public function disable(Transfer $t, string $reason): string
    {
        $this->abuse->disable($t, $reason, deleteObject: false);
        $this->done('disable', 'admin_disable', $t, ['motivo' => $reason]);

        return 'Link disattivato. Il file resta su R2 fino alla scadenza.';
    }

    public function hold(Transfer $t, string $reason): string
    {
        if (! $t->isReady()) {
            return $this->refuse('hold', $t, 'L\'upload non è completo: non c\'è un file da conservare.');
        }

        $this->abuse->hold($t, $reason);
        $this->closeReports($t->uuid, 'quarantined');
        $this->done('hold', 'admin_hold', $t, ['motivo' => $reason]);

        return 'Link disattivato e file in quarantena: non si cancella alla scadenza.';
    }

    public function enable(Transfer $t): string
    {
        if ($t->isHeld()) {
            return $this->refuse('enable', $t, 'Il file è in quarantena: usa "Falso positivo" per riattivare il link.');
        }

        $t->forceFill(['disabled_at' => null, 'disabled_reason' => null])->save();
        $this->done('enable', null, $t);

        return 'Link riattivato.';
    }

    /** Segnalazione infondata: la chiude, toglie la quarantena e riattiva il link. */
    public function falsePositive(string $uuid, ?Transfer $t): string
    {
        $closed = $this->closeReports($uuid, 'false_positive');
        // Anche quelle già chiuse in altro modo: non devono più impedire la cancellazione.
        AbuseReport::where('transfer_uuid', $uuid)->update(['resolution' => 'false_positive']);

        // Chi l'ha caricato aveva già chiesto di eliminarlo: il link non si riattiva, si cancella tutto.
        if ($t?->senderAskedDeletion()) {
            $this->audit->record('false_positive', $uuid, ['segnalazioni' => $closed]);

            return 'Segnalazione archiviata. Il mittente aveva chiesto di eliminare il file. '.$this->destroy($t);
        }

        if ($t && ($t->isDisabled() || $t->isHeld())) {
            // Il file resta dov'è: se è in quarantine/ lo elimina il job alla scadenza del link.
            $t->forceFill(['held_at' => null, 'held_object_key' => null, 'held_error' => null, 'disabled_at' => null, 'disabled_reason' => null])->save();
        }
        $this->audit->record('false_positive', $uuid, ['segnalazioni' => $closed]);

        return match (true) {
            $t === null => 'Segnalazione archiviata. Il link non esiste più.',
            $t->isExpired() => 'Segnalazione archiviata. Il link è già scaduto e verrà cancellato a breve.',
            default => 'Segnalazione archiviata: il link è attivo.',
        };
    }

    /** Chiude le segnalazioni senza toccare il link. */
    public function close(string $uuid, ?Transfer $t): string
    {
        if ($t && ($why = $this->deletionBlockedBecause($t)) && ! $t->isHeld()) {
            return $this->refuse('resolve', $t, 'Non chiusa. '.$why);
        }

        $n = $this->closeReports($uuid, 'closed');
        $this->audit->record('resolve', $uuid, ['segnalazioni' => $n]);

        return "Segnalazioni chiuse: {$n}. Il link resta com'è.";
    }

    /** Cancella link e file, anche dalla quarantena (irreversibile). */
    public function destroy(Transfer $t, bool $bulk = false): string
    {
        if ($t->isHeld() && $bulk) {
            return $this->refuse('delete', $t, 'In quarantena: non si cancella in blocco.');
        }
        if ($why = $this->deletionBlockedBecause($t)) {
            return $this->refuse('delete', $t, 'Non cancellato. '.$why);
        }

        try {
            if ($t->isHeld()) {
                $this->abuse->releaseHold($t);
            }
            $this->abuse->destroy($t);
        } catch (\Throwable $e) {
            Log::error('Cancellazione dall\'admin non riuscita', ['uuid' => $t->uuid, 'error' => $e->getMessage()]);
            $this->audit->record('delete', $t->uuid, [], 'failed');

            return 'Cancellazione non riuscita: R2 non ha confermato. Riprova più tardi.';
        }

        $this->closeReports($t->uuid, 'deleted');
        $this->done('delete', 'admin_delete', $t);

        return 'Link e file cancellati.';
    }

    /** null se si può cancellare. Per gli abusi su minori vale il minimo di legge di 45 giorni. */
    public function deletionBlockedBecause(Transfer $t): ?string
    {
        $mustKeep = AbuseReport::where('transfer_uuid', $t->uuid)
            ->whereIn('reason', config('filedrop.hold_min_days_reasons'))
            ->where(function ($q) use ($t) {
                $q->where('status', AbuseReport::STATUS_OPEN)->orWhereIn('resolution', ['quarantined', 'closed']);
                if ($t->isHeld()) {
                    $q->orWhereNull('resolution'); // chiuse prima che si salvasse l'esito
                }
            })
            ->exists();

        if (! $mustKeep) {
            return null;
        }
        if (! $t->isHeld()) {
            return 'C\'è una segnalazione per abusi su minori. Metti il file in quarantena, oppure archivia la segnalazione se è infondata.';
        }

        $until = $t->held_at->copy()->addDays((int) config('filedrop.hold_min_days'));

        return $until->isFuture() ? 'Per gli abusi su minori il file va conservato almeno fino al '.$until->format('d/m/Y').'.' : null;
    }

    public function banUploader(string $uuid, ?Transfer $t, string $reason, int $days): string
    {
        $ban = $this->bans->addUploaderOf($uuid, $t?->uploader_ip_hash, $reason, $days);
        if (! $ban) {
            $this->audit->record('ban', $uuid, [], 'refused');

            return 'Ban non possibile: l\'IP di chi ha caricato non è più disponibile.';
        }

        $this->security->record('admin_block_ip', request()->ip(), $uuid);
        $this->audit->record('ban', $uuid, ['giorni' => $days, 'motivo' => $reason]);

        return 'Chi ha caricato il file non può più caricare'.($ban->expires_at ? ' fino al '.$ban->expires_at->format('d/m/Y') : '').'.';
    }

    public function closeReports(string $uuid, string $resolution): int
    {
        return AbuseReport::where('transfer_uuid', $uuid)->where('status', AbuseReport::STATUS_OPEN)
            ->update(['status' => AbuseReport::STATUS_RESOLVED, 'resolution' => $resolution, 'resolved_at' => now()]);
    }

    private function done(string $action, ?string $event, Transfer $t, array $details = []): void
    {
        if ($event) {
            $this->security->record($event, request()->ip(), $t->uuid);
        }
        $this->audit->record($action, $t->uuid, $details);
    }

    private function refuse(string $action, Transfer $t, string $why): string
    {
        $this->audit->record($action, $t->uuid, ['motivo' => $why], 'refused');

        return $why;
    }
}

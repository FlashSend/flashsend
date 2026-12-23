<?php

namespace App\Http\Controllers\Admin;

use App\Jobs\ReconcileStorageJob;
use App\Services\Admin\AuditLog;
use App\Services\Admin\TwoFactor;
use App\Services\SiteStats;
use App\Services\TrafficCap;
use App\Support\PrimaryInstallation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Manutenzione: R2, code, tetto del traffico, registro delle azioni. */
class SystemController extends AdminController
{
    public function __construct(private readonly AuditLog $audit) {}

    public function audit(TwoFactor $twoFactor): View
    {
        return $this->page('audit', [
            'entries' => DB::table('admin_audit_log')->orderByDesc('id')->paginate(100),
            'twoFactor' => TwoFactor::enabled(),
            'recoveryLeft' => $twoFactor->recoveryCodesLeft(),
        ]);
    }

    /** Le operazioni su R2 girano in coda: il risultato compare nella panoramica. */
    public function storage(Request $request, string $task): RedirectResponse
    {
        if ($task === 'orfani') {
            $request->validate(['confirm' => ['required', Rule::in(['1'])]]);
            if (! PrimaryInstallation::confirmed()) {
                $this->audit->record('storage_cleanup', null, ['motivo' => 'non è l\'installazione principale'], 'refused');

                return back()->with('status', 'Pulizia non avviata: questo server non è impostato come principale (php artisan app:set-primary).');
            }
        }

        match ($task) {
            'controlla' => ReconcileStorageJob::dispatch(),
            'orfani' => ReconcileStorageJob::dispatch(true),
            'scaduti' => Artisan::queue('app:prune-transfers'),
        };
        $this->audit->record(['controlla' => 'storage_check', 'orfani' => 'storage_cleanup', 'scaduti' => 'prune_expired'][$task]);

        return back()->with('status', 'Avviato in coda: di solito finisce entro un paio di minuti.');
    }

    public function retryJobs(): RedirectResponse
    {
        $n = DB::table('failed_jobs')->count();
        Artisan::call('queue:retry', ['id' => ['all']]);
        $this->audit->record('retry_jobs', null, ['quanti' => $n]);

        return back()->with('status', "Operazioni fallite rimesse in coda: {$n}.");
    }

    public function resetTraffic(Request $request, TrafficCap $traffic): RedirectResponse
    {
        $request->validate(['confirm' => ['required', Rule::in(['1'])]]);
        $was = $traffic->reset();
        $this->audit->record('traffic_reset', TrafficCap::period(), ['prima' => SiteStats::bytes($was)]);

        return back()->with('status', 'Contatore azzerato (era a '.SiteStats::bytes($was).').');
    }

    /** Tetto temporaneo in GB, valido fino al prossimo azzeramento. Vuoto = torna quello normale. */
    public function limitTraffic(Request $request, TrafficCap $traffic): RedirectResponse
    {
        $data = $request->validate(['gb' => ['nullable', 'integer', 'min:1', 'max:102400']], [
            'gb.*' => 'Scrivi un tetto in GB tra 1 e 102400 (100 TB), oppure lascia vuoto per quello normale.',
        ]);
        $gb = isset($data['gb']) ? (int) $data['gb'] : null;
        $traffic->overrideLimit($gb === null ? null : $gb * 1024 ** 3);
        $this->audit->record('traffic_limit', TrafficCap::period(), ['tetto' => $gb === null ? 'normale' : $gb.' GB']);

        return back()->with('status', $gb === null
            ? 'Tetto riportato al valore normale.'
            : 'Tetto portato a '.SiteStats::bytes($gb * 1024 ** 3).' fino al '.TrafficCap::resetsAt()->format('d/m/Y H:i').'.');
    }
}

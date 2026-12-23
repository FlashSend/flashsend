<?php

namespace App\Http\Controllers\Admin;

use App\Models\Transfer;
use App\Services\Admin\AuditLog;
use App\Services\BanList;
use App\Services\HealthCheck;
use App\Services\SecurityLog;
use App\Services\SiteStats;
use App\Services\StorageReconciler;
use App\Services\Funnel;
use App\Services\VisitorCounter;
use App\Console\Commands\DisableTransfer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Panoramica, statistiche, costi e log di sicurezza. Nessun nome di file: sono cifrati. */
class AdminDashboardController extends AdminController
{
    public function index(SiteStats $stats, HealthCheck $health): View
    {
        return $this->page('overview', $this->overviewData($stats, $health));
    }

    /** Solo i riquadri, richiesti dalla panoramica ogni 30 secondi. */
    public function live(SiteStats $stats, HealthCheck $health): View
    {
        return view('admin._overview', $this->overviewData($stats, $health));
    }

    private function overviewData(SiteStats $stats, HealthCheck $health): array
    {
        $o = $stats->overview();

        return [
            'series' => $stats->daily(30),
            'o' => $o,
            'cost' => $stats->costEstimate($o['stored_bytes']),
            'feedback' => $stats->feedback(),
            'health' => $health->run(),
            'failedJobs' => DB::table('failed_jobs')->count(),
            'storageReport' => StorageReconciler::lastReport(),
            'visitors' => app(VisitorCounter::class)->summary(),
        ];
    }

    public function stats(Request $request, SiteStats $stats, VisitorCounter $visitors): View
    {
        $days = in_array((int) $request->query('giorni'), [7, 30, 90], true) ? (int) $request->query('giorni') : 30;

        return $this->page('stats', ['days' => $days, 'series' => $stats->daily($days), 'o' => $stats->overview(),
            'visitorSeries' => $visitors->daily($days), 'visitors' => $visitors->summary(),
            'funnel' => Funnel::enabled() ? app(Funnel::class)->report($days) + ['since' => app(Funnel::class)->since()] : null]);
    }

    /** Cancella tutti i contatori dei passaggi (temporanei). */
    public function purgeFunnel(Request $request, Funnel $funnel): RedirectResponse
    {
        abort_unless($request->boolean('confirm'), 422);
        $rows = $funnel->purge();
        app(AuditLog::class)->record('funnel_purge', null, ['righe' => $rows]);

        return redirect()->route('admin.stats')->with('status', 'Contatori dei passaggi cancellati.');
    }

    public function costs(SiteStats $stats): View
    {
        $o = $stats->overview();

        return $this->page('costs', ['o' => $o, 'cost' => $stats->costEstimate($o['stored_bytes'])]);
    }

    /** Log di sicurezza: filtri per gruppo, evento, IP e transfer. IP mascherati se non richiesti in chiaro. */
    public function log(Request $request, BanList $bans): View
    {
        app(SecurityLog::class)->ensureTable();
        $group = array_key_exists((string) $request->query('gruppo'), SecurityLog::GROUPS) ? (string) $request->query('gruppo') : '';
        $event = array_key_exists((string) $request->query('evento'), SecurityLog::EVENTS) ? (string) $request->query('evento') : '';
        $ip = mb_substr(preg_replace('/[^0-9a-fA-F:.]/', '', (string) $request->query('ip')), 0, 45);
        $transfer = DisableTransfer::parseUuid((string) $request->query('log_transfer')) ?? '';

        $log = DB::table('security_log')
            ->when($group !== '', fn ($q) => $q->whereIn('event', SecurityLog::GROUPS[$group][1]))
            ->when($event !== '', fn ($q) => $q->where('event', $event))
            ->when($ip !== '', fn ($q) => $q->where('ip', 'like', $ip.'%'))
            ->when($transfer !== '', fn ($q) => $q->where('transfer_uuid', $transfer))
            ->orderByDesc('id')
            ->simplePaginate(100)
            ->withQueryString();

        return $this->page('log', [
            'log' => $log,
            'logCounts' => DB::table('security_log')->where('created_at', '>=', now()->subDay())
                ->selectRaw('event, COUNT(*) AS n')->groupBy('event')->pluck('n', 'event'),
            'filters' => ['gruppo' => $group, 'evento' => $event, 'ip' => $ip, 'log_transfer' => $transfer],
            'showIp' => $request->boolean('mostra_ip'),
            'banned' => collect($log->items())->pluck('ip')->unique()->filter()->mapWithKeys(fn ($i) => [$i => $bans->isBanned($i)]),
            'preserved' => Transfer::query()->toPreserve()->whereIn('uuid', collect($log->items())->pluck('transfer_uuid')->filter()->unique())
                ->pluck('held_at', 'uuid')->map(fn ($heldAt) => $heldAt ? 'in quarantena' : 'segnalazione da esaminare')->all(),
        ]);
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Models\AbuseReport;
use App\Models\Transfer;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Coda delle segnalazioni, raggruppate per link, e file in quarantena. */
class AbuseController extends AdminController
{
    public function index(Request $request): View
    {
        $closed = $request->query('vista') === 'chiuse';
        $status = $closed ? AbuseReport::STATUS_RESOLVED : AbuseReport::STATUS_OPEN;

        // Ogni riga di abuse_reports è una rete diversa: lo garantisce l'invio (uno per rete e link).
        $groups = AbuseReport::query()
            ->selectRaw('transfer_uuid, COUNT(DISTINCT reporter_ip_hash) AS networks, MAX(created_at) AS last_at, MAX(resolved_at) AS closed_at,
                MAX(CASE WHEN reason = ? THEN 1 ELSE 0 END) AS urgent', ['csam'])
            ->where('status', $status)
            ->groupBy('transfer_uuid')
            ->when(! $closed, fn ($q) => $q->orderByDesc('urgent')->orderByDesc('networks'))
            ->orderByDesc($closed ? 'closed_at' : 'last_at')
            ->paginate(25)->withQueryString();

        $uuids = $groups->pluck('transfer_uuid');

        return $this->page('reports', [
            'closed' => $closed,
            'groups' => $groups,
            'reports' => AbuseReport::whereIn('transfer_uuid', $uuids)->where('status', $status)->latest()->get()->groupBy('transfer_uuid'),
            'transfers' => Transfer::whereIn('uuid', $uuids)->get()->keyBy('uuid'),
            'held' => Transfer::query()->whereNotNull('held_at')->oldest('held_at')->get(),
            'closedCount' => AbuseReport::where('status', AbuseReport::STATUS_RESOLVED)->distinct()->count('transfer_uuid'),
        ]);
    }
}

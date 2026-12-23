<?php

namespace App\Services\Admin;

use App\Models\AbuseReport;
use App\Models\Transfer;
use App\Support\ConditionalTotals;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Ricerca, filtri e ordinamento della tabella dei link. */
class TransferTable
{
    public const FILTERS = [
        'tutti' => 'Tutti', 'attivi' => 'Attivi', 'scaduti' => 'Scaduti', 'password' => 'Con password',
        'segnalati' => 'Segnalati', 'disattivati' => 'Disattivati', 'quarantena' => 'In quarantena',
        'in-corso' => 'Upload in corso', 'cancellati' => 'Cancellati',
    ];

    public const SORTS = [
        'creato' => 'created_at', 'scadenza' => 'expires_at', 'dimensione' => 'size_bytes', 'download' => 'download_count',
    ];

    public function query(string $filter, string $search, string $sort, bool $ascending): Builder
    {
        return $this->filtered($filter)
            ->when($search !== '', fn (Builder $q) => $q->where('uuid', 'like', $search.'%'))
            ->withCount(['reports', 'reports as open_reports_count' => fn ($q) => $q->where('status', AbuseReport::STATUS_OPEN)])
            ->orderBy(self::SORTS[$sort], $ascending ? 'asc' : 'desc')
            ->orderBy('uuid');
    }

    /** Link non più nel database: identificativo e due date, per 30 giorni. */
    public function deleted(string $search): LengthAwarePaginator
    {
        return DB::table('deleted_transfers')
            ->when($search !== '', fn ($q) => $q->where('uuid', 'like', $search.'%'))
            ->orderByDesc('deleted_at')->orderBy('uuid')
            ->paginate(50)->withQueryString();
    }

    /** @return array<string, int> quanti link per filtro */
    public function counts(): array
    {
        $totals = ConditionalTotals::of(Transfer::query(), self::conditions());

        $counts = [];
        foreach (array_keys(self::FILTERS) as $filter) {
            $counts[$filter] = match ($filter) {
                'cancellati' => DB::table('deleted_transfers')->count(),
                'segnalati' => $this->filtered($filter)->count(),
                default => $totals[$filter],
            };
        }

        return $counts;
    }

    /**
     * Condizione di ogni filtro sulla tabella transfers, la stessa per l'elenco e per i contatori.
     *
     * @return array<string, array{0:string, 1:array<int, mixed>}>
     */
    private static function conditions(): array
    {
        $now = now();

        return [
            'tutti' => ['1 = 1', []],
            'attivi' => ['status = ? AND disabled_at IS NULL AND expires_at > ? AND (max_downloads IS NULL OR download_count < max_downloads)', [Transfer::STATUS_READY, $now]],
            'scaduti' => ['held_at IS NULL AND expires_at <= ?', [$now]],
            'password' => ['password_hash IS NOT NULL', []],
            'disattivati' => ['disabled_at IS NOT NULL AND held_at IS NULL', []],
            'quarantena' => ['held_at IS NOT NULL', []],
            'in-corso' => ['status <> ?', [Transfer::STATUS_READY]],
        ];
    }

    private function filtered(string $filter): Builder
    {
        if ($filter === 'segnalati') {
            return Transfer::query()->whereHas('reports');
        }
        [$sql, $bindings] = self::conditions()[$filter] ?? self::conditions()['tutti'];

        return Transfer::query()->whereRaw("({$sql})", $bindings);
    }
}

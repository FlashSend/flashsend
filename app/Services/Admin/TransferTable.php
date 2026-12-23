<?php

namespace App\Services\Admin;

use App\Models\AbuseReport;
use App\Models\Transfer;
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
        $counts = [];
        foreach (array_keys(self::FILTERS) as $filter) {
            $counts[$filter] = $filter === 'cancellati' ? DB::table('deleted_transfers')->count() : $this->filtered($filter)->count();
        }

        return $counts;
    }

    private function filtered(string $filter): Builder
    {
        $q = Transfer::query();

        return match ($filter) {
            'attivi' => $q->where('status', Transfer::STATUS_READY)->whereNull('disabled_at')->where('expires_at', '>', now())
                ->where(fn ($q) => $q->whereNull('max_downloads')->orWhereColumn('download_count', '<', 'max_downloads')),
            'scaduti' => $q->whereNull('held_at')->where('expires_at', '<=', now()),
            'password' => $q->whereNotNull('password_hash'),
            'segnalati' => $q->whereHas('reports'),
            'disattivati' => $q->whereNotNull('disabled_at')->whereNull('held_at'),
            'quarantena' => $q->whereNotNull('held_at'),
            'in-corso' => $q->where('status', '!=', Transfer::STATUS_READY),
            default => $q,
        };
    }
}

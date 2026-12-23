@php
    use App\Services\Admin\TransferTable;
    $canWrite = \App\Services\Admin\AdminAccounts::canWrite();
    $tz = \App\Services\SiteStats::timezone();
    $date = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->timezone($tz)->format('d/m/Y H:i') : '–';
    $params = fn (array $change) => array_filter($change + ['filtro' => $filter === 'tutti' ? null : $filter, 'cerca' => $search ?: null, 'ordina' => $sort, 'verso' => $ascending ? 'su' : null]);
    $columns = ['creato' => 'Caricato', 'scadenza' => 'Scade', 'dimensione' => 'Dimensione', 'download' => 'Download'];
@endphp
<x-admin-shell active="links" title="Link e file" :reports-open="$reportsOpen" :traffic="$trafficStatus">
    <section class="rounded-2xl border border-white/10 bg-ink-900 p-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <nav class="flex flex-wrap gap-1.5" aria-label="Filtri">
                @foreach (TransferTable::FILTERS as $key => $label)
                    <a href="{{ route('admin.links', $params(['filtro' => $key])) }}" @if ($filter === $key) aria-current="true" @endif
                       class="rounded-full px-3 py-1 text-xs transition {{ $filter === $key ? 'bg-indigo-500 font-semibold text-white' : 'bg-white/5 text-slate-300 hover:bg-white/10' }}">{{ $label }} <span class="tabnum opacity-70">{{ $counts[$key] }}</span></a>
                @endforeach
            </nav>
            <form method="GET" action="{{ route('admin.links') }}" class="flex gap-2">
                @if ($filter !== 'tutti')<input type="hidden" name="filtro" value="{{ $filter }}">@endif
                <input name="cerca" data-strip-key value="{{ $search }}" aria-label="Cerca" placeholder="Link o inizio dell'identificativo" class="w-64 rounded-lg border border-white/10 bg-ink-800 px-3 py-1.5 text-sm text-white outline-none focus:border-indigo-400">
                <button class="rounded-lg bg-white/10 px-3 py-1.5 text-xs font-semibold text-white hover:bg-white/15">Cerca</button>
            </form>
        </div>

        @if ($filter === 'cancellati')
            <div class="mt-4 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="text-xs text-slate-400"><tr><th class="py-2 pr-4 font-medium">Link</th><th class="py-2 pr-4 font-medium">Caricato</th><th class="py-2 font-medium">Cancellato</th></tr></thead>
                    <tbody class="divide-y divide-white/5">
                        @forelse ($links as $row)
                            <tr>
                                <td class="py-2 pr-4 font-mono text-xs"><a href="{{ route('admin.links.show', $row->uuid) }}" class="text-indigo-300 hover:text-indigo-200">{{ $row->uuid }}</a></td>
                                <td class="tabnum whitespace-nowrap py-2 pr-4 text-slate-300">{{ $date($row->uploaded_at) }}</td>
                                <td class="tabnum whitespace-nowrap py-2 text-slate-300">{{ $date($row->deleted_at) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="py-6 text-slate-400">Nessun link cancellato.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <p class="mt-3 text-xs text-slate-400">Restano in elenco per {{ config('filedrop.deleted_history_days') }} giorni.</p>
        @else
            @if ($canWrite)
            <form id="bulk" method="POST" action="{{ route('admin.links.bulk', $params([])) }}" data-bulk class="mt-4 flex flex-wrap items-center gap-3 rounded-lg bg-ink-800 px-3 py-2 text-xs text-slate-300">@csrf
                <label class="flex items-center gap-2"><input type="checkbox" data-select-all> Seleziona la pagina</label>
                <span><strong data-count class="tabnum text-white">0</strong> selezionati</span>
                <button name="action" value="disable" disabled data-confirm="Disattivare i :n link selezionati? Si possono riattivare fino alla scadenza." class="rounded-lg border border-white/10 px-3 py-1.5 font-semibold transition hover:bg-white/5 disabled:opacity-40">Disattiva</button>
                <button name="action" value="delete" disabled data-danger data-confirm="Cancellare i :n link selezionati e i loro file da R2? Non si può annullare. Quelli in quarantena vengono saltati." class="rounded-lg bg-rose-500 px-3 py-1.5 font-semibold text-white transition hover:bg-rose-400 disabled:opacity-40">Cancella</button>
            </form>
            @endif
            <div class="mt-2 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="text-xs text-slate-400">
                        <tr>
                            @if ($canWrite)<th class="w-8 py-2"><span class="sr-only">Seleziona</span></th>@endif
                            <th class="py-2 pr-4 font-medium">Link</th>
                            <th class="py-2 pr-4 font-medium">Stato</th>
                            @foreach ($columns as $key => $label)
                                <th class="py-2 pr-4 font-medium" @if ($sort === $key) aria-sort="{{ $ascending ? 'ascending' : 'descending' }}" @endif>
                                    <a href="{{ route('admin.links', $params(['ordina' => $key, 'verso' => $sort === $key && ! $ascending ? 'su' : 'giu'])) }}" class="whitespace-nowrap hover:text-white {{ $sort === $key ? 'text-white' : '' }}">{{ $label }}{{ $sort === $key ? ($ascending ? ' ↑' : ' ↓') : '' }}</a>
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/5">
                        @forelse ($links as $t)
                            @php [$state, $color] = $t->adminState(); @endphp
                            <tr class="hover:bg-white/[0.02]">
                                @if ($canWrite)<td class="py-2"><input type="checkbox" form="bulk" name="uuids[]" value="{{ $t->uuid }}" data-select aria-label="Seleziona {{ $t->uuid }}"></td>@endif
                                <td class="py-2 pr-4 font-mono text-xs"><a href="{{ route('admin.links.show', $t->uuid) }}" class="text-indigo-300 hover:text-indigo-200">{{ $t->uuid }}</a></td>
                                <td class="py-2 pr-4">
                                    <span class="flex flex-wrap gap-1">
                                        <x-admin-badge :color="$color">{{ $state }}</x-admin-badge>
                                        @if ($t->isProtected())<x-admin-badge color="indigo">Password</x-admin-badge>@endif
                                        @if ($t->reports_count)<x-admin-badge :color="$t->open_reports_count ? 'rose' : 'slate'">{{ $t->reports_count }} segnalazion{{ $t->reports_count === 1 ? 'e' : 'i' }}</x-admin-badge>@endif
                                    </span>
                                    @if (\App\Services\Admin\UploadProgress::applies($t))
                                        <div class="mt-1">@include('admin._upload-progress')</div>
                                    @endif
                                </td>
                                <td class="tabnum whitespace-nowrap py-2 pr-4 text-slate-300">{{ $date($t->completed_at ?? $t->created_at) }}</td>
                                <td class="tabnum whitespace-nowrap py-2 pr-4 text-slate-300">{{ $date($t->expires_at) }}</td>
                                <td class="tabnum whitespace-nowrap py-2 pr-4 text-slate-300">{{ \App\Services\SiteStats::bytes($t->size_bytes) }}</td>
                                <td class="tabnum whitespace-nowrap py-2 text-slate-300">{{ $t->download_count }}{{ $t->max_downloads ? ' / '.$t->max_downloads : '' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="{{ $canWrite ? 7 : 6 }}" class="py-6 text-slate-400">Nessun link{{ $filter !== 'tutti' || $search !== '' ? ' con questi filtri' : '' }}.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif
        @include('admin._pages', ['p' => $links])
    </section>
</x-admin-shell>

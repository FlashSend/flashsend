@php
    use App\Services\SecurityLog;
    $canWrite = \App\Services\Admin\AdminAccounts::canWrite();
    $tz = \App\Services\SiteStats::timezone();
    $field = 'rounded-lg border border-white/10 bg-ink-800 px-3 py-1.5 text-sm text-white outline-none focus:border-indigo-400';
    $btn = 'rounded-lg px-3 py-1.5 text-xs font-semibold transition';
    $url = fn (array $change) => route('admin.log', array_filter($change + $filters + ['mostra_ip' => $showIp ? 1 : null]));
    $warn = SecurityLog::GROUPS['errori'][1];
@endphp
<x-admin-shell active="log" title="Log" :reports-open="$reportsOpen" :traffic="$trafficStatus">
    <section class="rounded-2xl border border-white/10 bg-ink-900 p-5">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <p class="max-w-2xl text-xs text-slate-400">IP, data e tipo di evento, mai chiavi, nomi di file o contenuti. Ogni riga si cancella da sola dopo {{ SecurityLog::days() }} giorni, tranne quelle dei file in quarantena o con una segnalazione per abusi su minori da esaminare.</p>
            <a href="{{ $url(['mostra_ip' => $showIp ? 0 : 1]) }}" class="{{ $btn }} border border-white/10 text-slate-300 hover:bg-white/5">{{ $showIp ? 'Nascondi IP' : 'Mostra IP completi' }}</a>
        </div>
        <nav class="mt-4 flex flex-wrap gap-1.5" aria-label="Gruppi di eventi">
            @foreach (['' => ['Tutti', null]] + SecurityLog::GROUPS as $key => [$label, $events])
                <a href="{{ route('admin.log', array_filter(['gruppo' => $key, 'mostra_ip' => $showIp ? 1 : null])) }}" class="rounded-full px-3 py-1 text-xs transition {{ $filters['gruppo'] === $key ? 'bg-indigo-500 font-semibold text-white' : 'bg-white/5 text-slate-300 hover:bg-white/10' }}">{{ $label }} <span class="tabnum opacity-70">{{ $events ? $logCounts->only($events)->sum() : $logCounts->sum() }}</span></a>
            @endforeach
            <span class="self-center text-xs text-slate-400">nelle ultime 24 ore</span>
        </nav>
        <form method="GET" action="{{ route('admin.log') }}" class="mt-4 flex flex-wrap gap-2">
            <select name="evento" aria-label="Evento" class="{{ $field }}">
                <option value="">Tutti gli eventi</option>
                @foreach (SecurityLog::EVENTS as $k => $label)<option value="{{ $k }}" @selected($filters['evento'] === $k)>{{ $label }}</option>@endforeach
            </select>
            <input name="ip" value="{{ $filters['ip'] }}" aria-label="IP" placeholder="IP (anche solo l'inizio)" class="{{ $field }} w-48">
            <input name="log_transfer" data-strip-key value="{{ $filters['log_transfer'] }}" aria-label="Link" placeholder="Link o identificativo" class="{{ $field }} w-64">
            @if ($showIp)<input type="hidden" name="mostra_ip" value="1">@endif
            <button class="{{ $btn }} bg-white/10 text-white hover:bg-white/15">Filtra</button>
            @if (array_filter($filters))<a href="{{ route('admin.log') }}" class="{{ $btn }} text-slate-400 hover:text-white">Azzera</a>@endif
        </form>
        <div class="mt-4 overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="text-xs text-slate-400"><tr><th class="py-2 pr-4 font-medium">Quando</th><th class="py-2 pr-4 font-medium">Evento</th><th class="py-2 pr-4 font-medium">IP</th><th class="py-2 pr-4 font-medium">Link</th><th class="py-2 pr-4 font-medium">Si cancella il</th><th class="py-2"><span class="sr-only">Azioni</span></th></tr></thead>
                <tbody class="divide-y divide-white/5">
                    @forelse ($log as $row)
                        @php $at = \Illuminate\Support\Carbon::parse($row->created_at)->timezone($tz); @endphp
                        <tr>
                            <td class="tabnum whitespace-nowrap py-2 pr-4 text-slate-300">{{ $at->format('d/m H:i:s') }}</td>
                            <td class="py-2 pr-4 {{ in_array($row->event, $warn, true) ? 'text-amber-300' : 'text-slate-100' }}">{{ SecurityLog::EVENTS[$row->event] ?? $row->event }}</td>
                            <td class="whitespace-nowrap py-2 pr-4 font-mono text-xs text-slate-300">
                                @if ($row->ip)
                                    <a href="{{ route('admin.log', array_filter(['ip' => $row->ip, 'mostra_ip' => $showIp ? 1 : null])) }}" class="hover:text-white">{{ $showIp ? $row->ip : SecurityLog::mask($row->ip) }}</a>
                                    @if ($banned[$row->ip] ?? false)<x-admin-badge color="rose">bloccato</x-admin-badge>@endif
                                @else
                                    –
                                @endif
                            </td>
                            <td class="py-2 pr-4 font-mono text-xs">
                                @if ($row->transfer_uuid)<a href="{{ route('admin.links.show', $row->transfer_uuid) }}" class="text-indigo-300 hover:text-indigo-200">{{ \Illuminate\Support\Str::limit($row->transfer_uuid, 13, '…') }}</a>@endif
                            </td>
                            <td class="tabnum whitespace-nowrap py-2 pr-4 text-xs text-slate-400">{{ $preserved[$row->transfer_uuid] ?? $at->copy()->addDays(SecurityLog::days())->format('d/m/Y H:i') }}</td>
                            <td class="py-2">
                                @if ($canWrite && $row->ip && ! ($banned[$row->ip] ?? false))
                                    <x-admin-action :action="route('admin.bans.store')" label="Blocca" class="justify-end" confirm="Bloccare per 30 giorni i nuovi caricamenti da questo IP?">
                                        <input type="hidden" name="network" value="{{ $row->ip }}"><input type="hidden" name="days" value="30"><input type="hidden" name="reason" value="Bloccato dal log">
                                    </x-admin-action>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-6 text-slate-400">Nessun evento{{ array_filter($filters) ? ' con questi filtri' : '' }}.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('admin._pages', ['p' => $log])
    </section>
</x-admin-shell>

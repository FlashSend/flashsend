        {{-- Log di sicurezza --}}
        <section class="{{ $card }}">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h2 class="text-lg font-semibold text-white">Log di sicurezza</h2>
                    <p class="{{ $muted }}">IP, data e tipo di evento. Solo per sicurezza e abusi, cancellati in automatico dopo {{ \App\Services\SecurityLog::days() }} giorni. Mai chiavi, nomi di file o contenuti.</p>
                </div>
                <a href="{{ route('admin.log', array_filter($logFilters + ['mostra_ip' => $showIp ? null : 1])) }}" class="{{ $btn }} border border-white/10 text-slate-300 hover:bg-white/5">{{ $showIp ? 'Nascondi IP' : 'Mostra IP completi' }}</a>
            </div>

            @if ($logCounts->isNotEmpty())
                <div class="mt-4 flex flex-wrap gap-2 text-xs">
                    <span class="text-slate-500">Ultime 24 ore:</span>
                    @foreach ($logCounts as $ev => $n)
                        <a href="{{ route('admin.log', ['evento' => $ev]) }}" class="rounded-full bg-white/5 px-2.5 py-1 text-slate-300 hover:bg-white/10">{{ \App\Services\SecurityLog::EVENTS[$ev] ?? $ev }} <strong class="tabnum text-white">{{ $n }}</strong></a>
                    @endforeach
                </div>
            @endif

            <form method="GET" action="{{ route('admin.log') }}" class="mt-4 flex flex-wrap gap-2">
                <select name="evento" class="rounded-lg border border-white/10 bg-ink-800 px-3 py-1.5 text-sm text-white">
                    <option value="">Tutti gli eventi</option>
                    @foreach (\App\Services\SecurityLog::EVENTS as $k => $label)
                        <option value="{{ $k }}" @selected($logFilters['evento'] === $k)>{{ $label }}</option>
                    @endforeach
                </select>
                <input name="ip" value="{{ $logFilters['ip'] }}" placeholder="IP (anche solo l'inizio)" class="w-48 rounded-lg border border-white/10 bg-ink-800 px-3 py-1.5 text-sm text-white">
                <input name="log_transfer" data-strip-key value="{{ $logFilters['log_transfer'] }}" placeholder="Link o UUID del transfer" class="w-64 rounded-lg border border-white/10 bg-ink-800 px-3 py-1.5 text-sm text-white">
                @if ($showIp)<input type="hidden" name="mostra_ip" value="1">@endif
                <button class="{{ $btn }} bg-white/10 text-white hover:bg-white/15">Filtra</button>
                @if (array_filter($logFilters))<a href="{{ route('admin.log') }}" class="{{ $btn }} text-slate-400 hover:text-white">Azzera</a>@endif
            </form>

            <div class="mt-4 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="text-xs text-slate-500">
                        <tr><th class="py-2 pr-4 font-medium">Quando</th><th class="py-2 pr-4 font-medium">Evento</th><th class="py-2 pr-4 font-medium">IP</th><th class="py-2 pr-4 font-medium">Transfer</th><th class="py-2 font-medium"></th></tr>
                    </thead>
                    <tbody class="divide-y divide-white/5">
                        @forelse ($log as $row)
                            @php $blocked = isset($blockedHashes[\App\Services\AbuseGuard::hashIp($row->ip)]); @endphp
                            <tr>
                                <td class="tabnum whitespace-nowrap py-2 pr-4 text-slate-400">{{ \Illuminate\Support\Carbon::parse($row->created_at)->timezone(\App\Services\SiteStats::timezone())->format('d/m H:i:s') }}</td>
                                <td class="py-2 pr-4 {{ in_array($row->event, ['wrong_password', 'password_locked', 'upload_blocked', 'admin_login_failed', 'report', 'rate_limited'], true) ? 'text-amber-300' : 'text-slate-200' }}">{{ \App\Services\SecurityLog::EVENTS[$row->event] ?? $row->event }}</td>
                                <td class="py-2 pr-4 font-mono text-xs">
                                    <a href="{{ route('admin.log', ['ip' => $row->ip, 'mostra_ip' => $showIp ? 1 : null]) }}" class="hover:text-white">{{ $showIp ? $row->ip : \App\Services\SecurityLog::mask($row->ip) }}</a>
                                    @if ($blocked)<span class="ml-1 rounded bg-rose-500/20 px-1.5 text-[10px] text-rose-300">bloccato</span>@endif
                                </td>
                                <td class="py-2 pr-4 font-mono text-xs text-slate-400">
                                    @if ($row->transfer_uuid)<a href="{{ route('admin.reports', ['transfer' => $row->transfer_uuid]) }}" class="hover:text-white">{{ \Illuminate\Support\Str::limit($row->transfer_uuid, 13, '…') }}</a>@endif
                                </td>
                                <td class="py-2 text-right">
                                    @unless ($blocked)
                                        <form method="POST" action="{{ route('admin.log.block') }}">@csrf
                                            <input type="hidden" name="ip" value="{{ $row->ip }}">
                                            <button class="text-xs text-rose-300 hover:text-rose-200">Blocca upload</button>
                                        </form>
                                    @endunless
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="py-4 text-slate-500">Nessun evento{{ array_filter($logFilters) ? ' con questi filtri' : '' }}.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <p class="{{ $muted }} mt-2">Ultimi 200 eventi. Il blocco vale per i nuovi upload e salva l'IP solo come hash nell'elenco dei blocchi.</p>
        </section>

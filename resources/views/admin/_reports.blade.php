        {{-- Segnalazioni --}}
        <section class="space-y-4">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h2 class="text-lg font-semibold text-white">Segnalazioni aperte ({{ $o['reports_open'] }})</h2>
                    <p class="{{ $muted }}">{{ $o['reports_30d'] }} ricevute negli ultimi 30 giorni. Dopo {{ config('filedrop.auto_disable_after_reports') }} segnalazioni da reti diverse (IPv4 /24, IPv6 /48) per abusi su minori, malware o phishing un link si disattiva da solo e il file viene conservato finché non decidi; per gli altri motivi decidi tu.</p>
                </div>
                <form method="GET" action="{{ route('admin.reports') }}" class="flex gap-2">
                    <input name="transfer" data-strip-key value="{{ $search }}" placeholder="Incolla un link o un UUID" class="w-72 rounded-lg border border-white/10 bg-ink-800 px-3 py-1.5 text-sm text-white outline-none focus:border-indigo-400">
                    <button class="{{ $btn }} bg-white/10 text-white hover:bg-white/15">Cerca</button>
                </form>
            </div>

            @if ($search !== '')
                <div class="{{ $card }}">
                    @if ($found)
                        <h3 class="mb-3 font-semibold text-white">Transfer trovato</h3>
                        @include('admin._transfer', ['t' => $found, 'reportCount' => \App\Models\AbuseReport::where('transfer_uuid', $found->uuid)->count()])
                    @else
                        <p class="text-sm text-slate-400">Nessun transfer con questo link (forse è scaduto ed è già stato eliminato).</p>
                    @endif
                </div>
            @endif

            @if ($held->isNotEmpty())
                <div class="{{ $card }}">
                    <h3 class="font-semibold text-white">File conservati per le autorità ({{ $held->count() }})</h3>
                    @foreach ($held as $h)
                        <div class="mt-4 border-t border-white/5 pt-4">
                            @include('admin._transfer', ['t' => $h, 'reportCount' => \App\Models\AbuseReport::where('transfer_uuid', $h->uuid)->count()])
                        </div>
                    @endforeach
                </div>
            @endif

            @forelse ($reports as $r)
                <article class="{{ $card }}">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <p class="font-semibold text-white">#{{ $r->id }} · {{ $r->reasonLabel() }}</p>
                            <p class="{{ $muted }}">{{ $r->created_at->timezone(\App\Services\SiteStats::timezone())->format('d/m/Y H:i') }} · {{ $reportCounts[$r->transfer_uuid] ?? 1 }} segnalazion{{ ($reportCounts[$r->transfer_uuid] ?? 1) === 1 ? 'e' : 'i' }} per questo link @if ($r->reporter_email) · contatto: {{ $r->reporter_email }} @endif</p>
                        </div>
                        <form method="POST" action="{{ route('admin.reports.resolve', $r) }}">@csrf
                            <button class="{{ $btn }} border border-white/10 text-slate-300 hover:bg-white/5">Chiudi (infondata)</button>
                        </form>
                    </div>
                    @if ($r->details)
                        <p class="mt-3 whitespace-pre-line rounded-lg bg-ink-800 p-3 text-sm text-slate-300">{{ $r->details }}</p>
                    @endif
                    <div class="mt-4 border-t border-white/5 pt-4">
                        @if ($r->transfer)
                            @include('admin._transfer', ['t' => $r->transfer, 'reportCount' => $reportCounts[$r->transfer_uuid] ?? 1])
                        @else
                            <p class="text-sm text-slate-400">Transfer {{ $r->transfer_uuid }} non più presente (scaduto ed eliminato).</p>
                        @endif
                    </div>
                </article>
            @empty
                <p class="{{ $card }} text-sm text-slate-400">Nessuna segnalazione aperta. 🎉</p>
            @endforelse

            @if ($resolved->isNotEmpty())
                <details class="{{ $card }}">
                    <summary class="cursor-pointer text-sm font-semibold text-slate-300">Ultime segnalazioni chiuse</summary>
                    <ul class="mt-3 divide-y divide-white/5 text-sm">
                        @foreach ($resolved as $r)
                            <li class="flex flex-wrap justify-between gap-2 py-2">
                                <span>#{{ $r->id }} · {{ $r->reasonLabel() }} · <span class="font-mono text-xs text-slate-400">{{ $r->transfer_uuid }}</span></span>
                                <span class="{{ $muted }}">
                                    {{ $r->transfer?->isDisabled() ? 'link disattivato' : ($r->transfer ? 'link attivo' : 'transfer eliminato') }}
                                    · chiusa {{ $r->resolved_at?->timezone(\App\Services\SiteStats::timezone())->format('d/m H:i') }}
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </details>
            @endif

            @if ($o['blocked_uploaders'] > 0)
                <form method="POST" action="{{ route('admin.blocks.clear') }}" class="{{ $card }} flex flex-wrap items-center justify-between gap-3">@csrf
                    <p class="text-sm text-slate-300">{{ $o['blocked_uploaders'] }} mittent{{ $o['blocked_uploaders'] === 1 ? 'e bloccato' : 'i bloccati' }} (salvati solo come hash dell'IP).</p>
                    <label class="flex items-center gap-2 text-xs text-slate-400"><input type="checkbox" name="confirm" value="1" required> confermo</label>
                    <button class="{{ $btn }} border border-white/10 text-slate-300 hover:bg-white/5">Sblocca tutti</button>
                </form>
            @endif
        </section>

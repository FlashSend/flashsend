        {{-- Feedback e richieste di file --}}
        <section class="grid gap-4 lg:grid-cols-3 lg:items-start">
            <div class="{{ $card }} lg:col-span-2">
                <h2 class="font-semibold text-white">Feedback 👍/👎</h2>
                <p class="{{ $muted }} mt-1">Anonimi: nessun IP e nessun legame con il file.</p>
                <div class="mt-4 grid gap-4 sm:grid-cols-3">
                    @foreach ($feedback['days'] as $d => $f)
                        @php $tot = $f['up'] + $f['down']; $pct = $tot ? round($f['up'] * 100 / $tot) : null; @endphp
                        <div>
                            <p class="{{ $muted }}">Ultimi {{ $d }} giorni</p>
                            <p class="tabnum text-2xl font-bold text-white">{{ $pct === null ? '–' : $pct.'%' }} <span class="text-sm font-normal text-slate-400">positivi</span></p>
                            <p class="tabnum text-sm text-slate-300">👍 {{ \App\Services\SiteStats::int($f['up']) }} · 👎 {{ \App\Services\SiteStats::int($f['down']) }}</p>
                            @if ($tot)
                                <div class="mt-2 flex h-2 overflow-hidden rounded-full bg-rose-500/60"><div class="h-full bg-emerald-500" style="width: {{ $pct }}%"></div></div>
                            @endif
                        </div>
                    @endforeach
                    <div>
                        <p class="{{ $muted }}">Per pagina (30 giorni)</p>
                        @forelse ($feedback['by_context'] as $ctx => $f)
                            <p class="tabnum text-sm text-slate-300">{{ $ctx === 'request' ? 'Richieste' : 'Invio file' }}: 👍 {{ $f['up'] ?? 0 }} · 👎 {{ $f['down'] ?? 0 }}</p>
                        @empty
                            <p class="text-sm text-slate-500">Ancora nessun feedback.</p>
                        @endforelse
                    </div>
                </div>
                @if ($feedback['comments']->isNotEmpty())
                    <h3 class="mb-2 mt-5 text-sm font-semibold text-slate-300">Ultimi commenti</h3>
                    <ul class="max-h-96 space-y-2 overflow-y-auto pr-1">
                        @foreach ($feedback['comments'] as $c)
                            <li class="rounded-lg bg-ink-800 p-3 text-sm">
                                <p class="{{ $muted }}">{{ $c->positive ? '👍' : '👎' }} · {{ $c->created_at->timezone(\App\Services\SiteStats::timezone())->format('d/m H:i') }} · {{ $c->context === 'request' ? 'richiesta' : 'invio' }}</p>
                                <p class="mt-1 whitespace-pre-line text-slate-200">{{ $c->comment }}</p>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
            <div class="{{ $card }}">
                <h2 class="font-semibold text-white">Richieste di file</h2>
                <p class="{{ $muted }} mt-1">Link "chiedimi un file".</p>
                <dl class="mt-4 grid grid-cols-2 gap-x-6 gap-y-2 text-sm">
                    <dt class="text-slate-400">Aperte adesso</dt><dd class="tabnum text-right text-white">{{ \App\Services\SiteStats::int($o['requests_open']) }}</dd>
                    <dt class="text-slate-400">Create (30 giorni)</dt><dd class="tabnum text-right">{{ \App\Services\SiteStats::int($o['requests_30d']) }}</dd>
                    <dt class="text-slate-400">Create oggi</dt><dd class="tabnum text-right">{{ \App\Services\SiteStats::int($today['requests_created']) }}</dd>
                    <dt class="text-slate-400">File ricevuti (richieste esistenti)</dt><dd class="tabnum text-right">{{ \App\Services\SiteStats::int($o['requests_uploads']) }}</dd>
                    <dt class="text-slate-400">File ricevuti ({{ $days }} gg)</dt><dd class="tabnum text-right">{{ \App\Services\SiteStats::int($sum('request_uploads')) }}</dd>
                </dl>
            </div>
        </section>

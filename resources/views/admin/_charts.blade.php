        {{-- Grafici --}}
        <section class="grid gap-4 lg:grid-cols-2 lg:items-start">
            <div class="{{ $card }}">
                <div class="mb-3 flex items-center justify-between">
                    <h2 class="font-semibold text-white">Transfer al giorno</h2>
                    <div class="flex gap-1 text-xs">
                        @foreach ([7, 30, 90] as $d)
                            <a href="{{ route('admin.stats', ['giorni' => $d]) }}" class="rounded px-2 py-1 {{ $d === $days ? 'bg-indigo-500 text-white' : 'text-slate-400 hover:bg-white/5' }}">{{ $d }} gg</a>
                        @endforeach
                    </div>
                </div>
                @include('admin._bars', ['values' => array_combine(array_keys($series), array_column($series, 'transfers_created')), 'format' => fn ($v) => \App\Services\SiteStats::int((int) $v).' transfer', 'limit' => null, 'aria' => 'Transfer creati al giorno'])
                <p class="{{ $muted }} mt-2">Totale periodo: {{ \App\Services\SiteStats::int($sum('transfers_created')) }} creati, {{ \App\Services\SiteStats::int($sum('transfers_completed')) }} completati.</p>
            </div>
            <div class="{{ $card }}">
                <h2 class="mb-3 font-semibold text-white">Visitatori al giorno</h2>
                @include('admin._bars', ['values' => $visitorSeries, 'format' => fn ($v) => \App\Services\SiteStats::int((int) $v).' visitatori', 'limit' => null, 'aria' => 'Visitatori al giorno'])
                <p class="{{ $muted }} mt-2">
                    Totale periodo: {{ \App\Services\SiteStats::int(array_sum($visitorSeries)) }}. {{ $visitors['since'] ? 'Dal '.$visitors['since']->format('d/m/Y').': '.\App\Services\SiteStats::int($visitors['total']).'.' : '' }}
                    Ogni IP conta una volta al giorno: chi torna in un altro giorno conta di nuovo. Più persone sulla stessa connessione contano come una. I bot riconoscibili sono esclusi.
                </p>
            </div>
            <div class="{{ $card }}">
                <h2 class="mb-3 font-semibold text-white">GB caricati al giorno</h2>
                @include('admin._bars', ['values' => array_combine(array_keys($series), array_column($series, 'bytes_created')), 'format' => fn ($v) => \App\Services\SiteStats::bytes($v), 'limit' => null, 'aria' => 'Byte caricati al giorno'])
                <p class="{{ $muted }} mt-2">Totale periodo: {{ \App\Services\SiteStats::bytes($sum('bytes_created')) }} dichiarati, {{ \App\Services\SiteStats::bytes($sum('bytes_completed')) }} completati.</p>
            </div>
            <div class="{{ $card }}">
                <h2 class="mb-3 font-semibold text-white">Download al giorno</h2>
                @include('admin._bars', ['values' => array_combine(array_keys($series), array_column($series, 'downloads')), 'format' => fn ($v) => \App\Services\SiteStats::int((int) $v).' download', 'limit' => null, 'aria' => 'Download al giorno'])
                <p class="{{ $muted }} mt-2">I download si contano da quando è attiva l'area admin.</p>
            </div>

            {{-- Stato dei transfer --}}
            <div class="{{ $card }}">
                <h2 class="mb-3 font-semibold text-white">Stato dei transfer</h2>
                <dl class="grid grid-cols-2 gap-x-6 gap-y-2 text-sm">
                    <dt class="text-slate-400">Attivi</dt><dd class="tabnum text-right text-white">{{ \App\Services\SiteStats::int($o['active']) }}</dd>
                    <dt class="text-slate-400">· con password</dt><dd class="tabnum text-right">{{ \App\Services\SiteStats::int($o['active_protected']) }}</dd>
                    <dt class="text-slate-400">· con limite di download</dt><dd class="tabnum text-right">{{ \App\Services\SiteStats::int($o['active_download_limited']) }}</dd>
                    <dt class="text-slate-400">· scadenza {{ implode(' / ', array_keys($o['active_by_days'])) }} giorni</dt><dd class="tabnum text-right">{{ implode(' / ', array_map([\App\Services\SiteStats::class, 'int'], $o['active_by_days'])) }}</dd>
                    <dt class="text-slate-400">· scaricati almeno una volta</dt><dd class="tabnum text-right">{{ \App\Services\SiteStats::int($o['active_downloaded']) }}</dd>
                    <dt class="text-slate-400">· download totali</dt><dd class="tabnum text-right">{{ \App\Services\SiteStats::int($o['active_downloads']) }}</dd>
                    <dt class="text-slate-400">· arrivati da una richiesta</dt><dd class="tabnum text-right">{{ \App\Services\SiteStats::int($o['active_from_requests']) }}</dd>
                    <dt class="text-slate-400">Eliminati dal mittente prima della scadenza ({{ $days }} gg)</dt><dd class="tabnum text-right">{{ \App\Services\SiteStats::int($sum('early_deletes')) }}</dd>
                    <dt class="text-slate-400">Upload in corso</dt><dd class="tabnum text-right">{{ \App\Services\SiteStats::int($o['uploading']) }} ({{ \App\Services\SiteStats::bytes($o['uploading_bytes']) }})</dd>
                    <dt class="text-slate-400">Scaduti, in attesa di pulizia</dt><dd class="tabnum text-right">{{ \App\Services\SiteStats::int($o['expired_waiting']) }}</dd>
                    <dt class="text-slate-400">Disattivati per abuso</dt><dd class="tabnum text-right">{{ \App\Services\SiteStats::int($o['disabled']) }}</dd>
                    <dt class="text-slate-400">Mittenti diversi (7 giorni)</dt><dd class="tabnum text-right">{{ \App\Services\SiteStats::int($o['uploaders_week']) }}</dd>
                    <dt class="text-slate-400">Mittenti bloccati</dt><dd class="tabnum text-right">{{ \App\Services\SiteStats::int($o['blocked_uploaders']) }}</dd>
                </dl>
                <h3 class="mb-2 mt-5 text-sm font-semibold text-slate-300">Dimensione dei file attivi</h3>
                @php $maxSize = max(1, max($o['sizes'])); @endphp
                <div class="space-y-1.5">
                    @foreach ($o['sizes'] as $label => $count)
                        <div class="flex items-center gap-3 text-xs">
                            <span class="w-28 shrink-0 text-slate-400">{{ $label }}</span>
                            <div class="h-2 flex-1 rounded-full bg-white/5"><div class="h-full rounded-full bg-cyan-500/70" style="width: {{ round($count / $maxSize * 100) }}%"></div></div>
                            <span class="tabnum w-10 text-right">{{ \App\Services\SiteStats::int($count) }}</span>
                        </div>
                    @endforeach
                </div>
            </div>

            @include('admin._funnel')
        </section>

{{-- Riquadri della panoramica, ricaricati ogni 30 secondi da admin.js. --}}
@php
    $S = \App\Services\SiteStats::class;
    $T = \App\Services\TrafficCap::class;
    $card = 'rounded-2xl border border-white/10 bg-ink-900 p-5';
    $link = $card.' block transition hover:border-indigo-400/50';
    $muted = 'text-xs text-slate-400';
    $big = 'tabnum mt-1 text-3xl font-bold text-white';
    $today = end($series);
    $traffic = $o['traffic'];
    $storageMax = (int) config('admin.storage_alert_bytes');
    $storagePct = $storageMax > 0 ? $o['stored_bytes'] / $storageMax * 100 : 0;
    $fb = $feedback['days'][30];
    $fbTot = $fb['up'] + $fb['down'];
    $names = ['database' => 'Database', 'scheduler' => 'Scheduler', 'queue' => 'Coda', 'storage' => 'Cloudflare R2'];
@endphp
<section class="grid gap-4 lg:grid-cols-2">
    <div class="{{ $card }}">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <h2 class="font-semibold text-white">{{ $T::countsDownloads() ? 'Traffico totale' : 'Caricamenti totali' }} {{ $T::monthly() ? 'del mese' : 'di oggi' }}</h2>
            @if ($traffic['limit'] !== $traffic['base_limit'])<x-admin-badge color="amber">tetto temporaneo</x-admin-badge>@endif
        </div>
        <p class="tabnum my-2 text-2xl font-bold text-white">{{ $S::bytes($traffic['used']) }} <span class="text-sm font-normal text-slate-400">/ {{ $traffic['limit'] > 0 ? $S::bytes($traffic['limit'], 0) : 'nessun tetto' }} · {{ number_format($traffic['percent'], 1, ',', '.') }}%</span></p>
        <x-admin-meter :percent="$traffic['percent']" label="Uso del tetto" />
        <p class="{{ $muted }} mt-2">{{ $T::countsDownloads() ? 'Caricati '.$S::bytes($traffic['upload']).' · scaricati '.$S::bytes($traffic['download']) : 'Scaricati '.$S::bytes($traffic['download']).', che non contano per il tetto' }}. Riparte il {{ $traffic['resets_at']->format('d/m/Y \a\l\l\e H:i') }}.</p>
    </div>
    <div class="{{ $card }}">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <h2 class="font-semibold text-white">Spazio occupato su R2</h2>
            @if ($o['storage_brake'])<x-admin-badge color="amber">solo scadenze brevi</x-admin-badge>@endif
            @if ($storagePct >= config('admin.storage_alert_percent'))<x-admin-badge color="rose">oltre l'{{ config('admin.storage_alert_percent') }}%</x-admin-badge>@endif
        </div>
        <p class="tabnum my-2 text-2xl font-bold text-white">{{ $S::bytes($o['stored_bytes']) }} <span class="text-sm font-normal text-slate-400">/ {{ $S::bytes($storageMax, 0) }} · {{ number_format($storagePct, 1, ',', '.') }}%</span></p>
        <x-admin-meter :percent="$storagePct" label="Spazio occupato" />
        <p class="{{ $muted }} mt-2">
            Quarantena compresa. La soglia serve solo ad avvisare.
            @if (\App\Services\StorageBrake::limit() > 0)
                Oltre {{ \App\Services\StorageBrake::label() }}, upload in corso compresi, si possono scegliere solo scadenze di {{ implode(' o ', \App\Services\StorageBrake::shortDays()) }} giorni.
            @endif
            @if ($storageReport)
                Ultimo controllo di R2 il {{ \Illuminate\Support\Carbon::createFromTimestamp($storageReport['at'], $S::timezone())->format('d/m H:i') }}: {{ $S::int($storageReport['objects']) }} file ({{ $S::bytes($storageReport['bytes']) }}), {{ $S::int($storageReport['orphans']) }} orfani, {{ $S::int($storageReport['uploads']) }} upload abbandonati{{ $storageReport['deleted'] ? ', eliminazione avviata' : '' }}.
            @else
                R2 non è ancora stato controllato.
            @endif
        </p>
    </div>
</section>

<section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <a href="{{ route('admin.stats') }}" class="{{ $link }} sm:col-span-2">
        <p class="{{ $muted }}">Visitatori oggi</p>
        <p class="{{ $big }}">{{ $S::int($visitors['today']) }}</p>
        <p class="{{ $muted }} mt-1">{{ $S::int($visitors['last30']) }} in 30 giorni · {{ $S::int($visitors['total']) }} in totale{{ $visitors['since'] ? ' dal '.$visitors['since']->format('d/m/Y') : '' }}. Ogni IP conta una volta al giorno.</p>
    </a>
    <a href="{{ route('admin.links', ['filtro' => 'attivi']) }}" class="{{ $link }}">
        <p class="{{ $muted }}">Link attivi</p>
        <p class="{{ $big }}">{{ $S::int($o['active']) }}</p>
        <p class="{{ $muted }} mt-1">{{ $S::int($o['uploading']) }} upload in corso · {{ $S::int($o['active_protected']) }} con password</p>
    </a>
    <a href="{{ route('admin.stats') }}" class="{{ $link }}">
        <p class="{{ $muted }}">Upload oggi</p>
        <p class="{{ $big }}">{{ $S::int($today['transfers_created']) }}</p>
        <p class="{{ $muted }} mt-1">{{ $S::int($today['transfers_completed']) }} completati · {{ $S::int($o['uploaders_today']) }} mittenti</p>
    </a>
    <a href="{{ route('admin.log', ['gruppo' => 'download']) }}" class="{{ $link }}">
        <p class="{{ $muted }}">Download oggi</p>
        <p class="{{ $big }}">{{ $S::int($today['downloads']) }}</p>
        <p class="{{ $muted }} mt-1">{{ $S::int(array_sum(array_column($series, 'downloads'))) }} in 30 giorni</p>
    </a>
    <a href="{{ route('admin.costs') }}" class="{{ $link }}">
        <p class="{{ $muted }}">Costo R2 stimato (mese)</p>
        <p class="{{ $big }}">{{ $S::money($cost['total']) }}</p>
        <p class="{{ $muted }} mt-1">{{ number_format($cost['gb'], 1, ',', '.') }} GB · {{ $S::int($cost['class_a']) }} op. A · {{ $S::int($cost['class_b']) }} op. B</p>
    </a>
    <a href="{{ route('admin.reports') }}" class="{{ $link }} {{ $o['reports_open'] ? 'border-rose-500/40' : '' }}">
        <p class="{{ $muted }}">Segnalazioni aperte</p>
        <p class="{{ $big }}">{{ $S::int($o['reports_open']) }}</p>
        <p class="{{ $muted }} mt-1">{{ $S::int($o['reports_30d']) }} ricevute in 30 giorni</p>
    </a>
    <a href="{{ route('admin.feedback') }}" class="{{ $link }}">
        <p class="{{ $muted }}">Feedback (30 giorni)</p>
        <p class="{{ $big }}">{{ $fbTot ? round($fb['up'] * 100 / $fbTot).'%' : '–' }} <span class="text-sm font-normal text-slate-400">positivi</span></p>
        <p class="{{ $muted }} mt-1">👍 {{ $S::int($fb['up']) }} · 👎 {{ $S::int($fb['down']) }} · {{ $S::int($o['feedback_new']) }} da leggere</p>
    </a>
    <div class="{{ $card }} sm:col-span-2 xl:col-span-4">
        <div class="flex items-center justify-between gap-3">
            <p class="{{ $muted }}">Stato del sistema</p>
            @if ($failedJobs > 0 && \App\Services\Admin\AdminAccounts::canWrite())
                <x-admin-action :action="route('admin.jobs.retry')" :label="'Riprova '.$failedJobs.($failedJobs === 1 ? ' fallita' : ' fallite')" />
            @endif
        </div>
        <ul class="mt-3 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
            @foreach ($health as $name => $check)
                <li class="flex items-center gap-2">
                    <span aria-hidden="true" class="h-2 w-2 shrink-0 rounded-full {{ $check['ok'] ? 'bg-emerald-400' : 'bg-rose-500' }}"></span>
                    <span class="text-slate-200">{{ $names[$name] ?? $name }}</span>
                    <span class="text-xs {{ $check['ok'] ? 'text-slate-400' : 'text-rose-300' }}">{{ $check['ok'] ? '' : 'errore: ' }}{{ $check['info'] }}</span>
                </li>
            @endforeach
        </ul>
    </div>
</section>

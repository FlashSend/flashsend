{{-- Riepilogo delle sezioni, ognuna con il link alla sua pagina. --}}
@php
    $S = \App\Services\SiteStats::class;
    $fb = $feedback['days'][30];
    $fbTot = $fb['up'] + $fb['down'];
    $link = 'group block rounded-2xl border border-white/10 bg-ink-900 p-5 transition hover:border-indigo-400/50';
    $alerts = ($logCounts['wrong_password'] ?? 0) + ($logCounts['password_locked'] ?? 0) + ($logCounts['upload_blocked'] ?? 0) + ($logCounts['admin_login_failed'] ?? 0) + ($logCounts['rate_limited'] ?? 0);
@endphp
<section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
    <a href="{{ route('admin.reports') }}" class="{{ $link }} {{ $o['reports_open'] ? 'border-rose-500/40' : '' }}">
        <p class="text-xs text-slate-400">Segnalazioni aperte</p>
        <p class="tabnum mt-1 text-3xl font-bold {{ $o['reports_open'] ? 'text-rose-300' : 'text-white' }}">{{ $S::int($o['reports_open']) }}</p>
        <p class="mt-1 text-xs text-slate-400">{{ $S::int($o['reports_30d']) }} negli ultimi 30 giorni · {{ $S::int($o['disabled']) }} link disattivati</p>
        <p class="mt-3 text-xs font-semibold text-indigo-300 group-hover:text-indigo-200">Apri le segnalazioni →</p>
    </a>
    <a href="{{ route('admin.log') }}" class="{{ $link }}">
        <p class="text-xs text-slate-400">Eventi di sicurezza (24 ore)</p>
        <p class="tabnum mt-1 text-3xl font-bold text-white">{{ $S::int((int) $logCounts->sum()) }}</p>
        <p class="mt-1 text-xs {{ $alerts ? 'text-amber-300' : 'text-slate-400' }}">{{ $S::int($alerts) }} da controllare (password errate, blocchi, troppe richieste)</p>
        <p class="mt-3 text-xs font-semibold text-indigo-300 group-hover:text-indigo-200">Apri il log →</p>
    </a>
    <a href="{{ route('admin.stats') }}" class="{{ $link }}">
        <p class="text-xs text-slate-400">Ultimi 30 giorni</p>
        <p class="tabnum mt-1 text-3xl font-bold text-white">{{ $S::int($sum('transfers_created')) }} <span class="text-sm font-normal text-slate-400">transfer</span></p>
        <p class="mt-1 text-xs text-slate-400">{{ $S::bytes($sum('bytes_created')) }} caricati · {{ $S::int($sum('downloads')) }} download</p>
        <p class="mt-3 text-xs font-semibold text-indigo-300 group-hover:text-indigo-200">Apri le statistiche →</p>
    </a>
    <a href="{{ route('admin.feedback') }}" class="{{ $link }}">
        <p class="text-xs text-slate-400">Feedback (30 giorni)</p>
        <p class="tabnum mt-1 text-3xl font-bold text-white">{{ $fbTot ? round($fb['up'] * 100 / $fbTot).'%' : '–' }} <span class="text-sm font-normal text-slate-400">positivi</span></p>
        <p class="mt-1 text-xs text-slate-400">👍 {{ $S::int($fb['up']) }} · 👎 {{ $S::int($fb['down']) }} · {{ $S::int($o['requests_open']) }} richieste di file aperte</p>
        <p class="mt-3 text-xs font-semibold text-indigo-300 group-hover:text-indigo-200">Apri feedback e richieste →</p>
    </a>
    <a href="{{ route('admin.costs') }}" class="{{ $link }}">
        <p class="text-xs text-slate-400">Costo R2 stimato (mese)</p>
        <p class="tabnum mt-1 text-3xl font-bold text-emerald-300">{{ $S::money($cost['total']) }}</p>
        <p class="mt-1 text-xs text-slate-400">{{ number_format($cost['gb'], 2, ',', '.') }} GB occupati</p>
        <p class="mt-3 text-xs font-semibold text-indigo-300 group-hover:text-indigo-200">Apri i costi →</p>
    </a>
    <a href="{{ route('admin.stats') }}" class="{{ $link }}">
        <p class="text-xs text-slate-400">Mittenti</p>
        <p class="tabnum mt-1 text-3xl font-bold text-white">{{ $S::int($o['uploaders_week']) }} <span class="text-sm font-normal text-slate-400">in 7 giorni</span></p>
        <p class="mt-1 text-xs text-slate-400">{{ $S::int($o['blocked_uploaders']) }} bloccati</p>
        <p class="mt-3 text-xs font-semibold text-indigo-300 group-hover:text-indigo-200">Dettagli →</p>
    </a>
</section>

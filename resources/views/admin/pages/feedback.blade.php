@php
    use App\Services\SiteStats as S;
    $canWrite = \App\Services\Admin\AdminAccounts::canWrite();
    $card = 'rounded-2xl border border-white/10 bg-ink-900 p-5';
    $muted = 'text-xs text-slate-400';
    $today = end($series);
    $sum = fn ($m) => array_sum(array_column($series, $m));
    $views = ['nuovi' => 'Da leggere', 'commenti' => 'Con commento', 'tutti' => 'Tutti'];
@endphp
<x-admin-shell active="feedback" title="Feedback" :reports-open="$reportsOpen" :traffic="$trafficStatus">
    <section class="grid gap-4 md:grid-cols-3">
        @foreach ($feedback['days'] as $d => $f)
            @php $tot = $f['up'] + $f['down']; $pct = $tot ? round($f['up'] * 100 / $tot) : null; @endphp
            <div class="{{ $card }}">
                <p class="{{ $muted }}">Ultimi {{ $d }} giorni</p>
                <p class="tabnum mt-1 text-2xl font-bold text-white">{{ $pct === null ? '–' : $pct.'%' }} <span class="text-sm font-normal text-slate-400">positivi</span></p>
                <p class="tabnum mt-1 text-sm text-slate-300">👍 {{ S::int($f['up']) }} · 👎 {{ S::int($f['down']) }}</p>
            </div>
        @endforeach
        <div class="{{ $card }}">
            <p class="{{ $muted }}">Richieste di file</p>
            <p class="tabnum mt-1 text-2xl font-bold text-white">{{ S::int($o['requests_open']) }} <span class="text-sm font-normal text-slate-400">aperte</span></p>
            <p class="tabnum mt-1 text-sm text-slate-300">{{ S::int($today['requests_created']) }} create oggi · {{ S::int($o['requests_30d']) }} in 30 giorni · {{ S::int($sum('request_uploads')) }} file ricevuti</p>
        </div>
    </section>
    <section class="{{ $card }}">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <nav class="flex gap-1.5" aria-label="Filtri">
                @foreach ($views as $key => $label)
                    <a href="{{ route('admin.feedback', ['vista' => $key]) }}" class="rounded-full px-3 py-1 text-xs transition {{ $view === $key ? 'bg-indigo-500 font-semibold text-white' : 'bg-white/5 text-slate-300 hover:bg-white/10' }}">{{ $label }}@if ($key === 'nuovi') <span class="opacity-70">{{ $o['feedback_new'] }}</span>@endif</a>
                @endforeach
            </nav>
            @if ($canWrite && $o['feedback_new'] > 0)
                <x-admin-action :action="route('admin.feedback.all')" label="Segna tutti come gestiti" />
            @endif
        </div>
        <ul class="mt-4 divide-y divide-white/5 text-sm">
            @forelse ($items as $f)
                <li class="flex flex-wrap items-start justify-between gap-3 py-3">
                    <div class="min-w-0 flex-1">
                        <p class="{{ $muted }}"><span aria-label="{{ $f->positive ? 'Positivo' : 'Negativo' }}">{{ $f->positive ? '👍' : '👎' }}</span> · {{ $f->created_at->timezone(S::timezone())->format('d/m/Y H:i') }} · {{ $f->context === 'request' ? 'richiesta di file' : 'invio' }}{{ $f->handled_at ? ' · gestito' : '' }}</p>
                        @if ($f->comment)<p class="mt-1 whitespace-pre-line break-words text-slate-100">{{ $f->comment }}</p>@endif
                    </div>
                    @if ($canWrite)
                        <x-admin-action :action="route('admin.feedback.update', $f)" :label="$f->handled_at ? 'Riapri' : 'Segna come gestito'" />
                    @endif
                </li>
            @empty
                <li class="py-6 text-slate-400">{{ $view === 'nuovi' ? 'Hai letto tutti i feedback.' : 'Nessun feedback.' }}</li>
            @endforelse
        </ul>
        @include('admin._pages', ['p' => $items])
        <p class="{{ $muted }} mt-3">Anonimi: nessun IP e nessun legame con il file.</p>
    </section>
</x-admin-shell>

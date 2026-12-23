@props(['active' => 'overview', 'title' => 'Admin', 'reportsOpen' => 0, 'traffic' => null])
{{-- Struttura comune dell'area admin: menu laterale, avvisi, contenuto e finestra di conferma. --}}
@php
    $menu = [
        'overview' => ['Panoramica', 'admin.dashboard', 'M3 12l9-9 9 9M5 10v10h14V10'],
        'links' => ['Link e file', 'admin.links', 'M10 14a4 4 0 005.7 0l3-3A4 4 0 0013 5.3l-1 1M14 10a4 4 0 00-5.7 0l-3 3A4 4 0 0011 18.7l1-1'],
        'reports' => ['Abusi e quarantena', 'admin.reports', 'M3 21V4m0 0h13l-2 4 2 4H3'],
        'bans' => ['IP bloccati', 'admin.bans', 'M12 3a9 9 0 100 18 9 9 0 000-18zM5.6 5.6l12.8 12.8'],
        'log' => ['Log', 'admin.log', 'M4 6h16M4 12h16M4 18h10'],
        'feedback' => ['Feedback', 'admin.feedback', 'M7 10v10H4V10h3zm0 0l4-7a2 2 0 012 2v4h5a2 2 0 012 2l-2 7a2 2 0 01-2 1H7'],
        'stats' => ['Statistiche', 'admin.stats', 'M4 20V10m6 10V4m6 16v-7m4 7H2'],
        'costs' => ['Costi R2', 'admin.costs', 'M12 3v18m4-14H10a3 3 0 000 6h4a3 3 0 010 6H7'],
        'audit' => ['Sicurezza e registro', 'admin.audit', 'M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6l8-3z'],
    ];
    $account = \App\Services\Admin\AdminAccounts::current();
    if (($account['id'] ?? null) === \App\Services\Admin\AdminAccounts::OWNER) {
        $menu['alerts'] = ['Avvisi', 'admin.alerts', 'M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 10-12 0v3.2a2 2 0 01-.6 1.4L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9'];
        $menu['users'] = ['Amministratori', 'admin.users', 'M16 19v-1a4 4 0 00-4-4H6a4 4 0 00-4 4v1m18 0v-1a4 4 0 00-3-3.9M13 4.1a4 4 0 010 7.8M9 11a4 4 0 100-8 4 4 0 000 8z'];
    }
    $S = \App\Services\SiteStats::class;
    [$capName, $capSubject] = \App\Services\TrafficCap::countsDownloads() ? ['del traffico', 'Traffico'] : ['dei caricamenti', 'Caricamenti'];
@endphp
<x-admin-layout :title="$title">
    <div class="flex min-h-screen flex-col lg:flex-row">
        <aside class="border-b border-white/5 bg-ink-900/60 lg:sticky lg:top-0 lg:h-screen lg:w-60 lg:shrink-0 lg:border-b-0 lg:border-r">
            <div class="flex h-14 items-center gap-2 px-5 font-bold text-white">
                <x-logo-mark class="h-6 w-6" />
                {{ config('filedrop.brand') }} <span class="rounded bg-indigo-500/20 px-2 py-0.5 text-xs font-semibold text-indigo-300">Admin</span>
            </div>
            <nav class="flex gap-1 overflow-x-auto px-3 pb-3 lg:flex-col lg:overflow-visible lg:pb-0" aria-label="Sezioni admin">
                @foreach ($menu as $key => [$label, $route, $icon])
                    <a href="{{ route($route) }}" @if ($active === $key) aria-current="page" @endif
                       class="flex shrink-0 items-center gap-3 whitespace-nowrap rounded-lg px-3 py-2 text-sm transition {{ $active === $key ? 'bg-indigo-500/15 font-semibold text-white' : 'text-slate-400 hover:bg-white/5 hover:text-white' }}">
                        <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icon }}"/></svg>
                        {{ $label }}
                        @if ($key === 'reports' && $reportsOpen > 0)
                            <span class="ml-auto rounded-full bg-rose-500 px-1.5 text-xs font-bold text-white">{{ $reportsOpen }}</span>
                        @endif
                    </a>
                @endforeach
            </nav>
            @if ($account)
                <p class="hidden px-5 pt-4 text-xs text-slate-500 lg:block">Connesso come <strong class="text-slate-300">{{ $account['name'] }}</strong>@if ($account['role'] === 'readonly') · sola consultazione @endif</p>
            @endif
            <form method="POST" action="{{ route('admin.logout') }}" class="hidden px-3 pt-4 lg:block">@csrf
                <button class="w-full rounded-lg border border-white/10 px-3 py-2 text-left text-sm text-slate-300 transition hover:bg-white/5">Esci</button>
            </form>
        </aside>

        <main class="min-w-0 flex-1 space-y-6 px-4 py-6 sm:px-8">
            <div class="flex items-center justify-between gap-3">
                <h1 class="text-xl font-bold text-white">{{ $title }}</h1>
                <form method="POST" action="{{ route('admin.logout') }}" class="lg:hidden">@csrf
                    <button class="rounded-lg border border-white/10 px-3 py-1.5 text-xs font-semibold text-slate-300">Esci</button>
                </form>
            </div>

            @if ($traffic && $traffic['alert'] >= 80)
                <div role="alert" class="rounded-lg border px-4 py-3 text-sm {{ $traffic['alert'] >= 95 ? 'border-rose-500/50 bg-rose-500/15 text-rose-200' : 'border-amber-500/40 bg-amber-500/10 text-amber-200' }}">
                    <strong>
                        @if ($traffic['alert'] === 100)
                            Tetto {{ $capName }} raggiunto: {{ $S::bytes($traffic['used']) }} su {{ $S::bytes($traffic['limit'], 0) }}.
                        @else
                            {{ $capSubject }} oltre il {{ $traffic['alert'] }}% del tetto: {{ $S::bytes($traffic['used']) }} su {{ $S::bytes($traffic['limit'], 0) }}.
                        @endif
                    </strong>
                    @if ($traffic['refused_at'])
                        {{ \App\Services\TrafficCap::countsDownloads() ? 'Upload e download che non ci stanno' : 'Gli upload che non ci stanno' }} vengono rifiutati dalle {{ $traffic['refused_at']->timezone($S::timezone())->format('H:i') }}.
                    @endif
                    Riparte il {{ $traffic['resets_at']->format('d/m/Y \a\l\l\e H:i') }}.
                    @if ($active !== 'overview' && \App\Services\Admin\AdminAccounts::canWrite())<a href="{{ route('admin.dashboard') }}" class="font-semibold underline">Gestisci il tetto</a>@endif
                </div>
            @endif
            @if (session('status'))
                <p class="rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300" role="status">{{ session('status') }}</p>
            @endif
            @if ($errors->any())
                <p class="rounded-lg border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300" role="alert">{{ $errors->first() }}</p>
            @endif

            {{ $slot }}

            <p class="pt-4 text-center text-xs text-slate-500">Nomi e contenuti dei file non si vedono: sono cifrati nel browser di chi carica. Orari: {{ $S::timezone() }}.</p>
        </main>
    </div>

    <dialog id="confirm-dialog" class="m-auto w-full max-w-md rounded-2xl border border-white/10 bg-ink-900 p-6 text-slate-200 shadow-2xl backdrop:bg-black/70">
        <form method="dialog">
            <p data-text class="text-sm leading-relaxed"></p>
            <div class="mt-6 flex justify-end gap-3">
                <button value="" autofocus class="rounded-lg border border-white/10 px-4 py-2 text-sm font-semibold text-slate-300 transition hover:bg-white/5">Annulla</button>
                <button value="ok" data-base="rounded-lg px-4 py-2 text-sm font-semibold text-white transition" class="rounded-lg bg-rose-500 px-4 py-2 text-sm font-semibold text-white">Conferma</button>
            </div>
        </form>
    </dialog>
</x-admin-layout>

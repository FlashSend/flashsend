{{--
    Scelta tra inviare e ricevere, sopra il modulo della home e di /richiedi.
    Sono due link normali. $current: 'send' oppure 'request'.
--}}
@php
    $modes = [
        'send' => [route('home'), __('Invia file')],
        'request' => [route(app()->getLocale() === 'it' ? 'requests.create' : 'requests.create.en'), __('Ricevi file')],
    ];
@endphp
<nav data-mode-switch class="grid grid-cols-2 gap-1 rounded-2xl border border-white/10 bg-white/[0.03] p-1 text-sm font-semibold" aria-label="{{ __('Invia o ricevi') }}">
    @foreach ($modes as $mode => [$url, $label])
        <a href="{{ $url }}" @if ($mode === $current) aria-current="page" @endif
           class="flex items-center justify-center gap-2 rounded-xl px-4 py-2.5 transition {{ $mode === $current ? 'bg-indigo-600 text-white shadow shadow-indigo-600/40' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">
            <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $mode === 'send' ? 'M12 16V4m0 0L7 9m5-5 5 5M4 20h16' : 'M12 4v12m0 0-5-5m5 5 5-5M4 20h16' }}"/></svg>
            {{ $label }}
        </a>
    @endforeach
</nav>

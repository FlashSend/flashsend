@php
    use App\Services\SiteStats as S;
    $today = isset($series) ? end($series) : null;
    $sum = fn ($m) => isset($series) ? array_sum(array_column($series, $m)) : 0;
    $card = "rounded-2xl border border-white/10 bg-ink-900 p-5";
    $muted = "text-xs text-slate-400";
    $btn = "rounded-lg px-3 py-1.5 text-xs font-semibold transition";
@endphp
<x-admin-shell active="stats" title="Statistiche" :reports-open="$reportsOpen" :traffic="$trafficStatus">
    @include('admin._charts')
</x-admin-shell>

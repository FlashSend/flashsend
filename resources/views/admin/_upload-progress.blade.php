{{-- Avanzamento di un upload in corso: si legge da R2 solo premendo "Aggiorna" (App\Services\Admin\UploadProgress). --}}
@php
    $p = app(\App\Services\Admin\UploadProgress::class)->last($t);
    $time = fn (?int $ts) => $ts ? \Illuminate\Support\Carbon::createFromTimestamp($ts)->timezone(\App\Services\SiteStats::timezone())->format('d/m H:i') : null;
@endphp
<span class="flex flex-wrap items-center gap-2 text-xs">
    @if ($p)
        <span class="tabnum text-slate-200">{{ rtrim(rtrim(number_format($p['percent'], 1, ',', ''), '0'), ',') }}%</span>
        @if ($p['stalled'])
            <x-admin-badge color="amber">Fermo dalle {{ $time($p['last_part_at']) }}</x-admin-badge>
        @endif
        <span class="text-slate-500">
            {{ \App\Services\SiteStats::bytes($p['bytes']) }} di {{ \App\Services\SiteStats::bytes($p['size']) }}, letto alle {{ $time($p['checked_at']) }}@if (! $p['stalled'] && $p['last_part_at']), ultima parte alle {{ $time($p['last_part_at']) }}@endif
        </span>
    @else
        <span class="text-slate-500">Percentuale non ancora letta</span>
    @endif
    <x-admin-action :action="route('admin.links.progress', $t->uuid)" label="Aggiorna" />
</span>

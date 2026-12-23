@props(['percent', 'label'])
{{-- Barra di avanzamento: gialla dall'80%, rossa dal 95%. --}}
<div role="progressbar" aria-label="{{ $label }}" aria-valuenow="{{ round($percent) }}" aria-valuemin="0" aria-valuemax="100" class="h-2.5 overflow-hidden rounded-full bg-white/10">
    <div class="h-full rounded-full {{ $percent >= 95 ? 'bg-rose-500' : ($percent >= 80 ? 'bg-amber-400' : 'bg-indigo-500') }}" style="width: {{ round(min(100, $percent), 1) }}%"></div>
</div>

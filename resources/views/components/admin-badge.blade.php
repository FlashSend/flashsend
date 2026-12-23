@props(['color' => 'slate'])
@php
    $colors = ['emerald' => 'bg-emerald-500/20 text-emerald-300', 'rose' => 'bg-rose-500/20 text-rose-300', 'amber' => 'bg-amber-500/20 text-amber-300', 'slate' => 'bg-slate-500/20 text-slate-300', 'indigo' => 'bg-indigo-500/20 text-indigo-300'];
@endphp
<span {{ $attributes->merge(['class' => 'inline-block whitespace-nowrap rounded px-2 py-0.5 text-xs font-semibold '.($colors[$color] ?? $colors['slate'])]) }}>{{ $slot }}</span>

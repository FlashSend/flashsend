@props(['action', 'label', 'confirm' => null, 'danger' => false, 'primary' => false])
{{-- Pulsante che invia una POST, con finestra di conferma facoltativa. Lo slot può contenere altri campi. --}}
<form method="POST" action="{{ $action }}" @if ($confirm) data-confirm="{{ $confirm }}" @endif @if ($danger) data-danger @endif {{ $attributes->merge(['class' => 'flex flex-wrap items-center gap-2']) }}>
    @csrf
    {{ $slot }}
    <button class="rounded-lg px-3 py-1.5 text-xs font-semibold transition {{ $danger ? 'bg-rose-500 text-white hover:bg-rose-400' : ($primary ? 'bg-indigo-500 text-white hover:bg-indigo-400' : 'border border-white/10 text-slate-300 hover:bg-white/5') }}">{{ $label }}</button>
</form>

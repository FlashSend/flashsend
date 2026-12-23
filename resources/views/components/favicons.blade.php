{{-- Icona della scheda e della schermata Home del telefono. Il ?v= fa scaricare quella nuova quando cambia. --}}
@php $icon = fn (string $path) => asset($path).'?v='.(@filemtime(public_path($path)) ?: '0'); @endphp
<link rel="icon" href="{{ $icon('favicon.ico') }}" sizes="32x32">
<link rel="icon" href="{{ $icon('img/simbolo.svg') }}" type="image/svg+xml">
<link rel="apple-touch-icon" href="{{ $icon('img/icona-telefono.png') }}">

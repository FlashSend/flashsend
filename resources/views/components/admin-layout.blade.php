@props(['title' => 'Admin'])
{{-- Layout dell'area admin: niente header/footer pubblici, noindex. --}}
<!DOCTYPE html>
<html lang="it" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow, noarchive">
    <meta name="referrer" content="no-referrer">
    <title>{{ $title }} · {{ config('filedrop.brand') }} admin</title>
    <x-favicons />
    {{-- Font Inter dal nostro dominio (public/fonts): crossorigin serve al preload dei font --}}
    <link rel="preload" href="{{ asset('fonts/inter-latin.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ asset('css/fonts.css') }}?v={{ filemtime(public_path('css/fonts.css')) }}">
    @if (is_file(public_path('css/app.css')))
        <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
    @else
        <script defer src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4.3.5/dist/index.global.js"
                integrity="sha384-t+qLIxS5zM/KF99/doWY+dxTsavdvgayaZt8A9ntLsUjEkiXzYl5M3Ij8zVFPL9j" crossorigin="anonymous"></script>
        <style type="text/tailwindcss">
            @theme {
                --font-sans: 'Inter', ui-sans-serif, system-ui, sans-serif;
                --color-ink-950: #0B0F19;
                --color-ink-900: #0F172A;
                --color-ink-800: #172033;
            }
        </style>
    @endif
    <script defer src="{{ asset('js/link-key.js') }}?v={{ filemtime(public_path('js/link-key.js')) }}"></script>
    {{-- Prima le librerie della pagina: admin.js le usa appena parte. --}}
    @stack('head-scripts')
    <script defer src="{{ asset('js/admin.js') }}?v={{ filemtime(public_path('js/admin.js')) }}"></script>
    {{-- Stile minimo valido anche prima che Tailwind sia caricato --}}
    <style>
        body { background: #0B0F19; color: #e2e8f0; font-family: Inter, system-ui, sans-serif; margin: 0; }
        .tabnum { font-variant-numeric: tabular-nums; }
    </style>
</head>
<body class="min-h-full bg-ink-950 font-sans text-slate-200 antialiased">
    {{-- Cloudflare non deve riscrivere gli indirizzi email: aggiungerebbe un suo script alla pagina. --}}
    <!--email_off-->
    {{ $slot }}
    <!--/email_off-->
</body>
</html>

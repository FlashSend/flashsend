@props(['title' => null, 'step' => null, 'metaTitle' => null, 'description' => null, 'canonical' => null, 'robots' => null, 'alternates' => []])
{{--
    Layout condiviso: header con logo FlashSend, selettore lingua, footer.
    $step: null (nessun indicatore) oppure il nome di una proprietà Alpine che contiene lo step corrente.
--}}
@php
    $locale = app()->getLocale();
    $locales = config('filedrop.locales', ['en' => 'EN']);
    // SEO: la home e le guide sono indicizzabili, il resto (pagine di download) no.
    $isHome = request()->routeIs('home');
    $robots ??= $isHome ? 'index, follow' : 'noindex';
    $description ??= $isHome ? __('Invia file fino a 30 GB gratis e senza account. Cifratura end-to-end nel browser, link che scade da solo dopo 1-30 giorni.') : null;
    // Home: stesso URL in più lingue. ?lang=xx è la versione fissa di ogni lingua (hreflang).
    $langParam = request()->query('lang');
    $canonical ??= $isHome ? (is_string($langParam) && isset($locales[$langParam]) ? url('/').'?lang='.$langParam : url('/')) : null;
    $metaTitle ??= $isHome ? __('Invia file grandi gratis fino a 30 GB, cifrati').' · '.config('filedrop.brand') : null;
    // Le guide SEO hanno un indirizzo per lingua: $alternates (lingua => URL) serve a hreflang e al selettore.
    $localeLocked = (bool) (request()->route()?->defaults['locale'] ?? false);
    $ogLocales = ['it' => 'it_IT', 'en' => 'en_US', 'es' => 'es_ES', 'fr' => 'fr_FR', 'de' => 'de_DE'];
    // Traduzioni per il JavaScript (public/js/i18n.js): solo quelle diverse dalla chiave italiana.
    $i18n = collect(app('translator')->getLoader()->load($locale, '*', '*'))
        ->filter(fn ($v, $k) => is_string($v) && $v !== $k)->all();
    $staticCss = is_file(public_path('css/app.css'));
    $asset = fn (string $path) => asset($path).'?v='.(is_file(public_path($path)) ? filemtime(public_path($path)) : '0');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $locale) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @if (config('filedrop.google_site_verification'))
        <meta name="google-site-verification" content="{{ config('filedrop.google_site_verification') }}">
    @endif
    <meta name="robots" content="{{ $robots }}">
    <title>@if ($metaTitle){{ $metaTitle }}@else{{ $title ? $title.' · ' : '' }}{{ config('filedrop.brand') }}@endif</title>
    @if ($description)
        <meta name="description" content="{{ $description }}">
        <meta property="og:description" content="{{ $description }}">
    @endif
    @if ($canonical)
        <link rel="canonical" href="{{ $canonical }}">
        <meta property="og:url" content="{{ $canonical }}">
    @endif
    @if ($isHome)
        @foreach ($locales as $code => $label)
            <link rel="alternate" hreflang="{{ $code }}" href="{{ url('/') }}?lang={{ $code }}">
        @endforeach
        <link rel="alternate" hreflang="x-default" href="{{ url('/') }}">
    @elseif (count($alternates) > 1)
        @foreach ($alternates as $code => $alternate)
            <link rel="alternate" hreflang="{{ $code }}" href="{{ $alternate }}">
        @endforeach
        <link rel="alternate" hreflang="x-default" href="{{ $alternates['en'] }}">
    @endif
    <meta property="og:type" content="website">
    <meta property="og:locale" content="{{ $ogLocales[$locale] ?? 'en_US' }}">
    <meta property="og:site_name" content="{{ config('filedrop.brand') }}">
    <meta property="og:title" content="{{ $metaTitle ?? ($title ? $title.' · ' : '').config('filedrop.brand') }}">

    <x-favicons />
    {{-- Font Inter dal nostro dominio (public/fonts): crossorigin serve al preload dei font --}}
    <link rel="preload" href="{{ asset('fonts/inter-latin.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ asset('css/fonts.css') }}?v={{ filemtime(public_path('css/fonts.css')) }}">

    @if ($staticCss)
        {{-- CSS di Tailwind generato con la Standalone CLI (vedi docs/FILEDROP.md, "CSS statico") --}}
        <link rel="stylesheet" href="{{ $asset('css/app.css') }}">
    @else
        {{-- Ripiego finché public/css/app.css non esiste: Tailwind generato nel browser --}}
        <script defer src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4.3.5/dist/index.global.js"
                integrity="sha384-t+qLIxS5zM/KF99/doWY+dxTsavdvgayaZt8A9ntLsUjEkiXzYl5M3Ij8zVFPL9j" crossorigin="anonymous"></script>
        <style type="text/tailwindcss">
            @theme {
                --font-sans: 'Inter', ui-sans-serif, system-ui, sans-serif;
                --color-ink-950: #0B0F19;
                --color-ink-900: #0F172A;
                --color-ink-800: #172033;
                --color-brand-cyan: #06B6D4;
                --color-brand-violet: #8B5CF6;
            }
        </style>
    @endif

    {{-- CSS normale: valido subito, prima che Alpine sia caricato --}}
    <style>
        [x-cloak] { display: none !important; }
    </style>

    {{--
        Nessun build step e nessun CDN di script: librerie in public/js/vendor.
        Tutti gli script sono "defer": partono dopo il parsing, nell'ordine scritto.
        Alpine (build CSP: niente eval, la CSP non ha 'unsafe-eval') va per ultimo,
        così trova già registrati i componenti (alpine:init).
    --}}
    <script type="application/json" id="i18n-strings">{!! json_encode((object) $i18n, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
    <script defer src="{{ $asset('js/i18n.js') }}"></script>
    <script defer src="{{ $asset('js/link-key.js') }}"></script>
    <script defer src="{{ $asset('js/vendor/qrcode-generator-2.0.4.js') }}"></script>
    {{-- Moduli della pagina (public/js), sempre prima di Alpine --}}
    @stack('head-scripts')
    <script defer src="{{ $asset('js/vendor/alpine-csp-3.17.6.min.js') }}"></script>

    {{-- Tag extra per pagina (es. JSON-LD delle guide SEO) --}}
    @stack('head')
</head>
<body class="min-h-full bg-ink-950 font-sans text-slate-200 antialiased selection:bg-violet-500/40">
    {{-- Cloudflare non deve riscrivere gli indirizzi email: aggiungerebbe un suo script alla pagina. --}}
    <!--email_off-->
    {{-- Bagliori di sfondo --}}
    <div aria-hidden="true" class="pointer-events-none fixed inset-0 -z-10 overflow-hidden">
        <div class="absolute -left-40 -top-40 h-[32rem] w-[32rem] rounded-full bg-indigo-600/15 blur-3xl"></div>
        <div class="absolute -right-40 top-1/3 h-[28rem] w-[28rem] rounded-full bg-violet-600/10 blur-3xl"></div>
        <div class="absolute bottom-0 left-1/3 h-72 w-72 rounded-full bg-cyan-500/5 blur-3xl"></div>
    </div>

    <div class="flex min-h-screen flex-col" {{ $attributes }}>
        <header class="border-b border-white/5 bg-ink-950/60 backdrop-blur">
            <div class="mx-auto flex h-16 max-w-6xl items-center justify-between gap-2 px-4 sm:gap-3 sm:px-6">
                <a href="{{ route('home') }}" class="flex items-center gap-2 sm:gap-3">
                    <x-logo-mark class="h-8 w-8 rounded-lg shadow-lg shadow-violet-600/30" />
                    <span class="text-lg font-bold tracking-tight text-white">Flash<span class="text-indigo-400">Send</span></span>
                </a>

                <div class="flex items-center gap-2 sm:gap-3">
                    {{ $nav ?? '' }}
                    {{-- Codice pubblico su GitHub: solo icona, semplice link. Su telefono solo in home e da 360px; il link nel footer c'è sempre --}}
                    @if (config('filedrop.source_url'))
                        <a data-github-nav href="{{ config('filedrop.source_url') }}" target="_blank" rel="noopener noreferrer"
                           aria-label="{{ __('Codice su GitHub') }}" title="{{ __('Codice su GitHub') }}"
                           class="{{ $isHome ? 'hidden min-[360px]:inline-flex' : 'hidden sm:inline-flex' }} shrink-0 items-center rounded-xl p-1.5 text-slate-300 transition hover:bg-white/5 hover:text-white">
                            <x-github-icon class="h-4 w-4" />
                        </a>
                    @endif
                    {{-- Gruppo Telegram: solo icona, semplice link. Su telefono solo in home; nelle altre pagine resta nel footer --}}
                    @if (config('filedrop.telegram_url'))
                        <a data-telegram-nav href="{{ config('filedrop.telegram_url') }}" target="_blank" rel="noopener noreferrer"
                           aria-label="{{ __('Entra nel gruppo Telegram') }}" title="{{ __('Entra nel gruppo Telegram') }}"
                           class="{{ $isHome ? 'inline-flex' : 'hidden sm:inline-flex' }} shrink-0 items-center rounded-xl p-1.5 text-sky-400 transition hover:bg-sky-400/10 hover:text-sky-300">
                            <x-telegram-icon class="h-4 w-4" />
                        </a>
                    @endif
                    {{-- Ko-fi: semplice link, nessuno script di Ko-fi. Su telefono resta solo la tazza, e sotto i 390px c'è solo in home per non mandare a capo il pulsante accanto --}}
                    @if (config('filedrop.donate_url'))
                        <a data-kofi-nav href="{{ config('filedrop.donate_url') }}" target="_blank" rel="noopener noreferrer"
                           aria-label="{{ __('Supporta il progetto') }}" title="{{ __('Supporta il progetto') }} (Ko-fi)"
                           class="{{ $isHome ? 'inline-flex' : 'hidden min-[390px]:inline-flex' }} shrink-0 items-center gap-1.5 rounded-xl px-1 py-1.5 text-xs font-medium text-amber-200 transition hover:bg-amber-400/10 hover:text-amber-100 sm:border sm:border-amber-400/30 sm:px-3">
                            <span aria-hidden="true">☕</span><span class="hidden whitespace-nowrap sm:inline">{{ __('Supporta il progetto') }}</span>
                        </a>
                    @endif
                    @if (! $localeLocked || count($alternates) > 1)
                        <x-language-switcher :urls="$alternates" />
                    @endif
                </div>
            </div>
        </header>

        <main class="flex flex-1 flex-col">
            {{ $slot }}
        </main>

        <footer class="border-t border-white/5">
            {{-- Guide SEO (config/seo.php) nella lingua della pagina --}}
            @if ($guides = \App\Support\SeoGuides::pages($locale))
                <nav class="mx-auto max-w-6xl border-b border-white/5 px-4 py-5 sm:px-6" aria-label="{{ __('Guide') }}">
                    <p class="text-center text-xs font-semibold uppercase tracking-wider text-slate-500 sm:text-left">{{ __('Guide') }}</p>
                    <ul class="mt-3 flex flex-wrap justify-center gap-x-5 gap-y-2 text-sm text-slate-400 sm:justify-start">
                        @foreach ($guides as $guideSlug => $guide)
                            <li><a href="{{ \App\Support\SeoGuides::url($guideSlug, $locale) }}" class="transition hover:text-white">{{ $guide['nav'] }}</a></li>
                        @endforeach
                    </ul>
                </nav>
            @endif
            <div class="mx-auto flex max-w-6xl flex-col items-center justify-center gap-3 px-4 py-5 text-xs text-slate-500 sm:flex-row sm:px-6">
                <nav class="flex flex-wrap items-center justify-center gap-x-4 gap-y-1" aria-label="{{ __('Note legali') }}">
                    <a href="{{ route($locale === 'it' ? 'requests.create' : 'requests.create.en') }}" class="transition hover:text-slate-300">{{ __('Richiedi un file') }}</a>
                    <a href="{{ route('security') }}" class="transition hover:text-slate-300">{{ __('Sicurezza') }}</a>
                    <a href="{{ route('project') }}" class="transition hover:text-slate-300">{{ __('Il progetto') }}</a>
                    <a href="{{ route('legal.terms') }}" class="transition hover:text-slate-300">{{ __('Termini') }}</a>
                    <a href="{{ route('legal.privacy') }}" class="transition hover:text-slate-300">Privacy</a>
                    <a href="{{ route('legal.cookies') }}" class="transition hover:text-slate-300">Cookie</a>
                    <a href="{{ route('legal.abuse') }}" class="transition hover:text-slate-300">{{ __('Segnala un abuso') }}</a>
                    <a href="mailto:{{ config('filedrop.legal.abuse_email') }}" class="transition hover:text-slate-300">{{ __('Abusi') }}: {{ config('filedrop.legal.abuse_email') }}</a>
                    @if (config('filedrop.telegram_url'))
                        <a href="{{ config('filedrop.telegram_url') }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 transition hover:text-slate-300"><x-telegram-icon class="h-3.5 w-3.5" />Telegram</a>
                    @endif
                    @if (config('filedrop.source_url'))
                        <a href="{{ config('filedrop.source_url') }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 transition hover:text-slate-300"><x-github-icon class="h-3.5 w-3.5" />{{ __('Codice su GitHub') }}</a>
                    @endif
                    <span class="text-slate-600">© {{ now()->year }} {{ config('filedrop.legal.operator_name') ?: config('filedrop.brand') }}</span>
                </nav>
            </div>
        </footer>
    </div>

    <!--/email_off-->

    @stack('scripts')
</body>
</html>

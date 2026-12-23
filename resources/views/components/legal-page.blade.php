@props(['title'])
{{-- Impaginazione comune delle pagine legali (Termini, Privacy, Cookie, Segnalazioni). --}}
<x-layout :title="$title">
    <x-slot:nav>
        <a href="{{ route('home') }}" class="rounded-xl border border-white/10 px-3 py-1.5 text-xs font-medium text-slate-300 transition hover:bg-white/5 hover:text-white">
            {{ __('Invia un file') }}
        </a>
    </x-slot:nav>

    <style>
        .legal h2 { margin-top: 2.25rem; font-size: 1.125rem; font-weight: 700; color: #fff; }
        .legal h3 { margin-top: 1.25rem; font-weight: 600; color: #e2e8f0; }
        .legal p, .legal ul, .legal ol { margin-top: .75rem; line-height: 1.7; }
        .legal ul { list-style: disc; padding-left: 1.25rem; }
        .legal ol { list-style: decimal; padding-left: 1.25rem; }
        .legal li { margin-top: .35rem; }
        .legal a { color: #a5b4fc; text-decoration: underline; text-underline-offset: 2px; }
        .legal strong { color: #e2e8f0; }
        .legal table { margin-top: .75rem; width: 100%; border-collapse: collapse; font-size: .875rem; }
        .legal th, .legal td { border: 1px solid rgba(255,255,255,.1); padding: .5rem .75rem; text-align: left; vertical-align: top; }
        .legal th { color: #e2e8f0; background: rgba(255,255,255,.03); }
        /* Telefono: le tabelle larghe scorrono nel loro riquadro, la pagina resta ferma */
        @media (max-width: 639px) {
            .legal table { display: block; overflow-x: auto; }
        }
    </style>

    <article class="legal mx-auto w-full max-w-3xl px-4 py-12 text-sm text-slate-300 sm:px-6 sm:py-16">
        <h1 class="text-3xl font-extrabold tracking-tight text-white">{{ $title }}</h1>
        <p class="text-xs text-slate-500">{{ __('Ultimo aggiornamento') }}: {{ \Illuminate\Support\Carbon::parse($legal['updated_on'])->locale(app()->getLocale())->isoFormat('LL') }}</p>
        @if (app()->getLocale() !== 'it')
            <p class="mt-2 text-xs text-slate-500">{{ __('Traduzione di cortesia: in caso di differenze prevale la versione italiana.') }}
                <a href="{{ request()->url() }}?lang=it" hreflang="it" class="underline">{{ __('Versione italiana') }}</a></p>
        @endif

        {{ $slot }}
    </article>
</x-layout>

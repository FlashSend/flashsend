@props(['page', 'slug', 'related' => [], 'faqs' => [], 'request' => false])
{{--
    Landing SEO: usa il layout condiviso con title/description/canonical propri e indicizzabili.
    Slot: $lead (sottotitolo sotto l'H1), $slot (corpo dell'articolo).
    $request: true aggiunge sotto il pulsante il link per ricevere file (/richiedi).
    $faqs: lista di [domanda, risposta in testo semplice], mostrata e pubblicata come FAQPage.
--}}
@php
    $brand = config('filedrop.brand');
    $locale = app()->getLocale();
    $canonical = \App\Support\SeoGuides::url($slug, $locale);
    $alternates = \App\Support\SeoGuides::alternates($slug, $locale);
    $jsonLd = [
        '@context' => 'https://schema.org',
        '@graph' => array_values(array_filter([
            [
                '@type' => 'WebPage',
                'name' => $page['title'],
                'description' => $page['description'],
                'url' => $canonical,
                'inLanguage' => $locale === 'it' ? 'it-IT' : $locale,
            ],
            $faqs ? [
                '@type' => 'FAQPage',
                'mainEntity' => collect($faqs)->map(fn ($f) => [
                    '@type' => 'Question',
                    'name' => $f[0],
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]],
                ])->all(),
            ] : null,
        ])),
    ];
@endphp

<x-layout :meta-title="$page['title']" :description="$page['description']" :canonical="$canonical" :alternates="$alternates" robots="index, follow">
    @push('head')
        <script type="application/ld+json">{!! json_encode($jsonLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
    @endpush

    <x-slot:nav>
        <a href="{{ route('home') }}" class="rounded-xl bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow shadow-indigo-600/40 transition hover:bg-indigo-500">{{ __('Invia un file') }}</a>
    </x-slot:nav>

    <article class="mx-auto w-full max-w-3xl flex-1 px-4 py-12 sm:py-16">
        <header class="text-center">
            <span class="inline-flex items-center gap-2 rounded-full border border-indigo-400/20 bg-indigo-500/10 px-3 py-1 text-xs font-medium text-indigo-300">
                <span class="h-1.5 w-1.5 rounded-full bg-indigo-400"></span>
                {{ __('Gratis · Senza account · Cifrato nel browser') }}
            </span>
            <h1 class="mt-5 text-3xl font-extrabold tracking-tight text-white sm:text-4xl">{{ $page['h1'] }}</h1>
            @isset($lead)
                <p class="mx-auto mt-4 max-w-2xl text-lg text-slate-400">{{ $lead }}</p>
            @endisset
            <div class="mt-8 flex flex-col items-center gap-3 sm:flex-row sm:justify-center">
                <a href="{{ route('home') }}" class="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-indigo-600 to-violet-600 px-6 py-3 font-semibold text-white shadow-lg shadow-violet-600/30 transition hover:from-indigo-500 hover:to-violet-500">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 16V8m0 0-3 3m3-3 3 3M6.5 19a4.5 4.5 0 0 1-.42-8.98 6 6 0 0 1 11.84 0A4.5 4.5 0 0 1 17.5 19h-11Z"/></svg>
                    {{ __('Invia un file ora') }}
                </a>
                <span class="text-sm text-slate-500">{{ __('Fino a 30 GB · scade dopo 1-30 giorni') }}</span>
            </div>
            @if ($request)
                <p class="mt-4 text-sm text-slate-400">
                    {{ __('Sei tu a dover ricevere i documenti?') }}
                    <a href="{{ route($locale === 'it' ? 'requests.create' : 'requests.create.en') }}" class="font-medium text-indigo-300 underline underline-offset-4 hover:text-white">{{ __('Crea un link e fatteli caricare') }}</a>
                </p>
            @endif
        </header>

        <div class="mt-14 rounded-2xl border border-white/10 bg-ink-900/60 p-6 leading-relaxed text-slate-300 sm:p-10
                    [&_h2]:mt-10 [&_h2]:mb-3 [&_h2]:text-2xl [&_h2]:font-bold [&_h2]:tracking-tight [&_h2]:text-white [&_h2:first-child]:mt-0
                    [&_h3]:mt-6 [&_h3]:mb-2 [&_h3]:text-lg [&_h3]:font-semibold [&_h3]:text-white
                    [&_p]:my-4 [&_strong]:text-white
                    [&_ul]:my-4 [&_ul]:list-disc [&_ul]:space-y-2 [&_ul]:pl-6 [&_ol]:my-4 [&_ol]:list-decimal [&_ol]:space-y-2 [&_ol]:pl-6
                    [&_a]:text-indigo-300 [&_a]:underline [&_a]:decoration-indigo-400/40 [&_a]:underline-offset-4 hover:[&_a]:text-indigo-200
                    [&_code]:rounded [&_code]:bg-white/5 [&_code]:px-1.5 [&_code]:py-0.5 [&_code]:text-sm [&_code]:text-cyan-300
                    [&_table]:my-6 [&_table]:w-full [&_table]:text-left [&_table]:text-sm [&_th]:border-b [&_th]:border-white/10 [&_th]:py-2 [&_th]:pr-4 [&_th]:font-semibold [&_th]:text-white
                    [&_td]:border-b [&_td]:border-white/5 [&_td]:py-2 [&_td]:pr-4 [&_td]:align-top">
            {{ $slot }}
        </div>

        @if ($faqs)
            <section class="mt-14">
                <h2 class="text-2xl font-bold tracking-tight text-white">{{ __('Domande frequenti') }}</h2>
                <div class="mt-6 space-y-3">
                    @foreach ($faqs as [$question, $answer])
                        <details class="group rounded-xl border border-white/10 bg-white/[0.02] px-5 py-4 open:bg-white/[0.04]">
                            <summary class="flex cursor-pointer list-none items-center justify-between gap-4 font-semibold text-white">
                                {{ $question }}
                                <span class="text-indigo-300 transition group-open:rotate-45">+</span>
                            </summary>
                            <p class="mt-3 text-slate-400">{{ $answer }}</p>
                        </details>
                    @endforeach
                </div>
            </section>
        @endif

        <section class="mt-14 rounded-2xl border border-indigo-400/20 bg-gradient-to-br from-indigo-600/15 to-violet-600/10 p-8 text-center">
            <h2 class="text-2xl font-bold text-white">{{ __('Prova subito, è gratis') }}</h2>
            <p class="mt-2 text-slate-400">{{ __('Nessuna registrazione: scegli il file, copia il link, mandalo a chi vuoi.') }}</p>
            <a href="{{ route('home') }}" class="mt-6 inline-flex rounded-xl bg-white px-6 py-3 font-semibold text-ink-950 transition hover:bg-indigo-100">{{ __('Invia un file con :brand', ['brand' => $brand]) }}</a>
        </section>

        @if (count($related))
            <nav class="mt-14" aria-label="{{ __('Altre guide') }}">
                <h2 class="text-sm font-semibold uppercase tracking-wider text-slate-500">{{ __('Altre guide') }}</h2>
                <ul class="mt-4 grid gap-3 sm:grid-cols-2">
                    @foreach ($related as $relSlug => $rel)
                        <li>
                            <a href="{{ \App\Support\SeoGuides::url($relSlug, $locale) }}" class="block rounded-xl border border-white/10 px-4 py-3 text-slate-300 transition hover:border-indigo-400/40 hover:text-white">{{ $rel['nav'] }} →</a>
                        </li>
                    @endforeach
                </ul>
            </nav>
        @endif
    </article>
</x-layout>

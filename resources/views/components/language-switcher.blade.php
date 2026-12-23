{{--
    Selettore lingua "EN | IT": link alla pagina corrente con ?lang=xx (funziona senza JS).
    SetLocale salva la scelta nel cookie "locale". Le lingue sono in config('filedrop.locales').
    $urls: lingua => indirizzo, per le pagine con un URL diverso per ogni lingua (guide SEO).
--}}
@props(['urls' => []])
@php
    $current = app()->getLocale();
    $locales = config('filedrop.locales', []);
    $names = ['en' => 'English', 'it' => 'Italiano', 'es' => 'Español', 'fr' => 'Français', 'de' => 'Deutsch'];
@endphp
@if (count($locales) > 1)
    <nav data-lang-switch {{ $attributes->merge(['class' => 'flex items-center gap-1 text-xs font-medium']) }} aria-label="{{ __('Lingua') }}">
        @foreach ($locales as $code => $label)
            @if (! $loop->first)<span class="text-slate-600" aria-hidden="true">|</span>@endif
            @if ($code === $current)
                <span class="rounded px-1.5 py-1 text-white" aria-current="true" title="{{ $names[$code] ?? $label }}">{{ $label }}</span>
            @else
                <a href="{{ isset($urls[$code]) ? $urls[$code].'?lang='.$code : request()->fullUrlWithQuery(['lang' => $code]) }}" hreflang="{{ $code }}" lang="{{ $code }}" rel="nofollow"
                   class="rounded px-1.5 py-1 text-slate-400 transition hover:text-white" title="{{ $names[$code] ?? $label }}">{{ $label }}</a>
            @endif
        @endforeach
    </nav>
@endif

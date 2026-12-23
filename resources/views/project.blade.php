{{--
    Chi c'è dietro il sito e perché ci sono dei limiti. Solo fatti veri oggi: niente promesse su durata o funzioni future.
    Versione inglese: en/project.blade.php.
--}}
@php
    $brand = config('filedrop.brand');
    $gb = fn (string $key) => (int) round(config("filedrop.{$key}") / 1073741824);
    $email = config('filedrop.legal.contact_email') ?: config('filedrop.legal.abuse_email');
@endphp

<x-layout title="Il progetto"
          metaTitle="Chi c'è dietro {{ $brand }}"
          description="{{ $brand }} è un progetto indipendente, gratuito e senza pubblicità. Chi c'è dietro e perché ci sono dei limiti."
          :canonical="route('project')"
          robots="index, follow">
    <x-slot:nav>
        <a href="{{ route('home') }}" class="rounded-xl border border-white/10 px-3 py-1.5 text-xs font-medium text-slate-300 transition hover:bg-white/5 hover:text-white">Invia un file</a>
    </x-slot:nav>

    <article class="mx-auto w-full max-w-3xl flex-1 px-4 py-12 leading-relaxed text-slate-300 sm:py-16">
        <p class="text-xs font-medium uppercase tracking-wider text-cyan-300">Il progetto</p>
        <h1 class="mt-2 text-3xl font-extrabold tracking-tight text-white sm:text-4xl">Chi c'è dietro {{ $brand }}</h1>
        <p class="mt-4 text-slate-400">{{ $brand }} è un progetto indipendente, nato come progetto universitario. Non c'è un'azienda dietro. È gratuito: non ci sono pubblicità, account o piani a pagamento.</p>

        <h2 class="mt-10 text-xl font-bold text-white">Perché ci sono dei limiti</h2>
        <p class="mt-3">Servono a contenere le spese e gli abusi: {{ $gb('max_size_bytes') }} GB per invio, {{ $gb('daily_upload_limit_per_ip_bytes') }} GB al giorno per connessione e {{ \App\Services\TrafficCap::label() }} in tutto il sito. Se il tetto del sito sta per essere raggiunto, la pagina di invio lo dice prima di iniziare.</p>

        @if (config('filedrop.source_url'))
            <h2 class="mt-10 text-xl font-bold text-white">Il codice è pubblico</h2>
            <p class="mt-3">{{ $brand }} è open source, con licenza AGPL-3.0: chiunque può leggere il codice <a href="{{ config('filedrop.source_url') }}" class="underline underline-offset-2 hover:text-white" target="_blank" rel="noopener noreferrer">su GitHub</a>, controllare come vengono cifrati i file e riusarlo rispettando la licenza.</p>
        @endif

        <p class="mt-10">Le condizioni d'uso sono nei <a href="{{ route('legal.terms') }}" class="underline underline-offset-2 hover:text-white">Termini di servizio</a>, mentre in <a href="{{ route('security') }}" class="underline underline-offset-2 hover:text-white">Sicurezza</a> trovi come verificare la cifratura.</p>

        <p class="mt-10 text-sm text-slate-500">Domande sul progetto? Scrivici a
            <a href="mailto:{{ $email }}" class="underline">{{ $email }}</a>.</p>
    </article>
</x-layout>

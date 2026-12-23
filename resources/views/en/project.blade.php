{{--
    Who is behind the site and why there are limits. Only facts that are true today: no promises about lifespan or future features.
    Italian version: project.blade.php.
--}}
@php
    $brand = config('filedrop.brand');
    $gb = fn (string $key) => (int) round(config("filedrop.{$key}") / 1073741824);
    $email = config('filedrop.legal.contact_email') ?: config('filedrop.legal.abuse_email');
@endphp

<x-layout title="The project"
          metaTitle="Who is behind {{ $brand }}"
          description="{{ $brand }} is an independent project, free and without ads. Who is behind it and why there are limits."
          :canonical="route('project')"
          robots="index, follow">
    <x-slot:nav>
        <a href="{{ route('home') }}" class="rounded-xl border border-white/10 px-3 py-1.5 text-xs font-medium text-slate-300 transition hover:bg-white/5 hover:text-white">Send a file</a>
    </x-slot:nav>

    <article class="mx-auto w-full max-w-3xl flex-1 px-4 py-12 leading-relaxed text-slate-300 sm:py-16">
        <p class="text-xs font-medium uppercase tracking-wider text-cyan-300">The project</p>
        <h1 class="mt-2 text-3xl font-extrabold tracking-tight text-white sm:text-4xl">Who is behind {{ $brand }}</h1>
        <p class="mt-4 text-slate-400">{{ $brand }} is an independent project that started as a university project. There is no company behind it. It is free: there are no ads, accounts or paid plans.</p>

        <h2 class="mt-10 text-xl font-bold text-white">Why there are limits</h2>
        <p class="mt-3">They keep costs and abuse under control: {{ $gb('max_size_bytes') }} GB per transfer, {{ $gb('daily_upload_limit_per_ip_bytes') }} GB per day per connection and {{ \App\Services\TrafficCap::label() }} across the whole site. If the site-wide cap is close, the upload page tells you before you start.</p>

        @if (config('filedrop.source_url'))
            <h2 class="mt-10 text-xl font-bold text-white">The code is public</h2>
            <p class="mt-3">{{ $brand }} is open source, under the AGPL-3.0 licence: anyone can read the code <a href="{{ config('filedrop.source_url') }}" class="underline underline-offset-2 hover:text-white" target="_blank" rel="noopener noreferrer">on GitHub</a>, check how files are encrypted and reuse it under the terms of the licence.</p>
        @endif

        <p class="mt-10">The conditions of use are in the <a href="{{ route('legal.terms') }}" class="underline underline-offset-2 hover:text-white">Terms of Service</a>, and <a href="{{ route('security') }}" class="underline underline-offset-2 hover:text-white">Security</a> explains how to verify the encryption.</p>

        <p class="mt-10 text-sm text-slate-500">Questions about the project? Write to
            <a href="mailto:{{ $email }}" class="underline">{{ $email }}</a>.</p>
    </article>
</x-layout>

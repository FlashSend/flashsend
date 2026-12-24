{{--
    FlashSend — pagina pubblica del destinatario (Screen 4 + stato "protetto").

    Transfer cifrati (logica in public/js/downloader.js):
      - la chiave si legge da window.location.hash (#key=…) e non viene mai inviata;
      - nome e tipo del file si decifrano nel browser da encrypted_meta;
      - "Scarica" → POST /t/{uuid}/download (password, scadenza, limite) → URL firmato R2
        → download in streaming e decifratura chunk per chunk → disco;
      - Pausa/Riprendi: si continua da dove si era arrivati finché la pagina resta aperta.

    Transfer legacy non cifrati: form POST classico con redirect diretto al file.
--}}
@php
    /** @var \App\Models\Transfer $transfer */
    $available = $transfer->isAvailable();
    $expiresIn = $transfer->expires_at->locale(app()->getLocale())->diffForHumans(['parts' => 1]);
    $downloadCfg = [
        'encryptedMeta' => $transfer->encrypted_meta,
        'size' => $transfer->size_bytes,
        'chunkSize' => $transfer->chunk_size_bytes,
        'endpoint' => route('transfers.download', $transfer),
        'resumeEndpoint' => route('api.transfers.download-resume', $transfer),
        'csrf' => csrf_token(),
        'protected' => $transfer->isProtected(),
        'previewMax' => (int) config('filedrop.preview_max_bytes'),
        'zipMemoryMax' => (int) config('filedrop.zip_memory_max_bytes'),
        'brand' => config('filedrop.brand'),
        'humanSize' => $transfer->humanSize(),
        'limited' => $transfer->max_downloads !== null,
        'resumeHours' => \App\Services\DownloadTicket::hours($transfer),
    ];
    $canReport = ! $transfer->isDisabled();
    $reportCfg = [
        'endpoint' => route('transfers.report', $transfer),
        'csrf' => csrf_token(),
        'reasons' => \App\Models\AbuseReport::localizedReasons(),
        'captchaUrl' => \App\Services\Turnstile::frameUrl(),
        'locale' => app()->getLocale(),
    ];
    $previewMaxMb = (int) round(config('filedrop.preview_max_bytes') / 1048576);
@endphp

<x-layout :title="__('Download')">
    <x-slot:nav>
        <a href="{{ route('home') }}" class="rounded-xl border border-white/10 px-3 py-1.5 text-xs font-medium text-slate-300 transition hover:bg-white/5 hover:text-white">
            {{ __('Invia un file') }}
        </a>
    </x-slot:nav>

    <section class="mx-auto flex w-full max-w-md flex-1 flex-col justify-center px-4 py-12 sm:py-16">
        <div class="rounded-2xl border border-white/10 bg-ink-900/80 p-8 shadow-2xl shadow-black/40 backdrop-blur">

            @if ($transfer->isDisabled())
                {{-- ===================== Rimosso per abuso ===================== --}}
                <div class="text-center">
                    <span class="mx-auto grid h-14 w-14 place-items-center rounded-full bg-rose-500/10 text-rose-400">
                        <svg class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="m5.7 5.7 12.6 12.6"/></svg>
                    </span>
                    <h1 class="mt-5 text-xl font-bold text-white">{{ __('Questo file è stato rimosso') }}</h1>
                    <p class="mt-2 text-sm text-slate-400">
                        {{ __('Il link è stato disattivato in seguito a una segnalazione o perché viola i') }}
                        <a href="{{ route('legal.terms') }}" class="text-indigo-300 underline underline-offset-2">{{ __('Termini di servizio') }}</a>.
                    </p>
                </div>

            @elseif (! $available)
                {{-- ===================== Non disponibile ===================== --}}
                <div class="text-center">
                    <span class="mx-auto grid h-14 w-14 place-items-center rounded-full bg-amber-500/10 text-amber-400">
                        <svg class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M12 7v5l3 2"/></svg>
                    </span>
                    <h1 class="mt-5 text-xl font-bold text-white">{{ __('Questo transfer non è più disponibile') }}</h1>
                    <p class="mt-2 text-sm text-slate-400">
                        @if ($transfer->hasReachedDownloadLimit())
                            {{ __('Il file ha raggiunto il numero massimo di download.') }}
                        @else
                            {{ __('Il file è scaduto ed è stato eliminato automaticamente.') }}
                        @endif
                        {{ __('Chiedi al mittente di inviartelo di nuovo.') }}
                    </p>
                    <a href="{{ route('home') }}" class="mt-6 inline-flex rounded-xl bg-gradient-to-r from-indigo-600 to-violet-600 px-5 py-3 text-sm font-semibold text-white">{{ __('Invia un file anche tu') }}</a>
                </div>

            @elseif ($transfer->is_encrypted)
                {{-- ===================== Transfer cifrato ===================== --}}
                <div x-data="encryptedDownload">
                    <div class="mb-6">@include('partials.unknown-sender-warning')</div>

                    <div class="text-center">
                        <span class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-medium"
                              :class="cfg.protected ? 'border-violet-400/20 bg-violet-500/10 text-violet-300' : 'border-cyan-400/20 bg-cyan-500/10 text-cyan-300'">
                            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2.2" stroke="currentColor"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 1 1 8 0v4"/></svg>
                            <span x-text="cfg.protected ? $t('Cifrato · Protetto da password') : $t('Cifrato end-to-end')">{{ __('Cifrato end-to-end') }}</span>
                        </span>
                    </div>

                    {{-- Card file --}}
                    <div class="mt-6 flex items-center gap-4 rounded-xl border border-white/5 bg-white/[0.02] p-4">
                        <span class="grid h-14 w-14 shrink-0 place-items-center rounded-xl bg-gradient-to-br from-indigo-500/25 to-violet-500/25 text-xs font-bold uppercase text-indigo-200" x-text="files ? 'zip' : extension">···</span>
                        <div class="min-w-0">
                            <h1 class="truncate text-lg font-semibold text-white" :title="fileName()" x-text="fileName()">{{ __('File cifrato') }}</h1>
                            <p class="text-sm text-slate-400">{{ $transfer->humanSize() }}<span x-show="files" x-text="filesCount()"></span></p>
                        </div>
                    </div>

                    {{-- Contenuto del pacchetto (elenco decifrato nel browser) --}}
                    <ul x-show="files" x-cloak class="mt-3 max-h-64 space-y-1 overflow-y-auto rounded-xl border border-white/5 bg-white/[0.02] p-2 text-sm">
                        <template x-for="(f, i) in (files || [])" :key="f.path + i">
                            <li class="flex items-center gap-2 rounded-lg px-2 py-1.5 hover:bg-white/[0.03]">
                                <span class="min-w-0 flex-1 truncate text-slate-300" :title="f.path" x-text="f.path"></span>
                                <span class="shrink-0 tabular-nums text-xs text-slate-500" x-text="formatBytes(f.size)"></span>
                                <template x-if="parts">
                                    <span class="flex shrink-0 gap-1">
                                        <button type="button" x-show="canPreviewFile(f)" @click="showPart(i)" class="rounded-md border border-white/10 px-2 py-0.5 text-xs text-cyan-300 hover:bg-white/5">{{ __('Vedi') }}</button>
                                        <button type="button" @click="savePart(i)" class="rounded-md border border-white/10 px-2 py-0.5 text-xs text-slate-300 hover:bg-white/5">{{ __('Salva') }}</button>
                                    </span>
                                </template>
                            </li>
                        </template>
                    </ul>

                    <dl class="mt-4 grid grid-cols-2 gap-3">
                        <div class="rounded-xl border border-white/5 bg-white/[0.02] p-4">
                            <dt class="text-xs uppercase tracking-wider text-slate-500">{{ __('Scade') }}</dt>
                            <dd class="mt-1 font-semibold text-white" title="{{ $transfer->expires_at->locale(app()->getLocale())->isoFormat('LLL') }}">{{ $expiresIn }}</dd>
                        </div>
                        <div class="rounded-xl border border-white/5 bg-white/[0.02] p-4">
                            <dt class="text-xs uppercase tracking-wider text-slate-500">Download</dt>
                            <dd class="mt-1 font-semibold tabular-nums text-white">
                                <span x-text="downloads">{{ $transfer->download_count }}</span>@if ($transfer->max_downloads) <span class="text-slate-500">/ {{ $transfer->max_downloads }}</span>@endif
                            </dd>
                        </div>
                    </dl>

                    @if ($transfer->max_downloads)
                        <p class="mt-3 flex items-start gap-2 rounded-xl border border-amber-500/20 bg-amber-500/5 px-3 py-2 text-xs text-amber-200/90">
                            <svg class="mt-0.5 h-3.5 w-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/></svg>
                            <span>
                                @if ($transfer->max_downloads === 1)
                                    {{ __('Link a uso singolo: dopo il primo download si autodistrugge. Anteprima e salvataggio contano insieme come un solo download.') }}
                                @else
                                    {{ __('Si autodistrugge dopo :max download (ne restano :left). Anteprima e salvataggio contano insieme come uno.', ['max' => $transfer->max_downloads, 'left' => $transfer->downloadsLeft()]) }}
                                @endif
                            </span>
                        </p>
                    @endif

                    {{-- Chiave mancante o errata --}}
                    <template x-if="state === 'nokey' || state === 'badkey'">
                        <p role="alert" class="mt-6 rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-200"
                           x-text="state === 'nokey' ? $t('Link incompleto: manca la parte dopo #, che contiene la chiave per aprire il file. Chiedi al mittente di rimandarti il link completo.') : $t('La chiave nel link è incompleta o sbagliata, quindi il file non si può aprire. Chiedi al mittente di rimandarti il link completo, compresa la parte dopo #.')"></p>
                    </template>

                    {{-- Download --}}
                    <form class="mt-6" x-show="state === 'ready' || state === 'error' || state === 'done'" x-cloak @submit.prevent="download()">
                        <template x-if="cfg.protected && !loaded">
                            <div>
                                <label for="password" class="mb-1.5 block text-sm font-medium text-slate-300">{{ __('Inserisci la password per scaricare') }}</label>
                                <div class="relative">
                                    <svg class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-500" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 1 1 8 0v4"/></svg>
                                    <input id="password" x-model="password" :type="show ? 'text' : 'password'" required autocomplete="off" placeholder="{{ __('Password') }}"
                                           class="w-full rounded-xl border bg-ink-800 py-3 pl-10 pr-20 text-sm text-white outline-none transition focus:ring-2"
                                           :class="errorField === 'password' ? 'border-rose-500/60 focus:ring-rose-500/30' : 'border-white/10 focus:border-indigo-500 focus:ring-indigo-500/30'">
                                    <button type="button" class="absolute right-2 top-1/2 -translate-y-1/2 rounded-lg px-2 py-1 text-xs text-slate-400 hover:text-white" @click="show = !show" x-text="show ? $t('Nascondi') : $t('Mostra')"></button>
                                </div>
                            </div>
                        </template>

                        <p x-show="error" x-text="error" role="alert" class="mt-3 rounded-xl border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300"></p>
                        <p x-show="state === 'done'" role="status" class="mt-3 rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300"
                           x-text="doneMessage()"></p>
                        <p x-show="bigWithoutDisk" class="mt-3 text-xs text-amber-300/80">
                            {{ __('Il file è molto grande e questo browser non può salvarlo direttamente su disco: per un download affidabile usa Chrome o Edge su computer.') }}
                        </p>

                        {{-- Pacchetto grande senza scrittura su disco: lo ZIP finirebbe tutto in RAM --}}
                        <p x-show="zipTooBigForMemory" x-cloak role="alert" class="mt-3 rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-xs text-amber-200" x-text="zipWarning()"></p>

                        {{-- File eseguibili: avviso ben visibile, il download resta possibile --}}
                        <div x-show="dangerous().length" x-cloak role="alert" class="mt-4 flex gap-3 rounded-xl border-2 border-rose-500/60 bg-rose-500/15 px-4 py-3 text-left text-sm text-rose-100">
                            <svg class="mt-0.5 h-5 w-5 shrink-0 text-rose-400" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/></svg>
                            <div class="min-w-0">
                                <p class="font-semibold text-rose-200">{{ __('Attenzione: file eseguibile') }}</p>
                                <p class="mt-1">{{ __('Questo trasferimento contiene programmi o script che possono modificare il tuo dispositivo. Aprili solo se conosci e ti fidi del mittente.') }}</p>
                                <p class="mt-1 break-all font-mono text-xs text-rose-200/80" x-text="dangerousList()"></p>
                            </div>
                        </div>

                        <button type="submit" :disabled="saving"
                                class="mt-5 flex w-full items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-indigo-600 to-violet-600 px-6 py-3.5 font-semibold text-white shadow-lg shadow-violet-600/25 transition hover:from-indigo-500 hover:to-violet-500 disabled:opacity-60">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="2.2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v11m0 0-4.5-4.5M12 15l4.5-4.5M4 17v1a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-1"/></svg>
                            <span x-text="downloadLabel()">{{ __('Scarica file (:size)', ['size' => $transfer->humanSize()]) }}</span>
                        </button>

                        <button type="button" x-show="canPreview && !loaded" @click="preview()"
                                class="mt-3 flex w-full items-center justify-center gap-2 rounded-xl border border-white/10 px-6 py-3 text-sm font-semibold text-slate-200 transition hover:border-cyan-400/40 hover:bg-cyan-400/5 hover:text-cyan-300">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
                            <span x-text="files ? $t('Apri qui e guarda i file') : $t('Anteprima nel browser')"></span>
                        </button>

                        {{-- Anteprima disattivata sopra la soglia: decifrare tutto in RAM farebbe crashare il dispositivo --}}
                        <p x-show="previewTooBig" x-cloak class="mt-3 flex items-start gap-2 rounded-xl border border-white/10 bg-white/[0.03] px-3 py-2 text-xs text-slate-400">
                            <svg class="mt-0.5 h-3.5 w-3.5 shrink-0 text-slate-500" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M12 8v4m0 4h.01"/></svg>
                            <span>{{ __('Anteprima non disponibile per file superiori a :size MB: usa il download diretto.', ['size' => $previewMaxMb]) }}</span>
                        </p>
                    </form>

                    {{-- Anteprima (decifrata solo in memoria, mai inviata a nessuno) --}}
                    <div x-show="view" x-cloak class="mt-6">
                        <div class="mb-2 flex items-center justify-between gap-3">
                            <p class="min-w-0 truncate text-sm font-medium text-white" x-text="view && view.name"></p>
                            <button type="button" @click="closeView()" class="shrink-0 text-xs text-slate-400 hover:text-white">{{ __('Chiudi anteprima') }}</button>
                        </div>
                        <div class="overflow-hidden rounded-xl border border-white/10 bg-black/40">
                            <template x-if="viewKind() === 'image'"><img :src="view.url" :alt="view.name" class="mx-auto max-h-[70vh] w-auto"></template>
                            <template x-if="viewKind() === 'video'"><video :src="view.url" controls playsinline class="max-h-[70vh] w-full"></video></template>
                            <template x-if="viewKind() === 'audio'"><audio :src="view.url" controls class="w-full p-3"></audio></template>
                            <template x-if="viewKind() === 'pdf'"><iframe :src="view.url" title="{{ __('Anteprima PDF') }}" class="h-[70vh] w-full bg-white"></iframe></template>
                            <template x-if="viewKind() === 'text'"><pre class="max-h-[70vh] overflow-auto whitespace-pre-wrap p-4 text-xs text-slate-200" x-text="view.text"></pre></template>
                        </div>
                    </div>

                    {{-- Progresso --}}
                    <div class="mt-6" x-show="state === 'downloading'" x-cloak>
                        <div class="flex items-baseline justify-between text-sm">
                            <span class="font-medium text-white" role="status" x-text="progressTitle()">{{ __('Download e decifratura…') }}</span>
                            <span class="tabular-nums text-slate-400" x-text="percent() + '%'"></span>
                        </div>
                        <div class="mt-2 h-2 overflow-hidden rounded-full bg-white/5">
                            <div class="h-full rounded-full bg-gradient-to-r from-cyan-500 to-violet-500 transition-[width] duration-300" :style="{ width: progress + '%' }"></div>
                        </div>
                        <div class="mt-2 flex justify-between text-xs tabular-nums text-slate-500">
                            <span x-text="speedLabel()"></span>
                            <span x-text="formatEta(eta)"></span>
                        </div>
                        <p x-show="stopped" x-cloak class="mt-3 rounded-xl border border-amber-500/20 bg-amber-500/5 px-3 py-2 text-xs text-amber-200/90" x-text="stoppedNote()"></p>
                        <div class="mt-4 grid grid-cols-2 gap-3">
                            <button type="button" x-show="!stopped" @click="pause()" class="flex items-center justify-center gap-2 rounded-xl border border-white/10 px-4 py-3 text-sm font-semibold text-slate-200 transition hover:border-cyan-400/40 hover:bg-cyan-400/5 hover:text-cyan-300 disabled:opacity-40">
                                <svg class="h-4 w-4" fill="currentColor" viewBox="0 0 24 24"><path d="M7 5h3.5v14H7zM13.5 5H17v14h-3.5z"/></svg>
                                {{ __('Pausa') }}
                            </button>
                            <button type="button" x-show="stopped" x-cloak @click="resume()" class="flex items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-indigo-600 to-violet-600 px-4 py-3 text-sm font-semibold text-white transition hover:from-indigo-500 hover:to-violet-500">
                                <svg class="h-4 w-4" fill="currentColor" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg>
                                {{ __('Riprendi') }}
                            </button>
                            <button type="button" @click="cancel()" class="rounded-xl border border-white/10 px-4 py-3 text-sm font-semibold text-slate-300 transition hover:border-rose-500/40 hover:bg-rose-500/10 hover:text-rose-300 disabled:opacity-40">{{ __('Annulla') }}</button>
                        </div>
                    </div>

                    <p class="mt-4 text-center text-xs text-slate-500">
                        {{ __('Il file viene decifrato nel tuo browser: né FlashSend né Cloudflare possono leggerlo.') }}
                        <a href="{{ route('security') }}" class="underline underline-offset-2 hover:text-slate-300">{{ __('Come verificarlo') }}</a>
                    </p>
                </div>

            @else
                {{-- ===================== Transfer legacy (non cifrato) ===================== --}}
                <div x-data="legacyDownload">
                    @include('partials.unknown-sender-warning')
                    <div class="mt-6 flex items-center gap-4 rounded-xl border border-white/5 bg-white/[0.02] p-4">
                        <span class="grid h-14 w-14 shrink-0 place-items-center rounded-xl bg-gradient-to-br from-indigo-500/25 to-violet-500/25 text-xs font-bold uppercase text-indigo-200">{{ \Illuminate\Support\Str::limit(pathinfo((string) $transfer->original_name, PATHINFO_EXTENSION) ?: 'file', 4, '') }}</span>
                        <div class="min-w-0">
                            <h1 class="truncate text-lg font-semibold text-white">{{ $transfer->original_name }}</h1>
                            <p class="text-sm text-slate-400">{{ $transfer->humanSize() }} · {{ __('scade :when', ['when' => $expiresIn]) }}</p>
                        </div>
                    </div>
                    <form method="POST" action="{{ route('transfers.download', $transfer) }}" class="mt-6" @submit="submitted()">
                        @csrf
                        @if ($transfer->isProtected())
                            <input name="password" type="password" required placeholder="{{ __('Password') }}" class="w-full rounded-xl border border-white/10 bg-ink-800 px-4 py-3 text-sm text-white outline-none focus:border-indigo-500">
                        @endif
                        @if ($errors->any())
                            <p role="alert" class="mt-3 rounded-xl border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300">{{ $errors->first() }}</p>
                        @endif
                        <button type="submit" :disabled="loading" class="mt-5 w-full rounded-xl bg-gradient-to-r from-indigo-600 to-violet-600 px-6 py-3.5 font-semibold text-white disabled:opacity-60">
                            {{ __('Scarica file (:size)', ['size' => $transfer->humanSize()]) }}
                        </button>
                    </form>
                </div>
            @endif
        </div>

        @if ($canReport)
            {{-- ===================== Segnala (DSA notice and action) ===================== --}}
            <div x-data="abuseReport" class="mt-4 text-center">
                <button type="button" @click="openModal()" class="inline-flex items-center gap-1.5 text-xs text-slate-500 transition hover:text-rose-300">
                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M4 21V4m0 0h11l-1.5 4L15 12H4"/></svg>
                    {{ __('Segnala questo file') }}
                </button>

                <div x-show="open" x-cloak x-transition.opacity class="fixed inset-0 z-50 grid place-items-center overflow-y-auto bg-black/70 p-4 backdrop-blur-sm"
                     @keydown.escape.window="close()" @click.self="close()" role="dialog" aria-modal="true" aria-labelledby="report-title">
                    <div class="w-full max-w-md max-h-[calc(100dvh-2rem)] overflow-y-auto rounded-2xl border border-white/10 bg-ink-900 p-6 text-left shadow-2xl">
                        <template x-if="!sent">
                            <form @submit.prevent="submit()">
                                <h2 id="report-title" class="text-lg font-bold text-white">{{ __('Segnala questo file') }}</h2>
                                <p class="mt-1 text-sm text-slate-400">
                                    {{ __('Il file è cifrato e non possiamo vederlo: la tua segnalazione ci aiuta a rimuovere i contenuti illegali.') }}
                                </p>

                                <fieldset class="mt-4">
                                    <legend class="mb-2 text-sm font-medium text-slate-300">{{ __('Motivo') }}</legend>
                                    <div class="space-y-1.5">
                                        <template x-for="(label, key) in cfg.reasons" :key="key">
                                            <label class="flex cursor-pointer items-center gap-3 rounded-lg border px-3 py-2 text-sm transition"
                                                   :class="reason === key ? 'border-rose-400/50 bg-rose-500/10 text-white' : 'border-white/10 text-slate-300 hover:bg-white/[0.03]'">
                                                <input type="radio" name="reason" :value="key" x-model="reason" class="accent-rose-500">
                                                <span x-text="label"></span>
                                            </label>
                                        </template>
                                    </div>
                                </fieldset>

                                <label for="report-details" class="mt-4 block text-sm font-medium text-slate-300">{{ __('Dettagli') }} <span class="text-slate-500">{{ __('(facoltativo)') }}</span></label>
                                <textarea id="report-details" x-model="details" rows="3" maxlength="2000"
                                          class="mt-1.5 w-full rounded-xl border border-white/10 bg-ink-800 px-3 py-2 text-sm text-white outline-none focus:border-indigo-500"
                                          placeholder="{{ __('Cosa contiene il file, da dove arriva il link…') }}"></textarea>

                                <label for="report-email" class="mt-3 block text-sm font-medium text-slate-300">{{ __('La tua email') }} <span class="text-slate-500">{{ __('(facoltativa, per sapere com\'è finita)') }}</span></label>
                                <input id="report-email" type="email" x-model="email" maxlength="255" autocomplete="email"
                                       class="mt-1.5 w-full rounded-xl border border-white/10 bg-ink-800 px-3 py-2 text-sm text-white outline-none focus:border-indigo-500">

                                <div x-ref="captcha" class="mt-4" x-show="cfg.captchaUrl"></div>

                                <p x-show="error" x-text="error" role="alert" class="mt-3 rounded-xl border border-rose-500/30 bg-rose-500/10 px-3 py-2 text-sm text-rose-300"></p>

                                <p class="mt-3 text-xs text-slate-500">
                                    {{ __('Inviando dichiari in buona fede che le informazioni sono corrette. Trattiamo i dati come descritto nella') }} <a href="{{ route('legal.privacy') }}" class="underline" target="_blank">{{ __('informativa privacy') }}</a>.
                                </p>

                                <div class="mt-5 flex gap-3">
                                    <button type="button" @click="close()" class="flex-1 rounded-xl border border-white/10 px-4 py-2.5 text-sm font-semibold text-slate-300 hover:bg-white/5">{{ __('Annulla') }}</button>
                                    <button type="submit" :disabled="busy || !reason" class="flex-1 rounded-xl bg-rose-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-rose-500 disabled:opacity-40"
                                            x-text="busy ? $t('Invio…') : $t('Invia segnalazione')"></button>
                                </div>
                            </form>
                        </template>

                        <template x-if="sent">
                            <div class="text-center">
                                <span class="mx-auto grid h-12 w-12 place-items-center rounded-full bg-emerald-500/10 text-emerald-400">
                                    <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/></svg>
                                </span>
                                <p class="mt-4 text-sm text-slate-300" x-text="sent"></p>
                                <button type="button" @click="close()" class="mt-5 rounded-xl border border-white/10 px-5 py-2.5 text-sm font-semibold text-slate-300 hover:bg-white/5">{{ __('Chiudi') }}</button>
                            </div>
                        </template>
                    </div>
                </div>
            </div>
        @endif
    </section>

    @if ($canReport)
        @if ($reportCfg['captchaUrl'])
            @push('head-scripts')
                <script defer src="{{ asset('js/captcha.js') }}?v={{ filemtime(public_path('js/captcha.js')) }}"></script>
            @endpush
        @endif

        @push('scripts')
        <script>
            window.FILEDROP_REPORT = @js($reportCfg);

            document.addEventListener('alpine:init', () => {
                const t = window.FlashSendI18n.t;

                Alpine.data('abuseReport', (cfg = window.FILEDROP_REPORT) => ({
                    cfg,
                    open: false,
                    busy: false,
                    sent: null,
                    error: null,
                    reason: '',
                    details: '',
                    email: '',
                    captcha: null,

                    openModal() {
                        this.open = true;
                        // La verifica si carica solo ora, alla prima apertura (dopo che il form è nel DOM), nel riquadro isolato.
                        this.$nextTick(() => {
                            if (!this.captcha && this.$refs.captcha) {
                                this.captcha = window.FlashSendCaptcha?.(this.$refs.captcha, this.cfg.captchaUrl, 'report');
                            }
                        });
                    },

                    close() {
                        this.open = false;
                    },

                    async submit() {
                        if (this.busy || !this.reason) return;
                        if (this.captcha?.enabled && !this.captcha.token()) {
                            this.error = t('Completa la verifica anti-bot qui sopra.');
                            return;
                        }
                        this.busy = true;
                        this.error = null;
                        try {
                            const res = await fetch(this.cfg.endpoint, {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': this.cfg.csrf },
                                body: JSON.stringify({
                                    reason: this.reason,
                                    details: window.FlashSendLinkKey.strip(this.details) || null,
                                    email: this.email || null,
                                    cf_turnstile_response: this.captcha?.token(),
                                }),
                            });
                            const data = await res.json().catch(() => ({}));
                            if (!res.ok) {
                                // 409 = questa connessione ha già segnalato il file: messaggio dal server.
                                if (res.status === 409) { this.sent = data.message || t('Hai già segnalato questo file.'); return; }
                                if (res.status === 429) throw new Error(t('Troppe segnalazioni da questa connessione, riprova più tardi.'));
                                if (res.status === 419) throw new Error(t('Pagina scaduta: ricaricala e riprova.'));
                                const first = data.errors ? Object.values(data.errors)[0]?.[0] : null;
                                throw new Error(first || data.message || t('Errore del server (HTTP :status).', { status: res.status }));
                            }
                            this.sent = data.message || t('Grazie, segnalazione inviata.');
                        } catch (e) {
                            this.error = e.message;
                            this.captcha?.reset();
                        } finally {
                            this.busy = false;
                        }
                    },
                }));
            });
        </script>
        @endpush
    @endif

    @if ($available && ! $transfer->is_encrypted && ! $transfer->isDisabled())
        @push('scripts')
        <script>
            document.addEventListener('alpine:init', () => {
                // Transfer legacy non cifrati: disabilita il pulsante per qualche secondo dopo l'invio.
                Alpine.data('legacyDownload', () => ({
                    loading: false,
                    submitted() {
                        this.loading = true;
                        setTimeout(() => { this.loading = false; }, 4000);
                    },
                }));
            });
        </script>
        @endpush
    @endif

    @if ($available && $transfer->is_encrypted)
        @push('head-scripts')
            <script defer src="{{ asset('js/filedrop-crypto.js') }}?v={{ filemtime(public_path('js/filedrop-crypto.js')) }}"></script>
            <script defer src="{{ asset('js/bundle.js') }}?v={{ filemtime(public_path('js/bundle.js')) }}"></script>
            <script defer src="{{ asset('js/downloader.js') }}?v={{ filemtime(public_path('js/downloader.js')) }}"></script>
        @endpush

        @push('scripts')
        <script>
            window.FILEDROP_DOWNLOAD = @js($downloadCfg);

            document.addEventListener('alpine:init', () => {
                const t = window.FlashSendI18n.t;
                const I = window.FlashSendI18n;

                // Estensioni che possono eseguire codice sul dispositivo o nel browser: avviso, non blocco.
                const DANGEROUS = ['exe', 'msi', 'bat', 'cmd', 'com', 'scr', 'vbs', 'vbe', 'js', 'jse', 'ps1', 'sh', 'apk', 'dmg', 'pkg', 'app', 'jar', 'hta', 'iso', 'lnk',
                    'reg', 'pif', 'cpl', 'wsf', 'wsh', 'command', 'docm', 'xlsm', 'pptm', 'vhd', 'vhdx', 'html', 'htm', 'svg'];
                const isDangerous = (name) => {
                    // Anche "foto.jpg.exe" e i file dentro una cartella "Programma.app/…".
                    const parts = String(name || '').toLowerCase().split('/');
                    return parts.some((segment, i) => {
                        const part = segment.replace(/[. ]+$/, ''); // Windows ignora punti e spazi finali: "fattura.exe."
                        const ext = part.includes('.') ? part.split('.').pop().trim() : '';
                        return DANGEROUS.includes(ext) && (i === parts.length - 1 || ext === 'app');
                    });
                };

                Alpine.data('encryptedDownload', (cfg = window.FILEDROP_DOWNLOAD) => ({
                    cfg,
                    state: 'loading',      // loading | nokey | badkey | ready | downloading | done | error
                    meta: null,
                    files: null,           // pacchetto: [{path, size, type, lastModified}]
                    key: null,
                    downloadToken: null,
                    password: '',
                    show: false,
                    error: null,
                    errorField: null,
                    progress: 0,
                    speed: 0,
                    eta: null,
                    downloads: {{ (int) $transfer->download_count }},
                    downloader: null,
                    link: 'running',       // running | paused | waiting (manca la rete, riprova da solo)
                    stopReason: null,      // perché il download si è fermato da solo (limite del sito)
                    loaded: null,          // Blob decifrato in memoria (anteprima / file piccoli)
                    parts: null,           // pacchetto in memoria: un Blob per file
                    view: null,            // { kind, url, name, text }
                    saving: false,         // salvataggio in corso (lo ZIP può richiedere tempo)
                    saved: false,          // già salvato almeno una volta dalla memoria

                    get extension() {
                        const n = this.meta?.name ?? '';
                        return n.includes('.') ? n.split('.').pop().slice(0, 4) : '···';
                    },

                    get bigWithoutDisk() {
                        return !this.files && this.cfg.size > 2 * 1024 ** 3 && typeof window.showSaveFilePicker !== 'function';
                    },

                    /** Sotto la soglia il file passa dalla memoria: anteprima e salvataggio con un solo download. */
                    get small() {
                        return this.cfg.size <= this.cfg.previewMax;
                    },

                    /** Ci sarebbe qualcosa da vedere (ignorando la soglia di dimensione). */
                    get hasPreviewable() {
                        if (!this.meta) return false;
                        return this.files ? this.files.some((f) => this.canPreviewFile(f)) : !!window.FileDropBundle.previewType(this.meta.name, this.meta.type);
                    },

                    get canPreview() {
                        return this.small && this.hasPreviewable;
                    },

                    /** Anteprima possibile per tipo, ma il file supera la soglia: si mostra l'avviso. */
                    get previewTooBig() {
                        return this.state === 'ready' && !this.small && this.hasPreviewable;
                    },

                    /** Pacchetto da salvare come ZIP senza poter scrivere su disco: finirebbe tutto in RAM. */
                    get zipTooBigForMemory() {
                        return !!this.files && !this.loaded && this.cfg.size > this.cfg.zipMemoryMax
                            && typeof window.showSaveFilePicker !== 'function' && this.state === 'ready';
                    },

                    /* ---------------- Testi per la vista (build CSP di Alpine) ---------------- */

                    fileName() {
                        return (this.meta && this.meta.name) || t('File cifrato');
                    },
                    filesCount() {
                        return this.files ? ' · ' + t(':n file', { n: this.files.length }) : '';
                    },
                    percent() {
                        return Math.floor(this.progress);
                    },
                    get stopped() {
                        return this.link !== 'running';
                    },
                    progressTitle() {
                        if (this.link === 'paused') return t('In pausa');
                        return this.link === 'waiting' ? t('Connessione interrotta: riprovo da solo…') : t('Download e decifratura…');
                    },
                    stoppedNote() {
                        const note = (this.stopReason ? this.stopReason + ' ' : '') + t('Quando riprendi si continua da qui. Lascia aperta questa pagina: se la chiudi il download riparte da capo.');
                        return this.cfg.limited ? note + ' ' + t('Questo link ha un limite di download: ricominciare ne consuma un altro. Hai :n ore per riprendere.', { n: this.cfg.resumeHours }) : note + ' ' + t('Puoi riprendere entro :n ore dall\'inizio.', { n: this.cfg.resumeHours });
                    },
                    speedLabel() {
                        return this.speed ? I.number(this.speed / 1048576, 1) + ' MB/s' : '—';
                    },
                    viewKind() {
                        return this.view ? this.view.kind : null;
                    },
                    doneMessage() {
                        if (this.saved) return t('File salvato. È già decifrato in questa pagina: salvarlo di nuovo non conta un altro download e non lo riscarica.');
                        return this.loaded ? t('File decifrato correttamente nel tuo browser.') : t('File scaricato e decifrato correttamente.');
                    },
                    downloadLabel() {
                        const size = this.cfg.humanSize;
                        if (this.loaded) {
                            if (this.saved) return t('Salva di nuovo') + (this.files ? ' (.zip)' : '');
                            return this.files ? t('Salva tutto (.zip)') : t('Salva sul dispositivo');
                        }
                        if (this.files) {
                            return this.zipTooBigForMemory ? t('Scarica comunque (.zip, :size)', { size }) : t('Scarica tutto (.zip, :size)', { size });
                        }
                        return t('Scarica file (:size)', { size });
                    },
                    zipWarning() {
                        return t('Il pacchetto supera :size e questo browser non può scrivere direttamente su disco: lo ZIP verrebbe creato in memoria e potrebbe bloccare il dispositivo. Per un download affidabile usa Chrome o Edge su computer.', { size: I.bytes(this.cfg.zipMemoryMax) });
                    },

                    /** Nomi (decifrati nel browser) con estensioni eseguibili. */
                    dangerous() {
                        if (!this.meta) return [];
                        const names = this.files ? this.files.map((f) => f.path) : [this.meta.name];
                        return names.filter(isDangerous);
                    },
                    dangerousList() {
                        const list = this.dangerous();
                        const shown = list.slice(0, 5).join(', ');
                        return list.length > 5 ? shown + ' ' + t('e altri :n', { n: list.length - 5 }) : shown;
                    },

                    canPreviewFile(f) {
                        return !!window.FileDropBundle.previewType(f.path, f.type);
                    },

                    async init() {
                        // Libera la RAM delle anteprime quando si lascia la pagina.
                        window.addEventListener('pagehide', () => this.closeView());
                        // Chiudere la pagina a metà farebbe perdere quanto già scaricato.
                        window.addEventListener('beforeunload', (e) => {
                            if (this.state !== 'downloading') return;
                            e.preventDefault();
                            e.returnValue = '';
                        });
                        // Link completo incollato nella stessa scheda: cambia solo il #, il browser non ricarica da solo.
                        window.addEventListener('hashchange', () => {
                            if (this.state === 'nokey' || this.state === 'badkey') window.location.reload();
                        });
                        const b64 = window.FileDropCrypto.keyFromHash(window.location.hash);
                        if (!b64) { this.state = 'nokey'; return; }
                        try {
                            this.key = await window.FileDropCrypto.importKey(b64);
                            this.downloadToken = await window.FileDropCrypto.downloadToken(b64);
                            this.meta = await window.FileDropCrypto.decryptMeta(this.key, this.cfg.encryptedMeta);
                            // Il nome lo decide chi invia: via percorsi e caratteri invisibili che nascondono l'estensione vera.
                            this.meta.name = window.FileDropBundle.cleanPath(this.meta.name).split('/').pop();
                            this.files = window.FileDropBundle.filesOf(this.meta);
                            // Le dimensioni dell'elenco devono dare esattamente il file intero: altrimenti lo ZIP si
                            // chiuderebbe prima di aver controllato l'autenticità degli ultimi blocchi.
                            if (this.files && (this.files.some((f) => !Number.isSafeInteger(f.size) || f.size < 0) || this.files.reduce((s, f) => s + f.size, 0) !== this.cfg.size)) {
                                this.state = 'badkey';
                                return;
                            }
                            document.title = `${this.meta.name} · ${this.cfg.brand}`;
                            this.state = 'ready';
                        } catch (_) {
                            this.state = 'badkey';
                        }
                    },

                    newDownloader() {
                        return new window.FileDropDownloader({
                            key: this.key,
                            meta: this.meta,
                            files: this.files,
                            size: this.cfg.size,
                            chunkSize: this.cfg.chunkSize,
                            endpoint: this.cfg.endpoint,
                            resumeEndpoint: this.cfg.resumeEndpoint,
                            csrf: this.cfg.csrf,
                            downloadToken: this.downloadToken,
                            onProgress: (p) => { this.progress = p.percent; this.speed = p.speed; this.eta = p.eta; },
                            onState: (s, message) => {
                                this.link = s;
                                this.stopReason = message || null;
                                if (s !== 'running') { this.speed = 0; this.eta = null; }
                            },
                        });
                    },

                    /** Scarica e decifra. mode: save (salva subito) | memory (tiene in memoria). */
                    async run(mode) {
                        this.error = null;
                        this.errorField = null;
                        this.downloader = this.newDownloader();
                        // start() apre subito il "Salva con nome" (se serve), ancora dentro al click.
                        const job = this.downloader.start(this.password, { mode });
                        this.state = 'downloading';
                        this.link = 'running';
                        this.progress = 0;
                        try {
                            const out = await job;
                            this.downloads++;
                            if (mode === 'memory') {
                                this.loaded = out.blob;
                                if (this.files) this.parts = window.FileDropBundle.splitBlob(out.blob, this.files);
                            }
                            this.state = 'done';
                            return true;
                        } catch (e) {
                            if (e?.pickerCancelled) { this.state = 'ready'; return false; }
                            this.state = 'error';
                            if (e?.name === 'AbortError') { this.error = t('Download annullato.'); return false; }
                            this.error = e?.message || t('Download non riuscito.');
                            this.errorField = e?.field ?? null;
                            return false;
                        } finally {
                            this.downloader = null;
                        }
                    },

                    async download() {
                        if (this.loaded) { this.saveLoaded(); return; }
                        if (!this.small) { await this.run('save'); return; }
                        if (await this.run('memory')) this.saveLoaded();
                    },

                    async preview() {
                        if (!this.loaded && !(await this.run('memory'))) return;
                        if (this.files) {
                            const first = this.files.findIndex((f) => this.canPreviewFile(f));
                            if (first >= 0) this.showPart(first);
                        } else {
                            this.showBlob(this.loaded, this.meta.name, this.meta.type);
                        }
                    },

                    async saveLoaded() {
                        // Salva la copia già decifrata in memoria: nessuna nuova richiesta al server né a R2.
                        if (this.saving) return;
                        this.saving = true;
                        this.error = null;
                        const B = window.FileDropBundle;
                        try {
                            const content = this.files ? await new Response(B.zipFromBlob(this.loaded, this.files)).blob() : this.loaded;
                            B.save(new Blob([content], { type: this.files ? 'application/zip' : B.safeType(this.meta.type) }), this.meta.name);
                            this.saved = true;
                        } catch (e) {
                            this.error = e.message;
                        } finally {
                            this.saving = false;
                        }
                    },

                    savePart(i) {
                        const p = this.parts[i];
                        window.FileDropBundle.save(p.blob, p.path);
                    },

                    showPart(i) {
                        const p = this.parts[i];
                        this.showBlob(p.blob, p.path, p.type);
                    },

                    async showBlob(blob, name, type) {
                        const B = window.FileDropBundle;
                        const mime = B.previewType(name, type);
                        if (!mime) return;
                        this.closeView();
                        const kind = B.previewKind(mime);
                        if (kind === 'text') {
                            const text = await blob.slice(0, 1024 * 1024).text();
                            this.view = { kind, name, text: blob.size > 1024 * 1024 ? text + '\n…' : text };
                        } else {
                            // Tipo forzato dalla lista sicura: mai HTML/SVG eseguibili.
                            this.view = { kind, name, url: URL.createObjectURL(new Blob([blob], { type: mime })) };
                        }
                        this.$nextTick(() => this.$root.querySelector('[x-show="view"]')?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
                    },

                    closeView() {
                        if (this.view?.url) URL.revokeObjectURL(this.view.url);
                        this.view = null;
                    },

                    pause() {
                        this.downloader?.pause();
                    },

                    resume() {
                        this.downloader?.resume();
                    },

                    cancel() {
                        this.downloader?.cancel();
                    },

                    formatBytes(bytes) {
                        return I.bytes(bytes);
                    },

                    formatEta(s) {
                        if (s === null || !isFinite(s)) return '';
                        let time;
                        if (s < 60) time = `${Math.ceil(s)} s`;
                        else if (s < 3600) time = `${Math.floor(s / 60)} min ${Math.ceil(s % 60)} s`;
                        else time = `${Math.floor(s / 3600)} h ${Math.floor((s % 3600) / 60)} min`;
                        return t(':time rimanenti', { time });
                    },
                }));
            });
        </script>
        @endpush
    @endif
</x-layout>

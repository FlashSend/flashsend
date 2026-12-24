{{--
    FlashSend — SPA di upload (Screen 1 → 2 → 3) con Alpine.js.

    Flusso (logica in public/js/uploader.js e public/js/filedrop-crypto.js):
      1. chiave AES-256-GCM generata nel browser, nome/tipo cifrati
      2. POST /api/transfers/multipart/init
      3. chunk da 50 MB: cifra → URL firmato → PUT diretto su R2 (3 in parallelo, retry)
      4. POST /api/transfers/{uuid}/multipart/complete → link /t/{uuid}#key=…
         (la chiave sta solo dopo il #, il server non la riceve mai)

    Pausa e ripresa: finché l'invio non è finito, chiave e token restano in localStorage
    (public/js/history.js). Chiusa la pagina, si riprende scegliendo di nuovo lo stesso file.
--}}
@php
    // Se il conteggio fallisce la home resta su: decide comunque il server all'avvio dell'invio.
    $brake = rescue(fn () => app(\App\Services\StorageBrake::class)->active(), false);
    $config = [
        'maxSize' => config('filedrop.max_size_bytes'),
        'maxSizeLabel' => \App\Support\Size::label((int) config('filedrop.max_size_bytes')),
        // Quanto resta del limite di caricamenti, solo quando è poco (altrimenti null).
        'space' => app(\App\Services\TrafficCap::class)->lowSpace(),
        'brand' => config('filedrop.brand'),
        'locale' => app()->getLocale(),
        'donateUrl' => config('filedrop.donate_url') ?: null,
        'feedbackEndpoint' => route('api.feedback'),
        'receiptBase' => url('/ricevuta'),
        'chunkSize' => config('filedrop.chunk_size_bytes'),
        'expiryOptions' => $brake ? \App\Services\StorageBrake::shortDays() : config('filedrop.expiry_days'),
        'defaultExpiry' => config('filedrop.default_expiry_days'),
        'downloadLimits' => config('filedrop.download_limits'),
        'endpoints' => [
            'init' => route('api.multipart.init'),
            'transfer' => url('/api/transfers'),
        ],
        // Verifica anti-bot nel riquadro isolato: null se non configurata.
        'captchaUrl' => \App\Services\Turnstile::frameUrl(),
        // Contatori anonimi dei passaggi (solo admin, vedi public/js/steps.js): null se spenti o per gli amministratori.
        'stepsUrl' => \App\Services\Funnel::endpointFor(request()),
    ];
@endphp

<x-layout x-data="fileDrop" x-on:beforeunload.window="onBeforeUnload($event)">
    <x-slot:nav>
        {{-- Indicatore di step, come nel prototipo: da 1024px in su, sotto non ci sta su una riga --}}
        <nav class="hidden items-center gap-1 rounded-xl border border-white/10 bg-white/[0.03] p-1 text-xs font-medium lg:flex" aria-label="{{ __('Avanzamento') }}">
            <template x-for="(label, key) in steps" :key="key">
                <span class="whitespace-nowrap rounded-lg px-3 py-1.5 transition"
                      :class="screen === key ? 'bg-indigo-600 text-white shadow shadow-indigo-600/40' : 'text-slate-400'"
                      x-text="label"></span>
            </template>
        </nav>
    </x-slot:nav>

    <section class="mx-auto w-full max-w-xl flex-1 px-4 py-12 sm:py-16">

        {{-- ============================================================ --}}
        {{-- SCREEN 1 — Landing & Upload                                  --}}
        {{-- ============================================================ --}}
        <div x-show="screen === 'select'" x-transition.opacity.duration.200ms>
            <div class="text-center">
                <h1 class="text-balance text-3xl font-extrabold tracking-tight text-white sm:text-4xl">{{ __('Per i file che nessun altro deve leggere.') }}</h1>
                <p class="mt-3 text-slate-400">{{ __('Vengono cifrati nel tuo browser prima di partire: nemmeno noi possiamo aprirli.') }} {{ __('Fino a') }} {{ $config['maxSizeLabel'] }}, {{ __('anche più file e cartelle insieme.') }}</p>
                {{-- I tre motivi per scegliere FlashSend: righe su telefono, colonne da sm in su --}}
                <ul data-reasons class="mx-auto mt-6 grid max-w-xs gap-2 text-left text-sm sm:max-w-none sm:grid-cols-3 sm:gap-3 sm:text-center">
                    @foreach ([
                        ['M3 7.5 12 13l9-5.5M5 5h14a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2Z', __('Niente email'), __('E nessun account')],
                        ['M7 11h10a2 2 0 0 1 2 2v6a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-6a2 2 0 0 1 2-2Zm1 0V7a4 4 0 1 1 8 0v4', __('Cifratura end-to-end'), __('La chiave è solo nel link')],
                        ['M12 7v5l3 2m6-2a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z', __('Spariscono da soli'), __('Dopo 1-30 giorni, scegli tu')],
                    ] as [$icon, $reason, $detail])
                        <li class="flex items-center gap-3 sm:flex-col sm:gap-1 sm:rounded-xl sm:border sm:border-white/10 sm:bg-white/[0.02] sm:px-2 sm:py-3">
                            <svg class="h-5 w-5 shrink-0 text-cyan-400" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon }}"/></svg>
                            <span><strong class="font-semibold text-white sm:block">{{ $reason }}</strong><span class="text-slate-600 sm:hidden"> · </span><span class="text-xs text-slate-400">{{ $detail }}</span></span>
                        </li>
                    @endforeach
                </ul>
            </div>

            {{-- Invii interrotti in questo browser: si riprendono scegliendo di nuovo lo stesso file --}}
            <div x-show="pending.length" x-cloak class="mt-8 rounded-2xl border border-cyan-400/30 bg-cyan-500/5 p-5">
                <h2 class="text-sm font-semibold text-white">{{ __('Invii da riprendere') }}</h2>
                <p class="mt-1 text-xs text-slate-400">{{ __('Per sicurezza il browser non può riaprire da solo i tuoi file: scegli di nuovo lo stesso e si continua da dove eri arrivato.') }}</p>
                <ul class="mt-4 space-y-2">
                    <template x-for="p in pending" :key="p.uuid">
                        <li class="rounded-xl border border-white/5 bg-white/[0.02] p-3">
                            <p class="truncate text-sm font-medium text-white" x-text="p.name"></p>
                            <p class="text-xs text-slate-400" x-text="pendingLabel(p)"></p>
                            <div class="mt-3 flex gap-2">
                                <button type="button" @click="resumePending(p)" :disabled="busy" class="rounded-xl bg-gradient-to-r from-indigo-600 to-violet-600 px-4 py-2 text-sm font-semibold text-white transition hover:from-indigo-500 hover:to-violet-500 disabled:opacity-40" x-text="pendingButton(p)"></button>
                                <button type="button" @click="discardPending(p)" :disabled="busy" class="rounded-xl border border-white/10 px-4 py-2 text-sm font-semibold text-slate-300 transition hover:border-rose-500/40 hover:bg-rose-500/10 hover:text-rose-300 disabled:opacity-40">{{ __('Elimina') }}</button>
                            </div>
                        </li>
                    </template>
                </ul>
                <p x-show="pendingError" x-text="pendingError" role="alert" class="mt-3 rounded-xl border border-amber-500/30 bg-amber-500/10 px-3 py-2 text-sm text-amber-200"></p>
            </div>

            <div class="mt-8">
                @include('partials.mode-switch', ['current' => 'send'])
            </div>

            <form class="mt-3 rounded-2xl border border-white/10 bg-ink-900/80 p-6 shadow-2xl shadow-black/40 backdrop-blur" @submit.prevent="start()">
                {{-- Drop zone: più file e cartelle --}}
                @include('partials.file-picker')
                @include('partials.upload-notices')

                {{-- Opzioni --}}
                <div class="mt-6 grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="expiry" class="mb-1.5 block text-sm font-medium text-slate-300">{{ __('Scadenza automatica') }}</label>
                        <div class="relative">
                            <select id="expiry" x-model.number="expiryDays" class="w-full appearance-none rounded-xl border border-white/10 bg-ink-800 px-4 py-3 pr-10 text-sm text-white outline-none transition focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/30">
                                <template x-for="d in cfg.expiryOptions" :key="d">
                                    <option :value="d" :selected="d === expiryDays" x-text="expiryLabel(d)"></option>
                                </template>
                            </select>
                            <svg class="pointer-events-none absolute right-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/></svg>
                        </div>
                        @if ($brake)
                            <p class="mt-2 text-xs text-slate-400">{{ \App\Services\StorageBrake::message() }}</p>
                        @endif
                    </div>
                    <div>
                        <label for="limit" class="mb-1.5 block text-sm font-medium text-slate-300">{{ __('Autodistruzione') }}</label>
                        <div class="relative">
                            <select id="limit" x-model="maxDownloads" class="w-full appearance-none rounded-xl border border-white/10 bg-ink-800 px-4 py-3 pr-10 text-sm text-white outline-none transition focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/30">
                                <option value="">{{ __('Solo alla scadenza') }}</option>
                                <template x-for="n in cfg.downloadLimits" :key="n">
                                    <option :value="n" x-text="limitLabel(n)"></option>
                                </template>
                            </select>
                            <svg class="pointer-events-none absolute right-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/></svg>
                        </div>
                    </div>
                </div>

                {{-- Password Protect --}}
                <div class="mt-5">
                    <div class="flex items-center justify-between">
                        <label for="protect" class="text-sm font-medium text-slate-300">{{ __('Proteggi con password') }}</label>
                        <button id="protect" type="button" role="switch" :aria-checked="protect.toString()"
                                @click="toggleProtect()"
                                class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition"
                                :class="protect ? 'bg-indigo-600' : 'bg-white/10'">
                            <span class="inline-block h-5 w-5 rounded-full bg-white shadow transition" :class="protect ? 'translate-x-5' : 'translate-x-0.5'"></span>
                        </button>
                    </div>
                    <div x-show="protect" x-transition.opacity x-cloak class="mt-3">
                        <div class="relative">
                            <svg class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-500" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 1 1 8 0v4"/></svg>
                            <input x-ref="password" :type="showPassword ? 'text' : 'password'" x-model="password" autocomplete="new-password" minlength="8" maxlength="128"
                                   placeholder="{{ __('Almeno 8 caratteri, con lettere e numeri') }}"
                                   class="w-full rounded-xl border border-white/10 bg-ink-800 py-3 pl-10 pr-20 text-sm text-white placeholder:text-slate-500 outline-none transition focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/30">
                            <button type="button" class="absolute right-2 top-1/2 -translate-y-1/2 rounded-lg px-2 py-1 text-xs text-slate-400 hover:text-white" @click="showPassword = !showPassword" x-text="showPassword ? $t('Nascondi') : $t('Mostra')"></button>
                        </div>
                        <p x-show="password && !passwordOk" x-cloak class="mt-1.5 text-xs text-amber-300">{{ __('Servono almeno 8 caratteri, con almeno una lettera e un numero.') }}</p>
                    </div>
                </div>

                {{-- Verifica anti-bot (Cloudflare Turnstile), solo se configurata --}}
                <div x-ref="captcha" x-show="cfg.captchaUrl" class="mt-5 flex justify-center"></div>

                {{-- Errori --}}
                <p x-show="error && !dailyLimit" x-cloak x-text="error" role="alert" class="mt-5 rounded-xl border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300"></p>

                {{-- Tetto del sito raggiunto: spiegazione trasparente invece di un errore generico --}}
                <div x-show="dailyLimit" x-cloak role="alert" class="mt-5 rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-100">
                    <p class="font-semibold text-amber-200">{{ __('Il servizio ha raggiunto il limite di caricamenti.') }}</p>
                    <p class="mt-1" x-text="error"></p>
                    <p class="mt-2 text-amber-100/80">{{ __('FlashSend è gratuito e senza pubblicità. Per contenere i costi il sito accetta al massimo :limit in totale, poi il conteggio riparte da zero.', ['limit' => \App\Services\TrafficCap::label()]) }}</p>
                    <a x-show="cfg.donateUrl" :href="cfg.donateUrl" target="_blank" rel="noopener noreferrer"
                       class="mt-3 inline-flex items-center gap-2 rounded-xl bg-amber-400 px-4 py-2 text-sm font-semibold text-ink-950 transition hover:bg-amber-300">
                        ☕ {{ __('Aiutaci ad alzare il limite: offrici un caffè') }}
                    </a>
                </div>

                <button type="submit" :disabled="!canSubmit"
                        class="mt-6 flex w-full items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-indigo-600 to-violet-600 px-6 py-3.5 font-semibold text-white shadow-lg shadow-violet-600/25 transition hover:from-indigo-500 hover:to-violet-500 disabled:cursor-not-allowed disabled:opacity-40">
                    <span x-text="busy ? $t('Preparazione…') : $t('Genera link di condivisione')"></span>
                    <svg x-show="!busy" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14m-6-6 6 6-6 6"/></svg>
                </button>

                <p class="mt-4 text-center text-xs leading-relaxed text-slate-500">
                    {{ __('Caricando un file accetti i') }} <a href="{{ route('legal.terms') }}" class="text-slate-400 underline underline-offset-2 hover:text-white">{{ __('Termini di servizio') }}</a>
                    {{ __('e confermi di avere il diritto di condividerlo. È vietato caricare contenuti illegali.') }}
                    <a href="{{ route('legal.privacy') }}" class="text-slate-400 underline underline-offset-2 hover:text-white">Privacy</a>
                </p>
            </form>

            {{-- Richiesta di file: chi deve ricevere documenti riservati --}}
            <a href="{{ route(app()->getLocale() === 'it' ? 'requests.create' : 'requests.create.en') }}" class="group mt-6 flex items-center gap-4 rounded-2xl border border-cyan-400/20 bg-cyan-500/5 p-5 transition hover:border-cyan-400/50">
                <span class="min-w-0 flex-1">
                    <span class="block font-semibold text-white">{{ __('Devi ricevere documenti da un cliente?') }}</span>
                    <span class="mt-1 block text-sm text-slate-400">{{ __('Mandagli un link: carica lui i file, cifrati, e li apri solo tu.') }}</span>
                </span>
                <span class="shrink-0 text-cyan-300 transition group-hover:translate-x-1" aria-hidden="true">→</span>
            </a>

            {{-- I tuoi invii recenti (solo in questo browser) con la ricevuta di download --}}
            <div x-show="history.length" x-cloak class="mt-8 rounded-2xl border border-white/10 bg-ink-900/60 p-5">
                <div class="flex items-center justify-between">
                    <h2 class="text-sm font-semibold text-white">{{ __('I tuoi invii recenti') }}</h2>
                    <div class="flex items-center gap-3">
                        <button type="button" @click="refreshHistory(true)" class="text-xs text-slate-400 hover:text-white">{{ __('Aggiorna') }}</button>
                        <button type="button" @click="clearHistory()" class="text-xs text-slate-400 hover:text-white">{{ __('Cancella storico') }}</button>
                    </div>
                </div>
                <p class="mt-1 text-xs text-slate-500">{{ __('Salvati solo in questo browser. Vedi se e quando sono stati scaricati.') }}</p>
                <p x-show="historyError" x-cloak role="alert" x-text="historyError" class="mt-3 rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-200"></p>
                <ul class="mt-4 space-y-2">
                    <template x-for="h in history" :key="h.uuid">
                        <li class="rounded-xl border border-white/5 bg-white/[0.02] p-3">
                            <div class="flex items-center gap-3">
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm font-medium text-white" x-text="h.name"></p>
                                    <p class="text-xs" :class="h.status && h.status.download_count ? 'text-emerald-300' : 'text-slate-400'" x-text="sentLabel(h)"></p>
                                </div>
                                <button type="button" x-show="linkWorks(h)" @click="copyText(h.url, h.uuid)" class="shrink-0 rounded-lg border border-white/10 px-2.5 py-1.5 text-xs text-slate-300 hover:bg-white/5" x-text="copiedId === h.uuid ? $t('Copiato!') : $t('Copia link')"></button>
                                <button type="button" @click="deleteSent(h)" class="shrink-0 rounded-lg px-2 py-1.5 text-xs text-slate-500 hover:text-rose-300" :title="onlyRemovable(h) ? $t('Togli dall\'elenco') : $t('Elimina subito il file')" x-text="onlyRemovable(h) ? $t('Togli') : $t('Elimina')"></button>
                            </div>
                        </li>
                    </template>
                </ul>
            </div>
        </div>

        {{-- ============================================================ --}}
        {{-- SCREEN 2 — Upload in corso                                   --}}
        {{-- ============================================================ --}}
        <div x-show="screen === 'uploading'" x-cloak x-transition.opacity.duration.200ms>
            <div class="rounded-2xl border border-white/10 bg-ink-900/80 p-8 text-center shadow-2xl shadow-black/40 backdrop-blur">
                <h2 class="text-xl font-bold text-white" role="status" x-text="progressTitle()"></h2>
                <p class="mt-1 text-sm text-slate-400">
                    {{ __('Cifrato con AES-256-GCM nel tuo browser, poi inviato a R2') }}<span x-show="partsTotal > 1" x-text="partsLabel()"></span>.
                </p>

                {{-- Indicatore circolare --}}
                <div class="relative mx-auto mt-8 h-44 w-44">
                    <svg class="h-full w-full -rotate-90" viewBox="0 0 120 120">
                        <defs>
                            <linearGradient id="ring" x1="0" y1="0" x2="1" y2="1">
                                <stop offset="0%" stop-color="#06B6D4"/>
                                <stop offset="100%" stop-color="#8B5CF6"/>
                            </linearGradient>
                        </defs>
                        <circle cx="60" cy="60" r="52" fill="none" stroke="rgba(255,255,255,.06)" stroke-width="8"/>
                        <circle cx="60" cy="60" r="52" fill="none" stroke="url(#ring)" stroke-width="8" stroke-linecap="round"
                                :stroke-dasharray="ringLength" :stroke-dashoffset="ringLength * (1 - progress / 100)"
                                class="transition-[stroke-dashoffset] duration-300 ease-out"/>
                    </svg>
                    <div class="absolute inset-0 flex flex-col items-center justify-center">
                        <span class="text-4xl font-extrabold tabular-nums text-white" x-text="percent() + '%'"></span>
                        <span class="mt-1 text-xs uppercase tracking-wider text-slate-500">{{ __('completato') }}</span>
                    </div>
                </div>

                {{-- File --}}
                <div class="mt-8 flex items-center gap-4 rounded-xl border border-white/5 bg-white/[0.02] p-4 text-left">
                    <span class="grid h-11 w-11 shrink-0 place-items-center rounded-lg bg-gradient-to-br from-indigo-500/20 to-violet-500/20 text-[10px] font-bold uppercase text-indigo-200" x-text="labelExt()"></span>
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-semibold text-white" x-text="label()"></p>
                        <p class="text-sm tabular-nums text-slate-400"><span x-text="formatBytes(totalSize() * progress / 100)"></span> {{ __('di') }} <span x-text="formatBytes(totalSize())"></span></p>
                    </div>
                </div>

                {{-- Barra lineare --}}
                <div class="mt-4 h-2 overflow-hidden rounded-full bg-white/5" role="progressbar" :aria-valuenow="percent()" aria-valuemin="0" aria-valuemax="100">
                    <div class="h-full rounded-full bg-gradient-to-r from-cyan-500 to-violet-500 transition-[width] duration-300 ease-out" :style="{ width: progress + '%' }"></div>
                </div>

                {{-- Statistiche --}}
                <dl class="mt-6 grid grid-cols-2 gap-3 text-left">
                    <div class="rounded-xl border border-white/5 bg-white/[0.02] p-4">
                        <dt class="text-xs uppercase tracking-wider text-slate-500">{{ __('Velocità') }}</dt>
                        <dd class="mt-1 text-lg font-bold tabular-nums text-cyan-300" x-text="speedLabel()"></dd>
                    </div>
                    <div class="rounded-xl border border-white/5 bg-white/[0.02] p-4">
                        <dt class="text-xs uppercase tracking-wider text-slate-500">{{ __('Tempo rimanente') }}</dt>
                        <dd class="mt-1 text-lg font-bold tabular-nums text-violet-300" x-text="formatEta(eta)"></dd>
                    </div>
                </dl>

                <p x-show="error" x-cloak x-text="error" role="alert" class="mt-5 rounded-xl border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300"></p>

                <p x-show="pauseReason === 'limit'" x-cloak x-text="pauseMessage" role="alert" class="mt-5 rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-200"></p>

                <div class="mt-6 grid grid-cols-2 gap-3">
                    <button type="button" x-show="!stopped" @click="pause()" :disabled="finalizing" class="flex items-center justify-center gap-2 rounded-xl border border-white/10 px-4 py-3 text-sm font-semibold text-slate-200 transition hover:border-cyan-400/40 hover:bg-cyan-400/5 hover:text-cyan-300 disabled:opacity-40">
                        <svg class="h-4 w-4" fill="currentColor" viewBox="0 0 24 24"><path d="M7 5h3.5v14H7zM13.5 5H17v14h-3.5z"/></svg>
                        {{ __('Pausa') }}
                    </button>
                    <button type="button" x-show="stopped" x-cloak @click="resume()" class="flex items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-indigo-600 to-violet-600 px-4 py-3 text-sm font-semibold text-white transition hover:from-indigo-500 hover:to-violet-500">
                        <svg class="h-4 w-4" fill="currentColor" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg>
                        {{ __('Riprendi') }}
                    </button>
                    <button type="button" @click="cancel()" :disabled="finalizing" class="rounded-xl border border-white/10 px-4 py-3 text-sm font-semibold text-slate-300 transition hover:border-rose-500/40 hover:bg-rose-500/10 hover:text-rose-300 disabled:opacity-40">{{ __('Annulla') }}</button>
                </div>
                <p class="mt-4 text-xs text-slate-500">{{ __('Puoi mettere in pausa quando vuoi. Se chiudi la pagina, entro :n ore dall\'inizio puoi riprendere da questo browser scegliendo di nuovo lo stesso file.', ['n' => config('filedrop.pending_ttl_hours')]) }}</p>
            </div>
        </div>

        {{-- ============================================================ --}}
        {{-- SCREEN 3 — Link pronto & condivisione                       --}}
        {{-- ============================================================ --}}
        <div x-show="screen === 'ready'" x-cloak x-transition.opacity.duration.200ms>
            <div class="rounded-2xl border border-white/10 bg-ink-900/80 p-8 shadow-2xl shadow-black/40 backdrop-blur">
                <div class="text-center">
                    <span class="mx-auto grid h-14 w-14 place-items-center rounded-full bg-emerald-500/15 text-emerald-400 ring-8 ring-emerald-500/5">
                        <svg class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/></svg>
                    </span>
                    <h2 class="mt-5 text-2xl font-bold text-white">{{ __('Il tuo link è pronto!') }}</h2>
                    <p class="mt-1 text-sm text-slate-400">
                        <span x-text="result && result.name"></span> · <span x-text="result && result.size_human"></span>
                    </p>
                </div>

                {{-- Link + Copia --}}
                <div class="mt-8">
                    <label for="share-url" class="mb-1.5 block text-sm font-medium text-slate-300">{{ __('Link di condivisione') }}</label>
                    <div class="flex gap-2">
                        <input id="share-url" x-ref="shareUrl" type="text" readonly :value="shareUrl" @focus="selectShareUrl()"
                               class="min-w-0 flex-1 rounded-xl border border-white/10 bg-ink-800 px-4 py-3 font-mono text-sm text-cyan-300 outline-none focus:border-indigo-500">
                        <button type="button" @click="copyLink()"
                                class="flex shrink-0 items-center gap-2 rounded-xl px-4 py-3 text-sm font-semibold text-white transition"
                                :class="copied ? 'bg-emerald-600' : 'bg-gradient-to-r from-indigo-600 to-violet-600 hover:from-indigo-500 hover:to-violet-500'">
                            <svg x-show="!copied" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h10"/></svg>
                            <svg x-show="copied" x-cloak class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/></svg>
                            <span x-text="copied ? $t('Copiato!') : $t('Copia link')"></span>
                        </button>
                    </div>
                </div>

                <p data-whole-link class="mt-3 text-sm text-slate-200">{!! __('Copia e manda il link intero, così com\'è. La parte dopo :hash è la chiave che apre il file: senza, non si apre.', ['hash' => '<code class="text-cyan-300">#</code>']) !!}</p>

                <p class="mt-3 flex items-start gap-2 text-xs text-slate-400">
                    <svg class="mt-0.5 h-3.5 w-3.5 shrink-0 text-cyan-400" fill="none" viewBox="0 0 24 24" stroke-width="2.2" stroke="currentColor"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 1 1 8 0v4"/></svg>
                    <span>{{ __('La chiave è nel link apposta: chi lo riceve apre il file senza account, e a noi la chiave non arriva mai, quindi il file non possiamo leggerlo. Chi ha il link intero può aprire il file: mandalo solo a chi deve riceverlo.') }}</span>
                </p>

                {{-- QR + dettagli --}}
                <div class="mt-6 flex flex-col gap-5 rounded-xl border border-white/5 bg-white/[0.02] p-5 sm:flex-row sm:items-center">
                    <img :src="qrDataUrl" alt="{{ __('QR code del link') }}" class="mx-auto h-28 w-28 rounded-lg bg-white p-1.5 sm:mx-0" x-show="qrDataUrl">
                    <dl class="grid flex-1 grid-cols-2 gap-x-4 gap-y-3 text-sm">
                        <div>
                            <dt class="text-xs uppercase tracking-wider text-slate-500">{{ __('Scade') }}</dt>
                            <dd class="mt-0.5 font-medium text-white" x-text="formatDate(result && result.expires_at)"></dd>
                        </div>
                        <div>
                            <dt class="text-xs uppercase tracking-wider text-slate-500">Download</dt>
                            <dd class="mt-0.5 font-medium text-white" x-text="downloadsLabel()"></dd>
                        </div>
                        <div class="col-span-2">
                            <dt class="text-xs uppercase tracking-wider text-slate-500">{{ __('Accesso') }}</dt>
                            <dd class="mt-0.5 font-medium" :class="result && result.is_protected ? 'text-violet-300' : 'text-white'" x-text="result && result.is_protected ? $t('Protetto da password') : $t('Pubblico con il link')"></dd>
                        </div>
                    </dl>
                </div>

                <div class="mt-6 grid gap-3 sm:grid-cols-2">
                    <button type="button" @click="share()"
                            class="flex items-center justify-center gap-2 rounded-xl border border-white/10 px-4 py-3 text-sm font-semibold text-slate-200 transition hover:border-cyan-400/40 hover:bg-cyan-400/5 hover:text-cyan-300">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="m8.6 13.5 6.8 4M15.4 6.5l-6.8 4"/></svg>
                        {{ __('Condividi') }}
                    </button>
                    <button type="button" @click="reset()"
                            class="flex items-center justify-center gap-2 rounded-xl border border-white/10 px-4 py-3 text-sm font-semibold text-slate-200 transition hover:bg-white/5">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m-7-7h14"/></svg>
                        {{ __('Invia altri file') }}
                    </button>
                </div>

                {{-- Dove si ritrova l'invio, senza account. Se il browser non salva (dati del sito bloccati o pieni) lo dice. --}}
                <div data-find-again class="mt-6 rounded-xl border border-white/5 bg-white/[0.02] p-4">
                    <p class="text-sm font-semibold text-white">{{ __('Come ritrovare o eliminare questo file') }}</p>
                    <p x-show="savedHere" class="mt-1 text-xs text-slate-400">{{ __('Lo trovi in “I tuoi invii recenti”, in fondo alla pagina iniziale: da lì copi di nuovo il link, vedi se è stato scaricato e puoi eliminarlo prima della scadenza. L\'elenco esiste solo in questo browser: se cancelli i dati del sito, o chiudi una finestra in incognito, si perde.') }}</p>
                    <p x-show="!savedHere" x-cloak class="mt-1 text-xs text-amber-200">{{ __('Questo browser non ha salvato l\'invio nell\'elenco. Prima di chiudere la pagina copia il link di condivisione e il link privato della ricevuta, qui sotto: con quello vedi se il file è stato scaricato e puoi eliminarlo.') }}</p>
                </div>

                {{-- Ricevuta di download --}}
                <div class="mt-6 rounded-xl border p-4" :class="downloaded() ? 'border-emerald-500/30 bg-emerald-500/10' : 'border-white/5 bg-white/[0.02]'">
                    <div class="flex items-center gap-3">
                        <span class="relative flex h-2.5 w-2.5 shrink-0">
                            <span x-show="!downloaded()" class="absolute inline-flex h-full w-full animate-ping rounded-full bg-cyan-400 opacity-60"></span>
                            <span class="relative inline-flex h-2.5 w-2.5 rounded-full" :class="downloaded() ? 'bg-emerald-400' : 'bg-cyan-400'"></span>
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-semibold" :class="downloaded() ? 'text-emerald-300' : 'text-white'" x-text="describe(receipt)"></p>
                            <p class="text-xs text-slate-400">{{ __('Ricevuta di download: questa pagina si aggiorna da sola. Non registriamo chi scarica, solo quando.') }}</p>
                        </div>
                    </div>
                    <p class="mt-3 text-xs text-slate-500">
                        {{ __('Per controllarla o eliminare il file da un altro dispositivo,') }}
                        <button type="button" @click="copyText(receiptUrl, 'receipt')" class="text-indigo-300 underline underline-offset-2 hover:text-white" x-text="copiedId === 'receipt' ? $t('link copiato!') : $t('copia il link privato della ricevuta')"></button>
                        {{ __('(non mandarlo al destinatario).') }}
                    </p>
                </div>

                {{-- Feedback anonimo --}}
                <div class="mt-6 border-t border-white/5 pt-6 text-center">
                    <template x-if="!feedback.sent">
                        <div>
                            <p class="text-sm font-medium text-slate-300">{{ __('Com\'è andata?') }}</p>
                            <div class="mt-3 flex justify-center gap-3">
                                <button type="button" @click="feedback.positive = true" class="rounded-xl border px-4 py-2 text-lg transition" :class="feedback.positive === true ? 'border-emerald-400/60 bg-emerald-500/15' : 'border-white/10 hover:bg-white/5'" aria-label="{{ __('Bene') }}">👍</button>
                                <button type="button" @click="feedback.positive = false" class="rounded-xl border px-4 py-2 text-lg transition" :class="feedback.positive === false ? 'border-rose-400/60 bg-rose-500/15' : 'border-white/10 hover:bg-white/5'" aria-label="{{ __('Male') }}">👎</button>
                            </div>
                            <div x-show="feedback.positive !== null" x-cloak class="mt-3 text-left">
                                <textarea x-model="feedback.comment" rows="2" maxlength="1000"
                                          :placeholder="feedback.positive ? $t('Cosa ti è piaciuto? (facoltativo)') : $t('Cosa non ha funzionato? (facoltativo)')"
                                          class="w-full rounded-xl border border-white/10 bg-ink-800 px-3 py-2 text-sm text-white outline-none placeholder:text-slate-500 focus:border-indigo-500"></textarea>
                                <p x-show="feedback.error" x-text="feedback.error" class="mt-2 text-xs text-rose-300"></p>
                                <button type="button" @click="sendFeedback()" :disabled="feedback.busy" class="mt-2 w-full rounded-xl border border-white/10 px-4 py-2 text-sm font-semibold text-slate-200 transition hover:bg-white/5 disabled:opacity-40">{{ __('Invia feedback') }}</button>
                                <p class="mt-2 text-center text-[11px] text-slate-500">{{ __('Anonimo: non salviamo il tuo IP né il file inviato.') }}</p>
                            </div>
                        </div>
                    </template>
                    <p x-show="feedback.sent" x-cloak class="text-sm text-emerald-300">{{ __('Grazie, ci aiuta a migliorare!') }}</p>

                    {{-- Ko-fi: invito completo dopo che il link è stato generato (il link piccolo è nella navbar, nel layout) --}}
                    @if (config('filedrop.donate_url'))
                        <div class="mt-5">
                            <p class="text-xs text-slate-400">{{ __('Questo trasferimento è gratis e senza pubblicità. Se vuoi aiutare a pagare lo storage R2, offri un caffè.') }}</p>
                            <a href="{{ config('filedrop.donate_url') }}" target="_blank" rel="noopener noreferrer"
                               class="mt-2 inline-flex items-center gap-2 rounded-xl bg-amber-400 px-4 py-2 text-sm font-semibold text-ink-950 shadow-lg shadow-amber-500/20 transition hover:bg-amber-300">
                                ☕ {{ __('Offrimi un caffè') }}
                            </a>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </section>

    @push('head-scripts')
        @if ($config['captchaUrl'])
            <script defer src="{{ asset('js/captcha.js') }}?v={{ filemtime(public_path('js/captcha.js')) }}"></script>
        @endif
        <script defer src="{{ asset('js/filedrop-crypto.js') }}?v={{ filemtime(public_path('js/filedrop-crypto.js')) }}"></script>
        <script defer src="{{ asset('js/bundle.js') }}?v={{ filemtime(public_path('js/bundle.js')) }}"></script>
        <script defer src="{{ asset('js/picker.js') }}?v={{ filemtime(public_path('js/picker.js')) }}"></script>
        <script defer src="{{ asset('js/history.js') }}?v={{ filemtime(public_path('js/history.js')) }}"></script>
        <script defer src="{{ asset('js/uploader.js') }}?v={{ filemtime(public_path('js/uploader.js')) }}"></script>
        @if ($config['stepsUrl'])
            <script defer src="{{ asset('js/steps.js') }}?v={{ filemtime(public_path('js/steps.js')) }}"></script>
        @endif
    @endpush

    @push('scripts')
    <script>
        window.FILEDROP_CONFIG = @js($config);

        document.addEventListener('alpine:init', () => {
            const t = window.FlashSendI18n.t;
            const I = window.FlashSendI18n;

            Alpine.data('fileDrop', (cfg = window.FILEDROP_CONFIG) => ({
                ...window.FlashSendPicker(),
                cfg,

                // UI
                screen: 'select',          // select | uploading | ready
                busy: false,
                finalizing: false,
                pauseReason: null,         // user | network | limit
                stalled: false,             // nessun byte da un po', riproverà da solo
                pauseMessage: null,
                error: null,
                dailyLimit: false,         // tetto giornaliero globale raggiunto (messaggio dedicato)
                copied: false,
                showPassword: false,
                steps: { select: '1. ' + t('Upload'), uploading: '2. ' + t('In corso'), ready: '3. ' + t('Link pronto') },

                // Form (i file scelti sono in items, vedi picker.js)
                expiryDays: cfg.defaultExpiry,
                maxDownloads: '',
                protect: false,
                password: '',

                // Upload
                uploader: null,            // istanza FileDropUploader
                partsTotal: 0,
                shareUrl: null,            // link completo con #key=…
                progress: 0,
                speed: 0,                  // byte/s
                eta: null,                 // secondi
                ringLength: 2 * Math.PI * 52,

                // Risultato
                result: null,
                qrDataUrl: null,
                uploadToken: null,
                receipt: null,             // ricevuta di download dell'ultimo invio
                receiptUrl: null,
                receiptTimer: null,
                copiedId: null,
                feedback: { positive: null, comment: '', busy: false, sent: false, error: null },

                savedHere: true,           // l'ultimo invio è davvero nell'elenco di questo browser

                // I tuoi invii recenti (localStorage)
                history: [],
                historyBusy: false,
                historyError: null,

                // Invii interrotti, da riprendere (localStorage)
                pending: [],
                chosen: null,              // impronta dei file scelti
                wanted: null,              // invio di cui si è premuto "Riprendi", in attesa del file
                pendingError: null,

                // Cloudflare Turnstile
                captcha: null,             // riquadro isolato, vedi captcha.js
                stepsTracker: null,        // contatori anonimi, vedi steps.js

                init() {
                    this.loadHistory();
                    this.loadPending();
                    this.stepsTracker = window.FlashSendSteps?.(this.cfg.stepsUrl, this.cfg.captchaUrl) || null;
                    this.$watch('items', () => { this.matchPending(); if (this.items.length) this.step('file_chosen'); });
                    document.addEventListener('visibilitychange', () => {
                        if (document.visibilityState === 'visible' && this.screen === 'select') this.loadHistory();
                    });
                    this.captcha = window.FlashSendCaptcha?.(this.$refs.captcha, this.cfg.captchaUrl, 'upload');
                },

                step(name) {
                    this.stepsTracker?.mark(name);
                },

                // Stesse regole del server: almeno 8 caratteri, una lettera e un numero.
                get passwordOk() {
                    return this.password.length >= 8 && /\p{L}/u.test(this.password) && /\p{N}/u.test(this.password);
                },

                get canSubmit() {
                    return this.items.length > 0 && this.totalSize() > 0 && !this.busy && (!this.protect || this.passwordOk);
                },

                /* ---------------- Testi per la vista (build CSP di Alpine: niente espressioni complesse) ---------------- */

                expiryLabel(d) {
                    const label = d === 1 ? t('1 giorno') : t(':n giorni', { n: d });
                    return d === this.cfg.defaultExpiry ? label + ' ' + t('(consigliato)') : label;
                },
                limitLabel(n) {
                    return n === 1 ? t('Dopo 1 download (uso singolo)') : t('Dopo :n download', { n });
                },
                toggleProtect() {
                    this.protect = !this.protect;
                    if (this.protect) this.$nextTick(() => this.$refs.password.focus());
                },
                partsLabel() {
                    return ' ' + t('in :n parti, 3 alla volta', { n: this.partsTotal });
                },
                percent() {
                    return Math.floor(this.progress);
                },
                get stopped() {
                    return this.pauseReason !== null;
                },
                progressTitle() {
                    if (this.finalizing) return t('Finalizzazione…');
                    if (this.pauseReason === 'network') return t('Connessione interrotta: riprovo da solo…');
                    if (this.stalled && !this.stopped) return t('La connessione non risponde: tra poco riprovo da solo…');
                    return this.stopped ? t('In pausa') : t('Cifratura e caricamento');
                },
                speedLabel() {
                    return this.speed ? I.number(this.speed / 1048576, 1) + ' MB/s' : '—';
                },
                downloadsLabel() {
                    const max = this.result && this.result.max_downloads;
                    if (!max) return t('Illimitati');
                    return max === 1 ? t('Uso singolo') : t('Si distrugge dopo :n', { n: max });
                },
                downloaded() {
                    return !!(this.receipt && this.receipt.download_count);
                },
                selectShareUrl() {
                    this.$refs.shareUrl.select();
                },

                /* ---------------- Upload ---------------- */

                async start() {
                    if (!this.canSubmit) return;
                    if (!window.isSecureContext || !window.crypto?.subtle) {
                        this.error = t('La cifratura richiede HTTPS (o localhost).');
                        return;
                    }
                    if (this.captcha?.enabled && !this.captcha.token()) {
                        this.error = t('Attendi la verifica anti-bot qui sopra, poi riprova.');
                        return;
                    }
                    await this.send((uploader) => uploader.start({
                        expiryDays: this.expiryDays,
                        maxDownloads: this.maxDownloads === '' ? null : Number(this.maxDownloads),
                        password: this.protect ? this.password : null,
                        captcha: this.captcha?.token(),
                    }));
                    this.captcha?.reset(); // il token vale una sola volta
                },

                /** Invia i file scelti: `run` avvia un upload nuovo oppure ne continua uno interrotto. */
                async send(run, resumed = null) {
                    this.busy = true;
                    this.error = null;
                    this.dailyLimit = false;
                    this.pauseReason = null; this.pauseMessage = null; this.pendingError = null; this.wanted = null;
                    this.progress = resumed ? resumed.percent : 0;
                    this.speed = 0; this.eta = null; this.partsTotal = 0;

                    const H = window.FlashSendHistory;
                    let uuid = null;
                    let unlock = () => {};
                    let saved = -1;            // parti completate già annotate
                    const track = (id) => { uuid = id; unlock = H.lockPending(id); };
                    if (resumed) track(resumed.uuid);

                    let bundle;
                    let fingerprint;
                    try {
                        bundle = window.FileDropBundle.build(this.items);
                        fingerprint = await window.FileDropBundle.fingerprint(this.items);
                        if (resumed && fingerprint !== resumed.fingerprint) throw new Error(t('Il file non è lo stesso di prima.'));
                    } catch (e) {
                        this.error = e.message;
                        this.busy = false;
                        unlock();
                        return;
                    }

                    const name = bundle.count > 1 ? `${bundle.meta.name} (${t(':n file', { n: bundle.count })})` : bundle.meta.name;
                    this.uploader = new window.FileDropUploader({
                        file: bundle.blob,
                        meta: bundle.meta,
                        endpoints: this.cfg.endpoints,
                        concurrency: 3,
                        retries: 3,
                        // Quanto serve per riprendere anche dopo aver chiuso la pagina.
                        onSession: (s) => {
                            track(s.uuid);
                            H.addPending({
                                uuid: s.uuid, token: s.token, key: s.key, resume_until: s.resumeUntil, fingerprint, name,
                                size: bundle.size, count: bundle.count, folder: this.items.some((i) => i.path.includes('/')), percent: 0,
                            });
                        },
                        onProgress: (p) => {
                            this.partsTotal = p.partsTotal;
                            this.finalizing = p.phase === 'finalizing';
                            this.pauseReason = p.phase === 'paused' ? p.reason : null;
                            this.stalled = !!p.stalled;
                            this.pauseMessage = p.message || null;
                            if (p.phase === 'paused') { this.speed = 0; this.eta = null; }
                            if (p.phase !== 'uploading') return;
                            if (p.partsDone !== saved && p.partsTotal) {
                                saved = p.partsDone;
                                H.updatePending(uuid, { percent: Math.floor(p.partsDone / p.partsTotal * 100) });
                            }
                            this.progress = p.percent;
                            this.speed = p.speed;
                            this.eta = p.eta;
                        },
                    });

                    try {
                        this.screen = 'uploading';
                        this.step('upload_started');
                        const { result, shareUrl, uploadToken } = await run(this.uploader);
                        this.step('upload_done');
                        this.result = { ...result, name };
                        this.shareUrl = shareUrl;
                        this.uploadToken = uploadToken;
                        this.receiptUrl = window.FlashSendHistory.receiptUrl(this.cfg.receiptBase, result.uuid, uploadToken);
                        this.qrDataUrl = this.makeQr(shareUrl);
                        window.FlashSendHistory.addSent({
                            uuid: result.uuid, name: this.result.name, size_human: result.size_human,
                            url: shareUrl, token: uploadToken, expires_at: result.expires_at, created_at: new Date().toISOString(),
                        });
                        this.savedHere = window.FlashSendHistory.sent().some((h) => h.uuid === result.uuid);
                        this.receipt = { download_count: 0, state: 'active' };
                        this.screen = 'ready';
                        this.watchReceipt();
                    } catch (e) {
                        this.screen = 'select';
                        if (e?.name !== 'AbortError') {
                            this.step('upload_error');
                            this.error = e?.message || t('Si è verificato un errore imprevisto.');
                            this.dailyLimit = e?.code === 'traffic_limit';
                        }
                    } finally {
                        this.busy = false;
                        this.finalizing = false;
                        this.pauseReason = null;
                        this.uploader = null;
                        // Finito, annullato o non più recuperabile: chiave e token non servono più.
                        if (uuid) H.removePending(uuid);
                        unlock();
                        this.loadPending();
                    }
                },

                pause() {
                    this.uploader?.pause();
                },

                resume() {
                    this.pauseReason = null;
                    this.uploader?.resume();
                },

                /* ---------------- Invii interrotti ---------------- */

                async loadPending() {
                    this.pending = await window.FlashSendHistory.pending();
                },

                pendingLabel(p) {
                    return I.bytes(p.size) + ' · ' + t('caricato al :n%', { n: p.percent }) + ' · ' + t('riprendibile fino al :date', { date: I.date(p.resume_until) });
                },

                pendingButton(p) {
                    if (this.chosen === p.fingerprint) return t('Riprendi l\'invio');
                    return p.folder ? t('Scegli la cartella e riprendi') : t('Scegli il file e riprendi');
                },

                /** A ogni scelta di file: sono quelli di un invio interrotto? */
                async matchPending() {
                    this.pendingError = null;
                    if (!this.pending.length || !this.items.length) { this.chosen = null; return; }
                    const items = this.items;
                    const chosen = await window.FileDropBundle.fingerprint(items);
                    if (items !== this.items) return; // nel frattempo la scelta è cambiata
                    this.chosen = chosen;
                    const p = this.wanted;
                    if (!p) return;
                    if (chosen === p.fingerprint) { await this.resumePending(p); return; }
                    if (this.items.length >= p.count) this.pendingError = t('Non è lo stesso file di “:name”: devono coincidere nome, dimensione e data di modifica.', { name: p.name });
                },

                async resumePending(p) {
                    if (this.busy) return;
                    if (this.chosen === p.fingerprint) {
                        await this.send((uploader) => uploader.continueFrom(p), p);
                        return;
                    }
                    this.clearFiles();
                    this.wanted = p;
                    if (p.folder) this.openFolderPicker(); else this.$refs.input.click();
                },

                async discardPending(p) {
                    if (!window.confirm(t('Eliminare l\'invio interrotto “:name”? Le parti già caricate verranno cancellate.', { name: p.name }))) return;
                    await window.FlashSendHistory.abortPending(this.cfg.endpoints.transfer, p);
                    window.FlashSendHistory.removePending(p.uuid);
                    await this.loadPending();
                },

                /** Ferma i PUT in corso; uploader.start() annulla il multipart su R2 (abort). */
                async cancel() {
                    await this.uploader?.cancel();
                },

                onBeforeUnload(e) {
                    if (this.screen === 'uploading') { // si potrebbe riprendere, ma le parti a metà andrebbero perse
                        e.preventDefault();
                        e.returnValue = '';
                    }
                },

                /* ---------------- Screen 3 ---------------- */

                async copyLink() {
                    const url = this.shareUrl;
                    try {
                        await navigator.clipboard.writeText(url);
                    } catch (_) {
                        // Fallback per contesti non sicuri (http) o browser datati.
                        this.$refs.shareUrl.select();
                        document.execCommand('copy');
                    }
                    this.copied = true;
                    this.step('link_copied');
                    clearTimeout(this._copiedTimer);
                    this._copiedTimer = setTimeout(() => (this.copied = false), 2000);
                },

                async share() {
                    this.step('link_copied');
                    const data = { title: t('Ti ho inviato dei file con :brand', { brand: this.cfg.brand }), text: `${this.result.name} (${this.result.size_human})`, url: this.shareUrl };
                    if (navigator.share) {
                        try { await navigator.share(data); } catch (_) { /* chiuso dall'utente */ }
                        return;
                    }
                    window.location.href = `mailto:?subject=${encodeURIComponent(data.title)}&body=${encodeURIComponent(data.text + '\n' + data.url)}`;
                },

                /* ---------------- Ricevuta, invii recenti, feedback ---------------- */

                describe(s) {
                    return window.FlashSendHistory.describe(s);
                },

                /** Controlla la ricevuta ogni 15 s finché la pagina è aperta sul link pronto. */
                watchReceipt() {
                    clearInterval(this.receiptTimer);
                    const uuid = this.result.uuid;
                    const token = this.uploadToken;
                    const check = async () => {
                        if (this.screen !== 'ready' || this.result?.uuid !== uuid) { clearInterval(this.receiptTimer); return; }
                        if (document.visibilityState === 'hidden' && this.receipt?.download_count) return;
                        try {
                            const s = await window.FlashSendHistory.status(this.cfg.endpoints.transfer, uuid, token);
                            const before = this.receipt?.download_count || 0;
                            this.receipt = s;
                            if ((s.download_count || 0) > before) document.title = `✓ ${t('Scaricato')} · ${this.cfg.brand}`;
                        } catch (_) { /* riprova al prossimo giro */ }
                    };
                    this.receiptTimer = setInterval(check, 15000);
                },

                /** Rilegge l'elenco salvato (può essere cambiato in un'altra scheda), tenendo gli stati già noti. */
                loadHistory() {
                    const known = new Map(this.history.map((h) => [h.uuid, h]));
                    this.history = window.FlashSendHistory.sent().map((h) => known.get(h.uuid) || { ...h, status: null, failed: false, checkedAt: 0 });
                    this.refreshHistory();
                },

                sentLabel(h) {
                    const text = h.status || h.failed ? this.describe(h.status) : t('Controllo lo stato…');
                    return text + ' · ' + h.size_human;
                },
                linkWorks(h) {
                    return !h.status || h.status.state === 'active';
                },
                /** Già eliminato, o disattivato (e allora il server non lo lascia eliminare): si può solo togliere dall'elenco. */
                onlyRemovable(h) {
                    return !!h.status && (!!h.status.gone || h.status.state === 'disabled');
                },

                /** Toglie da questo browser link, chiavi e token salvati (i file restano online fino alla scadenza). */
                clearHistory() {
                    if (!window.confirm(t('Cancellare da questo browser lo storico degli invii, con i link e le chiavi? I file restano online fino alla scadenza.'))) return;
                    window.FlashSendHistory.clearSent();
                    this.history = [];
                    this.historyError = null;
                },

                /**
                 * Chiede lo stato di ogni invio. Il server accetta 60 richieste al minuto e l'elenco arriva a 30 invii:
                 * da solo (tornando sulla scheda) non richiede uno stato letto da meno di un minuto, con "Aggiorna" (all) sì.
                 */
                async refreshHistory(all = false) {
                    if (this.historyBusy) return;
                    this.historyBusy = true;
                    this.historyError = null;
                    const started = Date.now();
                    const done = new Set();
                    const due = (h) => !done.has(h.uuid) && !h.status?.gone && (all || started - h.checkedAt > 60000);
                    let errors = 0;
                    // L'elenco può cambiare durante le attese: il prossimo si cerca ogni volta in quello attuale.
                    for (let h = this.history.find(due); h && errors < 2; h = this.history.find(due)) {
                        done.add(h.uuid);
                        try {
                            h.status = await window.FlashSendHistory.status(this.cfg.endpoints.transfer, h.uuid, h.token);
                            h.checkedAt = Date.now();
                            h.failed = false;
                        } catch (_) {
                            h.failed = true;
                            errors++;
                        }
                    }
                    if (errors) {
                        // Dopo due errori ci si ferma: insistere allungherebbe solo il blocco.
                        if (errors > 1) this.history.filter(due).forEach((h) => { h.failed = true; });
                        this.historyError = t('Stato degli invii non aggiornato. Riprova tra un minuto.');
                    }
                    this.historyBusy = false;
                },

                async deleteSent(h) {
                    this.historyError = null;
                    if (!this.onlyRemovable(h)) {
                        if (!window.confirm(t('Eliminare subito “:name”? Il link smetterà di funzionare.', { name: h.name }))) return;
                        const H = window.FlashSendHistory;
                        try {
                            await H.destroy(this.cfg.endpoints.transfer, h.uuid, h.token);
                        } catch (e) {
                            this.historyError = e.message;
                            // Forse è stato disattivato nel frattempo: con lo stato nuovo si può togliere dall'elenco.
                            try { h.status = await H.status(this.cfg.endpoints.transfer, h.uuid, h.token); } catch (_) { /* resta quello di prima */ }
                            return;
                        }
                    }
                    window.FlashSendHistory.removeSent(h.uuid);
                    this.history = this.history.filter((x) => x.uuid !== h.uuid);
                },

                async copyText(text, id) {
                    try { await navigator.clipboard.writeText(text); } catch (_) { window.prompt(t('Copia il link:'), text); }
                    this.copiedId = id;
                    setTimeout(() => { if (this.copiedId === id) this.copiedId = null; }, 2000);
                },

                async sendFeedback() {
                    if (this.feedback.positive === null || this.feedback.busy) return;
                    this.feedback.busy = true;
                    this.feedback.error = null;
                    try {
                        const res = await fetch(this.cfg.feedbackEndpoint, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                            body: JSON.stringify({ positive: this.feedback.positive, comment: window.FlashSendLinkKey.strip(this.feedback.comment) || null, context: 'upload' }),
                        });
                        if (!res.ok) throw new Error(res.status === 429 ? t('Troppi feedback, riprova più tardi.') : t('Invio non riuscito.'));
                        this.feedback.sent = true;
                    } catch (e) {
                        this.feedback.error = e.message;
                    } finally {
                        this.feedback.busy = false;
                    }
                },

                reset() {
                    clearInterval(this.receiptTimer);
                    document.title = document.title.replace(/^✓ [^·]+· /, '');
                    this.loadHistory();
                    Object.assign(this, {
                        items: [], receipt: null, receiptUrl: null, uploadToken: null,
                        feedback: { positive: null, comment: '', busy: false, sent: false, error: null },
                        screen: 'select', result: null, qrDataUrl: null, shareUrl: null,
                        password: '', protect: false, showPassword: false, error: null, dailyLimit: false, copied: false,
                        progress: 0, speed: 0, eta: null, partsTotal: 0,
                        expiryDays: this.cfg.defaultExpiry, maxDownloads: '',
                    });
                    if (this.$refs.input) this.$refs.input.value = '';
                },

                /* ---------------- Utility ---------------- */

                /** QR code come data URL (libreria qrcode-generator, globale "qrcode"). */
                makeQr(text) {
                    const qr = window.qrcode(0, 'M'); // 0 = versione automatica, correzione errori M
                    qr.addData(text);
                    qr.make();
                    return qr.createDataURL(6, 2);    // 6 px per modulo, 2 moduli di margine
                },

                formatEta(s) {
                    if (s === null || !isFinite(s)) return '—';
                    if (s < 1) return t('meno di 1 s');
                    if (s < 60) return `${Math.ceil(s)} s`;
                    if (s < 3600) return `${Math.floor(s / 60)} min ${Math.ceil(s % 60)} s`;
                    return `${Math.floor(s / 3600)} h ${Math.floor((s % 3600) / 60)} min`;
                },

                formatDate(iso) {
                    return I.date(iso);
                },
            }));
        });
    </script>
    @endpush
</x-layout>

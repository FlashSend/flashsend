{{--
    Pagina per chi deve caricare file verso una richiesta (/r/{uuid}#k=…&pk=…).

    - k  = chiave AES che decifra titolo e messaggio della richiesta;
    - pk = chiave pubblica del richiedente: la chiave di ogni file viene avvolta per lui
           (ECDH), quindi solo la sua casella potrà aprire i file. Il server non la vede.
--}}
@php
    /** @var \App\Models\FileRequest $fileRequest */
    $open = $fileRequest->isOpen();
    $config = [
        'requestUuid' => $fileRequest->uuid,
        'encryptedMeta' => $fileRequest->encrypted_meta,
        'maxSize' => config('filedrop.max_size_bytes'),
        'maxSizeLabel' => \App\Support\Size::label((int) config('filedrop.max_size_bytes')),
        // Quanto resta del limite di caricamenti, solo quando è poco (altrimenti null).
        'space' => app(\App\Services\TrafficCap::class)->lowSpace(),
        'brand' => config('filedrop.brand'),
        'endpoints' => [
            'init' => route('api.multipart.init'),
            'transfer' => url('/api/transfers'),
        ],
        'feedbackEndpoint' => route('api.feedback'),
        'captchaUrl' => \App\Services\Turnstile::frameUrl(),
        'donateUrl' => config('filedrop.donate_url') ?: null,
    ];
@endphp

<x-layout :title="__('Carica i file')">
    <x-slot:nav>
        <a href="{{ route('home') }}" class="rounded-xl border border-white/10 px-3 py-1.5 text-xs font-medium text-slate-300 transition hover:bg-white/5 hover:text-white">{{ __("Cos'è :brand?", ['brand' => config('filedrop.brand')]) }}</a>
    </x-slot:nav>

    <section class="mx-auto w-full max-w-xl flex-1 px-4 py-12 sm:py-16">
        @if (! $open)
            <div class="rounded-2xl border border-white/10 bg-ink-900/80 p-8 text-center">
                <span class="mx-auto grid h-14 w-14 place-items-center rounded-full bg-amber-500/10 text-amber-400">
                    <svg class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M12 7v5l3 2"/></svg>
                </span>
                <h1 class="mt-5 text-xl font-bold text-white">{{ __('Questa richiesta non accetta più file') }}</h1>
                <p class="mt-2 text-sm text-slate-400">{{ __('È scaduta, è stata chiusa o ha già ricevuto il numero massimo di file. Chiedi a chi te l\'ha mandata un link nuovo.') }}</p>
            </div>
        @else
        <div x-data="requestUpload">
            {{-- Intestazione: titolo decifrato nel browser --}}
            <div class="text-center">
                <span class="inline-flex items-center gap-2 rounded-full border border-cyan-400/20 bg-cyan-500/10 px-3 py-1 text-xs font-medium text-cyan-300">
                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2.2" stroke="currentColor"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 1 1 8 0v4"/></svg>
                    {{ __('Cifrato end-to-end · solo il destinatario può aprire i file') }}
                </span>
                <p class="mt-5 text-sm text-slate-400" x-show="req && req.name" x-text="askedBy()"></p>
                <h1 class="mt-1 text-2xl font-extrabold tracking-tight text-white sm:text-3xl" x-text="(req && req.title) || $t('Richiesta di file')">{{ __('Richiesta di file') }}</h1>
                <p class="mx-auto mt-3 max-w-md whitespace-pre-line text-slate-400" x-show="req && req.message" x-text="req && req.message"></p>
            </div>

            <template x-if="state === 'nokey'">
                <p role="alert" class="mt-8 rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-200">
                    {{ __('Link incompleto: la parte dopo # manca o è stata tagliata. Chiedi a chi te l\'ha mandato di rimandarti il link completo.') }}
                </p>
            </template>

            {{-- Modulo di caricamento --}}
            <form x-show="state === 'ready'" x-cloak class="mt-8 rounded-2xl border border-white/10 bg-ink-900/80 p-6 shadow-2xl shadow-black/40 backdrop-blur" @submit.prevent="send()">
                @include('partials.file-picker')
                @include('partials.upload-notices')

                <div class="mt-5 grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="from" class="mb-1.5 block text-sm font-medium text-slate-300">{{ __('Il tuo nome') }}</label>
                        <input id="from" x-model="from" maxlength="80" autocomplete="name" placeholder="{{ __('Così sa chi glieli ha mandati') }}"
                               class="w-full rounded-xl border border-white/10 bg-ink-800 px-4 py-3 text-sm text-white outline-none placeholder:text-slate-500 focus:border-indigo-500">
                    </div>
                    <div>
                        <label for="note" class="mb-1.5 block text-sm font-medium text-slate-300">{{ __('Nota') }} <span class="text-slate-500">{{ __('(facoltativa)') }}</span></label>
                        <input id="note" x-model="note" maxlength="500" placeholder="{{ __('Es. manca la CU, arriva domani') }}"
                               class="w-full rounded-xl border border-white/10 bg-ink-800 px-4 py-3 text-sm text-white outline-none placeholder:text-slate-500 focus:border-indigo-500">
                    </div>
                </div>
                <p class="mt-2 text-xs text-slate-500">{{ __('Anche nome e nota vengono cifrati: li legge solo il destinatario.') }}</p>

                <div x-ref="captcha" x-show="cfg.captchaUrl" class="mt-5 flex justify-center"></div>

                <p x-show="error" x-cloak x-text="error" role="alert" class="mt-5 rounded-xl border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300"></p>
                <a x-show="dailyLimit && cfg.donateUrl" x-cloak :href="cfg.donateUrl" target="_blank" rel="noopener noreferrer"
                   class="mt-3 inline-flex items-center gap-2 rounded-xl bg-amber-400 px-4 py-2 text-sm font-semibold text-ink-950 transition hover:bg-amber-300">☕ {{ __('Aiutaci ad alzare il limite: offrici un caffè') }}</a>

                <button type="submit" :disabled="!canSend()"
                        class="mt-6 flex w-full items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-indigo-600 to-violet-600 px-6 py-3.5 font-semibold text-white shadow-lg shadow-violet-600/25 transition hover:from-indigo-500 hover:to-violet-500 disabled:cursor-not-allowed disabled:opacity-40">
                    <span x-text="busy ? $t('Preparazione…') : $t('Invia in modo sicuro')"></span>
                </button>

                <p class="mt-4 text-center text-xs leading-relaxed text-slate-500">
                    {{ __('Caricando un file accetti i') }} <a href="{{ route('legal.terms') }}" class="text-slate-400 underline underline-offset-2 hover:text-white">{{ __('Termini di servizio') }}</a>.
                    {{ __('Non serve un account.') }} <a href="{{ route('security') }}" class="text-slate-400 underline underline-offset-2 hover:text-white">{{ __('Come funziona la cifratura') }}</a>
                </p>
            </form>

            {{-- Caricamento in corso --}}
            <div x-show="state === 'uploading'" x-cloak class="mt-8 rounded-2xl border border-white/10 bg-ink-900/80 p-6 text-center">
                <p class="font-semibold text-white" role="status" x-text="progressTitle()"></p>
                <p class="mt-1 truncate text-sm text-slate-400" x-text="label() + ' · ' + formatBytes(totalSize())"></p>
                <div class="mt-5 h-2 overflow-hidden rounded-full bg-white/5">
                    <div class="h-full rounded-full bg-gradient-to-r from-cyan-500 to-violet-500 transition-[width] duration-300" :style="{ width: progress + '%' }"></div>
                </div>
                <div class="mt-2 flex justify-between text-xs tabular-nums text-slate-500">
                    <span x-text="percent() + '%'"></span>
                    <span x-text="speedLabel()"></span>
                </div>
                <p x-show="stopped" x-cloak class="mt-3 rounded-xl border border-amber-500/20 bg-amber-500/5 px-3 py-2 text-xs text-amber-200/90" x-text="stoppedNote()"></p>
                <div class="mt-5 grid grid-cols-2 gap-3">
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
            </div>

            {{-- Fatto --}}
            <div x-show="state === 'done'" x-cloak class="mt-8 rounded-2xl border border-white/10 bg-ink-900/80 p-8 text-center">
                <span class="mx-auto grid h-14 w-14 place-items-center rounded-full bg-emerald-500/15 text-emerald-400 ring-8 ring-emerald-500/5">
                    <svg class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/></svg>
                </span>
                <h2 class="mt-5 text-xl font-bold text-white">{{ __('File inviati') }}</h2>
                <p class="mt-1 text-sm text-slate-400" x-text="doneMessage()"></p>
                <button type="button" @click="again()" class="mt-6 rounded-xl border border-white/10 px-5 py-2.5 text-sm font-semibold text-slate-200 hover:bg-white/5">{{ __('Invia altri file') }}</button>

                <div class="mt-6 border-t border-white/5 pt-5" x-show="!fbSent">
                    <p class="text-sm text-slate-300">{{ __("Com'è andata?") }}</p>
                    <div class="mt-2 flex justify-center gap-3">
                        <button type="button" @click="feedback(true)" class="rounded-xl border border-white/10 px-4 py-2 text-lg hover:bg-white/5" aria-label="{{ __('Bene') }}">👍</button>
                        <button type="button" @click="feedback(false)" class="rounded-xl border border-white/10 px-4 py-2 text-lg hover:bg-white/5" aria-label="{{ __('Male') }}">👎</button>
                    </div>
                </div>
                <p x-show="fbSent" x-cloak class="mt-6 text-sm text-emerald-300">{{ __('Grazie!') }}</p>
                <p class="mt-6 text-xs text-slate-500">{{ __('Anche tu hai bisogno di ricevere file?') }} <a href="{{ route(app()->getLocale() === 'it' ? 'requests.create' : 'requests.create.en') }}" class="text-indigo-300 underline underline-offset-2">{{ __('Crea la tua richiesta gratis') }}</a></p>
            </div>
        </div>
        @endif
    </section>

    @if ($open)
        @push('head-scripts')
            @if ($config['captchaUrl'])
                <script defer src="{{ asset('js/captcha.js') }}?v={{ filemtime(public_path('js/captcha.js')) }}"></script>
            @endif
            <script defer src="{{ asset('js/filedrop-crypto.js') }}?v={{ filemtime(public_path('js/filedrop-crypto.js')) }}"></script>
            <script defer src="{{ asset('js/bundle.js') }}?v={{ filemtime(public_path('js/bundle.js')) }}"></script>
            <script defer src="{{ asset('js/picker.js') }}?v={{ filemtime(public_path('js/picker.js')) }}"></script>
            <script defer src="{{ asset('js/uploader.js') }}?v={{ filemtime(public_path('js/uploader.js')) }}"></script>
        @endpush

        @push('scripts')
        <script>
            window.FILEDROP_REQUEST_UPLOAD = @js($config);

            document.addEventListener('alpine:init', () => {
                const t = window.FlashSendI18n.t;
                const I = window.FlashSendI18n;

                Alpine.data('requestUpload', (cfg = window.FILEDROP_REQUEST_UPLOAD) => ({
                    ...window.FlashSendPicker(),
                    cfg,
                    state: 'loading',     // loading | nokey | ready | uploading | done
                    req: null,
                    publicKey: null,
                    from: '',
                    note: '',
                    busy: false,
                    finalizing: false,
                    pauseReason: null,    // user | network | limit
                    stalled: false,        // nessun byte da un po', riproverà da solo
                    pauseMessage: null,
                    error: null,
                    dailyLimit: false,
                    progress: 0,
                    speed: 0,
                    uploader: null,
                    sentLabel: '',
                    captcha: null,
                    fbSent: false,

                    askedBy() {
                        return t(':name ti chiede di caricare:', { name: this.req ? this.req.name : '' });
                    },
                    percent() {
                        return Math.floor(this.progress);
                    },
                    speedLabel() {
                        return this.speed ? I.number(this.speed / 1048576, 1) + ' MB/s' : '';
                    },
                    get stopped() {
                        return this.pauseReason !== null;
                    },
                    progressTitle() {
                        if (this.finalizing) return t('Finalizzazione…');
                        if (this.pauseReason === 'network') return t('Connessione interrotta: riprovo da solo…');
                        if (this.stalled && !this.stopped) return t('La connessione non risponde: tra poco riprovo da solo…');
                        return this.stopped ? t('In pausa') : t('Cifratura e invio…');
                    },
                    stoppedNote() {
                        if (this.pauseReason === 'limit') return this.pauseMessage;
                        return t('Quando riprendi si continua da qui. Lascia aperta questa pagina: se la chiudi dovrai ricominciare.');
                    },
                    pause() {
                        if (this.uploader) this.uploader.pause();
                    },
                    resume() {
                        this.pauseReason = null;
                        if (this.uploader) this.uploader.resume();
                    },
                    cancel() {
                        if (this.uploader) this.uploader.cancel();
                    },
                    doneMessage() {
                        const who = this.req && this.req.name
                            ? t('arriveranno a :name', { name: this.req.name })
                            : t('sono arrivati al destinatario');
                        return t(':files :who, cifrati. Puoi chiudere la pagina.', { files: this.sentLabel, who });
                    },

                    async init() {
                        window.FlashSendRequestUpload = this; // per l'avviso alla chiusura della pagina
                        const C = window.FileDropCrypto;
                        const h = C.hashParams(window.location.hash);
                        // Link completo incollato nella stessa scheda: cambia solo il #, il browser non ricarica da solo.
                        window.addEventListener('hashchange', () => { if (this.state === 'nokey') window.location.reload(); });
                        if (!h.k || !h.pk) { this.state = 'nokey'; return; }
                        this.publicKey = h.pk;
                        try {
                            // pk è in fondo al link: se è tagliata o alterata meglio dirlo subito, non al momento dell'invio.
                            if (!(await C.isValidPublicKey(h.pk))) throw new Error('pk');
                            this.req = await C.decryptMeta(await C.importKey(h.k), this.cfg.encryptedMeta);
                            document.title = `${this.req.title} · ${this.cfg.brand}`;
                        } catch (_) {
                            this.state = 'nokey';
                            return;
                        }
                        this.state = 'ready';
                        this.$nextTick(() => { this.captcha = window.FlashSendCaptcha?.(this.$refs.captcha, this.cfg.captchaUrl, 'upload'); });
                    },

                    canSend() {
                        return this.items.length > 0 && this.totalSize() > 0 && !this.busy;
                    },

                    async send() {
                        if (!this.canSend()) return;
                        if (!window.isSecureContext || !window.crypto?.subtle) { this.error = t('La cifratura richiede HTTPS (o localhost).'); return; }
                        if (this.captcha?.enabled && !this.captcha.token()) { this.error = t('Attendi la verifica anti-bot qui sopra, poi riprova.'); return; }

                        let bundle;
                        try { bundle = window.FileDropBundle.build(this.items); } catch (e) { this.error = e.message; return; }
                        // Nome e nota viaggiano nei metadati cifrati: li legge solo il richiedente.
                        const meta = { ...bundle.meta, from: this.from.trim() || null, note: this.note.trim() || null };
                        if (meta.bundle && meta.from && meta.name.startsWith('FlashSend - ')) {
                            meta.name = `${meta.from.replace(/[\\/:*?"<>|]/g, '')} - ${bundle.count} file.zip`;
                        }

                        this.busy = true;
                        this.error = null;
                        this.dailyLimit = false;
                        this.progress = 0;
                        this.pauseReason = null;
                        this.uploader = new window.FileDropUploader({
                            file: bundle.blob,
                            meta,
                            endpoints: this.cfg.endpoints,
                            onProgress: (p) => {
                                this.finalizing = p.phase === 'finalizing';
                                this.pauseReason = p.phase === 'paused' ? p.reason : null;
                                this.stalled = !!p.stalled;
                                this.pauseMessage = p.message || null;
                                if (p.phase === 'paused') this.speed = 0;
                                if (p.phase === 'uploading') { this.progress = p.percent; this.speed = p.speed; }
                            },
                        });
                        try {
                            this.state = 'uploading';
                            await this.uploader.start({
                                expiryDays: null,
                                captcha: this.captcha?.token(),
                                request: { uuid: this.cfg.requestUuid, publicKey: this.publicKey },
                            });
                            this.sentLabel = bundle.count > 1 ? t('I :n file', { n: bundle.count }) : `“${bundle.meta.name}”`;
                            this.state = 'done';
                        } catch (e) {
                            this.state = 'ready';
                            if (e?.name !== 'AbortError') {
                                this.error = e?.message || t('Si è verificato un errore imprevisto.');
                                this.dailyLimit = e?.code === 'traffic_limit';
                            }
                        } finally {
                            this.busy = false;
                            this.finalizing = false;
                            this.uploader = null;
                            this.captcha?.reset();
                        }
                    },

                    again() {
                        this.clearFiles();
                        this.note = '';
                        this.state = 'ready';
                    },

                    async feedback(positive) {
                        this.fbSent = true;
                        try {
                            await fetch(this.cfg.feedbackEndpoint, {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                                body: JSON.stringify({ positive, context: 'request' }),
                            });
                        } catch (_) {}
                    },
                }));
            });

            // Chiudere la pagina durante l'invio lo interromperebbe.
            window.addEventListener('beforeunload', (e) => {
                if (window.FlashSendRequestUpload?.state === 'uploading') {
                    e.preventDefault();
                    e.returnValue = '';
                }
            });
        </script>
        @endpush
    @endif
</x-layout>

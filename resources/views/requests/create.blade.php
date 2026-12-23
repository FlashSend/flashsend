{{--
    Crea una richiesta di file ("chiedimi un file").

    Tutto nel browser:
      - coppia di chiavi ECDH P-256 (pubblica → link per i clienti, privata → link della casella);
      - chiave AES per titolo e messaggio (in entrambi i link, dopo il #);
      - POST /api/requests con il solo titolo cifrato → uuid + token della casella.
--}}
@php
    $config = [
        'endpoint' => route('api.requests.store'),
        'expiryOptions' => config('filedrop.request_expiry_days'),
        'defaultExpiry' => config('filedrop.default_request_expiry_days'),
        'fileExpiryDays' => config('filedrop.default_expiry_days'),
        'maxUploads' => config('filedrop.request_max_uploads'),
        'captchaUrl' => \App\Services\Turnstile::frameUrl(),
    ];
@endphp

<x-layout :title="__('Richiedi un file')"
          :metaTitle="__('Richiedi file a un cliente, cifrati e senza account').' · '.config('filedrop.brand')"
          :description="__('Crea un link e mandalo a clienti o colleghi: ti caricano documenti cifrati end-to-end, senza registrazione. Solo tu puoi aprirli.')"
          :canonical="url()->current()"
          robots="index, follow">
    <x-slot:nav>
        <a href="{{ route('home') }}" class="rounded-xl border border-white/10 px-3 py-1.5 text-xs font-medium text-slate-300 transition hover:bg-white/5 hover:text-white">{{ __('Invia un file') }}</a>
    </x-slot:nav>

    <section class="mx-auto w-full max-w-xl flex-1 px-4 py-12 sm:py-16" x-data="createRequest">
        <div class="text-center">
            <span class="inline-flex items-center gap-2 rounded-full border border-cyan-400/20 bg-cyan-500/10 px-3 py-1 text-xs font-medium text-cyan-300">
                <span class="h-1.5 w-1.5 rounded-full bg-cyan-400"></span>
                {{ __('Ricevi file cifrati · senza account') }}
            </span>
            <h1 class="mt-5 text-3xl font-extrabold tracking-tight text-white sm:text-4xl">{{ __('Chiedi un file a chiunque.') }}</h1>
            <p class="mt-3 text-slate-400">
                {{ __('Crei un link, lo mandi a un cliente e lui ti carica i documenti. Vengono cifrati nel suo browser con la tua chiave: né noi né altri possono aprirli. Utile per commercialisti, avvocati, fotografi, agenzie.') }}
            </p>
        </div>

        {{-- Modulo --}}
        <div x-show="!created" class="mt-8">
            @include('partials.mode-switch', ['current' => 'request'])
        </div>
        <form x-show="!created" class="mt-3 rounded-2xl border border-white/10 bg-ink-900/80 p-6 shadow-2xl shadow-black/40 backdrop-blur" @submit.prevent="create()">
            <label for="req-title" class="mb-1.5 block text-sm font-medium text-slate-300">{{ __('Cosa ti serve?') }}</label>
            <input id="req-title" x-model="title" required maxlength="120" placeholder="{{ __('Es. Documenti per la dichiarazione dei redditi') }}"
                   class="w-full rounded-xl border border-white/10 bg-ink-800 px-4 py-3 text-sm text-white outline-none placeholder:text-slate-500 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/30">

            <label for="req-message" class="mb-1.5 mt-4 block text-sm font-medium text-slate-300">{{ __('Messaggio') }} <span class="text-slate-500">{{ __('(facoltativo)') }}</span></label>
            <textarea id="req-message" x-model="message" rows="3" maxlength="1000" placeholder="{{ __('Es. Carica CU, spese mediche e 730 dell\'anno scorso. Grazie!') }}"
                      class="w-full rounded-xl border border-white/10 bg-ink-800 px-4 py-3 text-sm text-white outline-none placeholder:text-slate-500 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/30"></textarea>

            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="req-name" class="mb-1.5 block text-sm font-medium text-slate-300">{{ __('Il tuo nome') }} <span class="text-slate-500">{{ __('(facoltativo)') }}</span></label>
                    <input id="req-name" x-model="name" maxlength="80" placeholder="{{ __('Es. Studio Rossi') }}"
                           class="w-full rounded-xl border border-white/10 bg-ink-800 px-4 py-3 text-sm text-white outline-none placeholder:text-slate-500 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/30">
                </div>
                <div>
                    <label for="req-expiry" class="mb-1.5 block text-sm font-medium text-slate-300">{{ __('Accetta file per') }}</label>
                    <select id="req-expiry" x-model.number="expiryDays" class="w-full appearance-none rounded-xl border border-white/10 bg-ink-800 px-4 py-3 text-sm text-white outline-none focus:border-indigo-500">
                        <template x-for="d in cfg.expiryOptions" :key="d">
                            <option :value="d" :selected="d === expiryDays" x-text="daysLabel(d)"></option>
                        </template>
                    </select>
                </div>
            </div>

            <p class="mt-4 text-xs text-slate-500">
                {{ __('Ogni file ricevuto resta disponibile per :days giorni dal caricamento, poi si cancella da solo.', ['days' => $config['fileExpiryDays']]) }}
                {{ __('Massimo :n invii per richiesta.', ['n' => $config['maxUploads']]) }}
            </p>

            <div x-ref="captcha" x-show="cfg.captchaUrl" class="mt-5 flex justify-center"></div>

            <p x-show="error" x-cloak x-text="error" role="alert" class="mt-5 rounded-xl border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300"></p>

            <button type="submit" :disabled="busy || !title.trim()"
                    class="mt-6 flex w-full items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-indigo-600 to-violet-600 px-6 py-3.5 font-semibold text-white shadow-lg shadow-violet-600/25 transition hover:from-indigo-500 hover:to-violet-500 disabled:cursor-not-allowed disabled:opacity-40">
                <span x-text="busy ? $t('Creazione…') : $t('Crea il link di richiesta')"></span>
            </button>

            <p class="mt-4 text-center text-xs leading-relaxed text-slate-500">
                {{ __('Creando una richiesta accetti i') }} <a href="{{ route('legal.terms') }}" class="text-slate-400 underline underline-offset-2 hover:text-white">{{ __('Termini di servizio') }}</a>.
                <a href="{{ route('security') }}" class="text-slate-400 underline underline-offset-2 hover:text-white">{{ __('Come funziona la cifratura') }}</a>
            </p>
        </form>

        {{-- Richiesta creata --}}
        <div x-show="created" x-cloak class="mt-10 rounded-2xl border border-white/10 bg-ink-900/80 p-6 shadow-2xl shadow-black/40 backdrop-blur">
            <div class="text-center">
                <span class="mx-auto grid h-14 w-14 place-items-center rounded-full bg-emerald-500/15 text-emerald-400 ring-8 ring-emerald-500/5">
                    <svg class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/></svg>
                </span>
                <h2 class="mt-5 text-2xl font-bold text-white">{{ __('Richiesta pronta') }}</h2>
                <p class="mt-1 text-sm text-slate-400" x-text="title"></p>
            </div>

            <div class="mt-8">
                <p class="mb-1.5 text-sm font-medium text-slate-300">{{ __('1. Link da mandare a chi deve caricare') }}</p>
                <div class="flex gap-2">
                    <input type="text" readonly :value="uploadUrl" @focus="selectAll($event)" class="min-w-0 flex-1 rounded-xl border border-white/10 bg-ink-800 px-4 py-3 font-mono text-sm text-cyan-300 outline-none">
                    <button type="button" @click="copy(uploadUrl, 'up')" class="shrink-0 rounded-xl bg-gradient-to-r from-indigo-600 to-violet-600 px-4 py-3 text-sm font-semibold text-white" x-text="copied === 'up' ? $t('Copiato!') : $t('Copia')"></button>
                </div>
                <p data-whole-link class="mt-3 text-sm text-slate-200">{!! __('Manda il link intero, compresa la parte dopo :hash. Senza quella parte non si possono caricare i file.', ['hash' => '<code class="text-cyan-300">#</code>']) !!}</p>
                <div class="mt-3 flex items-center gap-4">
                    <img :src="qr" alt="{{ __('QR code del link di richiesta') }}" class="h-24 w-24 rounded-lg bg-white p-1" x-show="qr">
                    <button type="button" @click="share()" class="rounded-xl border border-white/10 px-4 py-2 text-sm font-semibold text-slate-200 hover:bg-white/5">{{ __('Condividi…') }}</button>
                </div>
            </div>

            <div class="mt-8 rounded-xl border border-amber-500/30 bg-amber-500/10 p-4">
                <p class="text-sm font-semibold text-amber-200">{{ __('2. La tua casella privata: salvala adesso') }}</p>
                <p class="mt-1 text-xs text-amber-100/80">
                    {{ __('Qui vedrai e scaricherai i file ricevuti. Contiene la tua chiave privata: non mandarla a nessuno. Se la perdi, nessuno (nemmeno noi) potrà aprire i file. La salviamo anche in questo browser.') }}
                </p>
                <div class="mt-3 flex gap-2">
                    <input type="text" readonly :value="inboxUrl" @focus="selectAll($event)" class="min-w-0 flex-1 rounded-xl border border-white/10 bg-ink-800 px-3 py-2 font-mono text-xs text-amber-200 outline-none">
                    <button type="button" @click="copy(inboxUrl, 'in')" class="shrink-0 rounded-xl border border-amber-400/40 px-3 py-2 text-sm font-semibold text-amber-200 hover:bg-amber-500/10" x-text="copied === 'in' ? $t('Copiato!') : $t('Copia')"></button>
                </div>
                <a :href="inboxUrl" class="mt-3 inline-flex rounded-xl bg-amber-400 px-4 py-2 text-sm font-semibold text-ink-950 hover:bg-amber-300">{{ __('Apri la casella') }}</a>
            </div>

            <button type="button" @click="reset()" class="mt-6 w-full rounded-xl border border-white/10 px-4 py-3 text-sm font-semibold text-slate-300 hover:bg-white/5">{{ __('Crea un\'altra richiesta') }}</button>
        </div>

        {{-- Le tue richieste (solo in questo browser) --}}
        <div x-show="mine.length" x-cloak class="mt-8 rounded-2xl border border-white/10 bg-ink-900/60 p-5">
            <h2 class="text-sm font-semibold text-white">{{ __('Le tue richieste') }}</h2>
            <p class="mt-1 text-xs text-slate-500">{{ __('Salvate solo in questo browser.') }}
                <button type="button" @click="clearMine()" class="text-xs text-slate-400 hover:text-white">{{ __('Cancella storico') }}</button></p>
            <ul class="mt-3 space-y-2">
                <template x-for="r in mine" :key="r.uuid">
                    <li class="flex items-center gap-3 rounded-xl border border-white/5 bg-white/[0.02] p-3">
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium text-white" x-text="r.title"></p>
                            <p class="text-xs text-slate-500" x-text="acceptsUntil(r)"></p>
                        </div>
                        <a :href="r.inboxUrl" class="shrink-0 rounded-lg border border-white/10 px-2.5 py-1.5 text-xs text-slate-200 hover:bg-white/5">{{ __('Casella') }}</a>
                        <button type="button" @click="forget(r)" class="shrink-0 text-xs text-slate-500 hover:text-rose-300">{{ __('Togli') }}</button>
                    </li>
                </template>
            </ul>
        </div>
    </section>

    @push('head-scripts')
        @if ($config['captchaUrl'])
            <script defer src="{{ asset('js/captcha.js') }}?v={{ filemtime(public_path('js/captcha.js')) }}"></script>
        @endif
        <script defer src="{{ asset('js/filedrop-crypto.js') }}?v={{ filemtime(public_path('js/filedrop-crypto.js')) }}"></script>
        <script defer src="{{ asset('js/picker.js') }}?v={{ filemtime(public_path('js/picker.js')) }}"></script>
        <script defer src="{{ asset('js/history.js') }}?v={{ filemtime(public_path('js/history.js')) }}"></script>
    @endpush

    @push('scripts')
    <script>
        window.FILEDROP_REQUEST = @js($config);

        document.addEventListener('alpine:init', () => {
            const t = window.FlashSendI18n.t;

            Alpine.data('createRequest', (cfg = window.FILEDROP_REQUEST) => ({
                cfg,
                title: '',
                message: '',
                name: '',
                expiryDays: cfg.defaultExpiry,
                busy: false,
                error: null,
                created: false,
                uploadUrl: '',
                inboxUrl: '',
                qr: null,
                copied: null,
                captcha: null,
                mine: [],

                daysLabel(d) {
                    return d === 1 ? t('1 giorno') : t(':n giorni', { n: d });
                },
                acceptsUntil(r) {
                    return t('Accetta file fino al :date', { date: this.formatDate(r.expires_at) });
                },
                selectAll(e) {
                    e.target.select();
                },

                init() {
                    this.captcha = window.FlashSendCaptcha(this.$refs.captcha, this.cfg.captchaUrl, 'request');
                    this.mine = window.FlashSendHistory.requests();
                },

                async create() {
                    const C = window.FileDropCrypto;
                    if (!window.isSecureContext || !window.crypto?.subtle) { this.error = t('La cifratura richiede HTTPS (o localhost).'); return; }
                    if (this.captcha.enabled && !this.captcha.token()) { this.error = t('Attendi la verifica anti-bot qui sopra, poi riprova.'); return; }
                    this.busy = true;
                    this.error = null;
                    try {
                        const pair = await C.generateRequestKeyPair();
                        const metaKey = await C.generateKey();
                        const k = await C.exportKey(metaKey);
                        const encryptedMeta = await C.encryptMeta(metaKey, {
                            title: this.title.trim(),
                            message: this.message.trim() || null,
                            name: this.name.trim() || null,
                        });
                        const res = await fetch(this.cfg.endpoint, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                            body: JSON.stringify({ encrypted_meta: encryptedMeta, expiry_days: this.expiryDays, cf_turnstile_response: this.captcha.token() }),
                        });
                        const data = await res.json().catch(() => ({}));
                        if (!res.ok) {
                            if (res.status === 429) throw new Error(t('Troppe richieste create, riprova più tardi.'));
                            const first = data.errors ? Object.values(data.errors)[0]?.[0] : null;
                            throw new Error(first || data.message || t('Errore del server (HTTP :status).', { status: res.status }));
                        }
                        // Le chiavi restano dopo il #: il browser non le invia mai al server.
                        this.uploadUrl = `${data.upload_url}#k=${k}&pk=${pair.publicKey}`;
                        this.inboxUrl = `${data.inbox_url}#k=${k}&pk=${pair.publicKey}&sk=${pair.privateKey}&t=${encodeURIComponent(data.owner_token)}`;
                        this.qr = this.makeQr(this.uploadUrl);
                        window.FlashSendHistory.addRequest({ uuid: data.uuid, title: this.title.trim(), inboxUrl: this.inboxUrl, uploadUrl: this.uploadUrl, expires_at: data.expires_at });
                        this.mine = window.FlashSendHistory.requests();
                        this.created = true;
                    } catch (e) {
                        this.error = e.message || t('Si è verificato un errore imprevisto.');
                    } finally {
                        this.busy = false;
                        this.captcha.reset();
                    }
                },

                async copy(text, id) {
                    try { await navigator.clipboard.writeText(text); } catch (_) { window.prompt(t('Copia il link:'), text); }
                    this.copied = id;
                    setTimeout(() => { if (this.copied === id) this.copied = null; }, 2000);
                },

                async share() {
                    const data = { title: this.title, text: t('Caricami qui i file per: :title', { title: this.title }), url: this.uploadUrl };
                    if (navigator.share) { try { await navigator.share(data); } catch (_) {} return; }
                    window.location.href = `mailto:?subject=${encodeURIComponent(data.title)}&body=${encodeURIComponent(data.text + '\n' + data.url)}`;
                },

                forget(r) {
                    if (!window.confirm(t("Togliere questa richiesta dall'elenco? Se non hai salvato il link della casella, non potrai più aprire i file ricevuti."))) return;
                    window.FlashSendHistory.removeRequest(r.uuid);
                    this.mine = window.FlashSendHistory.requests();
                },

                clearMine() {
                    if (!window.confirm(t('Cancellare da questo browser tutte le tue richieste? Se non hai salvato i link delle caselle, non potrai più aprire i file ricevuti.'))) return;
                    window.FlashSendHistory.clearRequests();
                    this.mine = [];
                },

                reset() {
                    Object.assign(this, { created: false, title: '', message: '', uploadUrl: '', inboxUrl: '', qr: null, error: null });
                },

                makeQr(text) {
                    const qr = window.qrcode(0, 'L');
                    qr.addData(text);
                    qr.make();
                    return qr.createDataURL(4, 2);
                },

                formatDate(iso) {
                    return window.FlashSendI18n.date(iso);
                },
            }));
        });
    </script>
    @endpush
</x-layout>

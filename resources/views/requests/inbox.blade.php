{{--
    Casella privata del richiedente (/r/{uuid}/casella#k=…&pk=…&sk=…&t=…).

    - t  = token della casella: autorizza l'elenco dei file (inviato solo nel corpo delle richieste API);
    - sk = chiave privata: apre la chiave di ogni file ricevuto (mai inviata);
    - k  = chiave del titolo; pk = chiave pubblica, per ricostruire il link da mandare ai clienti.
--}}
@php
    /** @var \App\Models\FileRequest $fileRequest */
    $config = [
        'encryptedMeta' => $fileRequest->encrypted_meta,
        'uploadBase' => route('requests.show', $fileRequest),
        'inboxEndpoint' => route('api.requests.inbox', $fileRequest),
        'closeEndpoint' => route('api.requests.close', $fileRequest),
        'brand' => config('filedrop.brand'),
    ];
@endphp

<x-layout :title="__('Casella')">
    <x-slot:nav>
        <a href="{{ route(app()->getLocale() === 'it' ? 'requests.create' : 'requests.create.en') }}" class="rounded-xl border border-white/10 px-3 py-1.5 text-xs font-medium text-slate-300 transition hover:bg-white/5 hover:text-white">{{ __('Nuova richiesta') }}</a>
    </x-slot:nav>

    <section class="mx-auto w-full max-w-2xl flex-1 px-4 py-12 sm:py-16" x-data="inbox">
        <template x-if="state === 'nokey'">
            <p role="alert" class="rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-200">
                {{ __('Link della casella incompleto o non valido. Usa il link completo che hai salvato quando hai creato la richiesta.') }}
            </p>
        </template>

        <div x-show="state === 'ready'" x-cloak>
            <p class="text-xs uppercase tracking-wider text-slate-500">{{ __('La tua casella') }}</p>
            <h1 class="mt-1 text-2xl font-extrabold tracking-tight text-white sm:text-3xl" x-text="req && req.title"></h1>
            <p class="mt-2 text-sm text-slate-400">
                <span x-text="statusLabel()"></span>
                · <span x-text="countLabel()"></span>
            </p>

            <div class="mt-6 rounded-xl border border-white/10 bg-ink-900/80 p-4" x-show="info.open">
                <p class="text-sm font-medium text-slate-300">{{ __('Link da mandare a chi deve caricare') }}</p>
                <div class="mt-2 flex gap-2">
                    <input type="text" readonly :value="uploadUrl" @focus="selectAll($event)" class="min-w-0 flex-1 rounded-xl border border-white/10 bg-ink-800 px-3 py-2 font-mono text-xs text-cyan-300 outline-none">
                    <button type="button" @click="copy(uploadUrl)" class="shrink-0 rounded-xl bg-gradient-to-r from-indigo-600 to-violet-600 px-3 py-2 text-sm font-semibold text-white" x-text="copied ? $t('Copiato!') : $t('Copia')"></button>
                </div>
            </div>

            <div class="mt-8 flex items-center justify-between">
                <h2 class="text-lg font-bold text-white">{{ __('File ricevuti') }}</h2>
                <button type="button" @click="load()" class="text-xs text-slate-400 hover:text-white" x-text="loading ? $t('Aggiorno…') : $t('Aggiorna')"></button>
            </div>

            <p x-show="error" x-text="error" role="alert" class="mt-3 rounded-xl border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300"></p>

            <p x-show="!files.length && !loading" class="mt-4 rounded-xl border border-dashed border-white/10 p-6 text-center text-sm text-slate-400">
                {{ __('Ancora nessun file. Questa pagina si aggiorna da sola ogni 30 secondi.') }}
            </p>

            <ul class="mt-4 space-y-3">
                <template x-for="f in files" :key="f.uuid">
                    <li class="rounded-xl border border-white/10 bg-ink-900/80 p-4">
                        <div class="flex items-start gap-3">
                            <div class="min-w-0 flex-1">
                                <p class="truncate font-semibold text-white" x-text="f.name"></p>
                                <p class="text-xs text-slate-400">
                                    <span x-text="f.size_human"></span><span x-show="f.count > 1" x-text="countFiles(f)"></span>
                                    · <span x-text="receivedOn(f)"></span>
                                    · <span x-text="expiresOn(f)"></span>
                                </p>
                                <p class="mt-1 text-sm text-slate-300" x-show="f.from" x-text="fromLabel(f)"></p>
                                <p class="mt-1 whitespace-pre-line text-sm text-slate-400" x-show="f.note" x-text="f.note"></p>
                                <p class="mt-1 text-xs text-rose-300" x-show="f.error" x-text="f.error"></p>
                            </div>
                            <a x-show="f.link" :href="f.link" target="_blank" rel="noopener"
                               class="shrink-0 rounded-xl bg-gradient-to-r from-indigo-600 to-violet-600 px-4 py-2 text-sm font-semibold text-white">{{ __('Apri') }}</a>
                        </div>
                    </li>
                </template>
            </ul>

            <div class="mt-10 border-t border-white/5 pt-6 text-sm text-slate-400" x-show="info.open">
                <button type="button" @click="close()" class="text-rose-300 underline underline-offset-2 hover:text-rose-200">{{ __('Chiudi la richiesta') }}</button>
                — {{ __('nessuno potrà più caricare; i file già ricevuti restano fino alla loro scadenza.') }}
            </div>

            <p class="mt-6 text-xs text-slate-500">
                {{ __('I file si aprono con la chiave privata contenuta nel link di questa pagina: tienilo per te.') }}
                <a href="{{ route('security') }}" class="underline underline-offset-2 hover:text-slate-300">{{ __('Come funziona') }}</a>
            </p>
        </div>
    </section>

    @push('head-scripts')
        <script defer src="{{ asset('js/filedrop-crypto.js') }}?v={{ filemtime(public_path('js/filedrop-crypto.js')) }}"></script>
        <script defer src="{{ asset('js/bundle.js') }}?v={{ filemtime(public_path('js/bundle.js')) }}"></script>
    @endpush

    @push('scripts')
    <script>
        window.FILEDROP_INBOX = @js($config);

        document.addEventListener('alpine:init', () => {
            const t = window.FlashSendI18n.t;

            Alpine.data('inbox', (cfg = window.FILEDROP_INBOX) => ({
                cfg,
                state: 'loading',   // loading | nokey | ready
                req: null,
                keys: null,
                info: { open: false, closed: false, expires_at: null, uploads_count: 0, max_uploads: 0 },
                files: [],
                cache: {},          // uuid → dati decifrati (per non ripetere ECDH a ogni aggiornamento)
                loading: false,
                error: null,
                copied: false,
                timer: null,

                get uploadUrl() {
                    if (!this.keys) return '';
                    return `${this.cfg.uploadBase}#k=${this.keys.k}&pk=${this.keys.pk}`;
                },

                statusLabel() {
                    if (this.info.open) return t('Accetta file fino al :date', { date: this.formatDate(this.info.expires_at) });
                    return this.info.closed ? t('Chiusa: non accetta più file') : t('Non accetta più file');
                },
                countLabel() {
                    return t(':n invii ricevuti su :max', { n: this.info.uploads_count, max: this.info.max_uploads });
                },
                countFiles(f) {
                    return ' · ' + t(':n file', { n: f.count });
                },
                receivedOn(f) {
                    return t('ricevuto il :date', { date: this.formatDate(f.completed_at) });
                },
                expiresOn(f) {
                    return t('scade il :date', { date: this.formatDate(f.expires_at) });
                },
                fromLabel(f) {
                    return t('Da: :name', { name: f.from });
                },
                selectAll(e) {
                    e.target.select();
                },

                async init() {
                    const C = window.FileDropCrypto;
                    const h = C.hashParams(window.location.hash);
                    if (!h.k || !h.sk || !h.t || !h.pk) { this.state = 'nokey'; return; }
                    this.keys = h;
                    try {
                        this.req = await C.decryptMeta(await C.importKey(h.k), this.cfg.encryptedMeta);
                        document.title = `${t('Casella')}: ${this.req.title} · ${this.cfg.brand}`;
                    } catch (_) {
                        this.state = 'nokey';
                        return;
                    }
                    this.state = 'ready';
                    await this.load();
                    if (this.state === 'nokey') return;
                    this.timer = setInterval(() => { if (document.visibilityState === 'visible') this.load(); }, 30000);
                },

                async api(url) {
                    const res = await fetch(url, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                        body: JSON.stringify({ owner_token: this.keys.t }),
                    });
                    if (res.status === 404) throw Object.assign(new Error(t('Casella non trovata: il link non è valido o la richiesta è stata eliminata.')), { notFound: true });
                    if (res.status === 429) throw new Error(t('Troppe richieste, riprovo tra poco.'));
                    if (!res.ok) throw new Error(t('Errore del server (HTTP :status).', { status: res.status }));
                    return res.json();
                },

                async load() {
                    if (this.loading) return;
                    this.loading = true;
                    this.error = null;
                    try {
                        const data = await this.api(this.cfg.inboxEndpoint);
                        this.info = data;
                        const out = [];
                        for (const item of data.files) out.push({ ...item, ...(await this.open(item)) });
                        this.files = out;
                    } catch (e) {
                        if (e.notFound) { this.state = 'nokey'; clearInterval(this.timer); return; }
                        this.error = e.message;
                    } finally {
                        this.loading = false;
                    }
                },

                /** Apre la chiave del file con la chiave privata e decifra nome, mittente e nota. */
                async open(item) {
                    if (this.cache[item.uuid]) return this.cache[item.uuid];
                    const C = window.FileDropCrypto;
                    try {
                        const keyB64 = await C.unwrapKey(this.keys.sk, item.wrapped_key);
                        const meta = await C.decryptMeta(await C.importKey(keyB64), item.encrypted_meta);
                        const files = window.FileDropBundle.filesOf(meta);
                        return (this.cache[item.uuid] = {
                            name: window.FileDropBundle.cleanPath(meta.name).split('/').pop(),
                            from: meta.from || null,
                            note: meta.note || null,
                            count: files ? files.length : 1,
                            link: `${item.url}#key=${keyB64}`,
                            error: null,
                        });
                    } catch (e) {
                        return { name: t('File cifrato'), count: 1, link: null, error: e.message };
                    }
                },

                async close() {
                    if (!window.confirm(t('Chiudere la richiesta? Nessuno potrà più caricare file.'))) return;
                    try {
                        await this.api(this.cfg.closeEndpoint);
                        await this.load();
                    } catch (e) {
                        this.error = e.message;
                    }
                },

                async copy(text) {
                    try { await navigator.clipboard.writeText(text); } catch (_) { window.prompt(t('Copia il link:'), text); }
                    this.copied = true;
                    setTimeout(() => { this.copied = false; }, 2000);
                },

                formatDate(iso) {
                    return window.FlashSendI18n.date(iso);
                },
            }));
        });
    </script>
    @endpush
</x-layout>

/**
 * DropR2 — upload multipart cifrato direttamente su Cloudflare R2.
 *
 *   1. genera la chiave AES-256-GCM e cifra nome/tipo del file;
 *   2. POST /api/transfers/multipart/init        → uuid, token, chunk_size, parts_count;
 *   3. pool di N worker (default 3): per ogni parte
 *        legge il chunk (File.slice) → cifra → chiede l'URL firmato → PUT diretto su R2 → salva l'ETag;
 *      fino a 3 tentativi per parte, con backoff esponenziale e un URL nuovo a ogni tentativo;
 *   4. POST /api/transfers/{uuid}/multipart/complete con [{PartNumber, ETag}];
 *   5. in caso di errore definitivo o annullamento: POST …/multipart/abort.
 *
 * Pausa e ripresa: pause() ferma i PUT in corso, resume() chiede al server quali parti sono già su
 * R2 (POST …/multipart/resume) e carica solo le altre. Se cade la rete l'upload va in pausa da solo
 * e riprova finché non torna. Con chiave e token salvati nel browser (onSession) si riprende anche
 * dopo aver chiuso la pagina: continueFrom(), scegliendo di nuovo lo stesso file.
 *
 * Connessioni appese: una connessione può morire senza dare errore, e il PUT resterebbe in attesa per
 * sempre. watchStalls() controlla che i byte continuino a partire: conta solo il silenzio totale, non
 * la velocità, quindi una linea lenta che avanza non viene mai interrotta.
 *
 * In memoria ci sono al massimo `concurrency` chunk (≈ 3 × 50 MB in chiaro + cifrati).
 * Richiede window.FileDropCrypto (filedrop-crypto.js). Espone window.FileDropUploader.
 */
(function (root) {
    'use strict';

    // Traduzioni (public/js/i18n.js); senza i18n.js resta il testo italiano.
    const t = (key, replace) => (root.FlashSendI18n ? root.FlashSendI18n.t(key, replace) : key);

    const C = () => root.FileDropCrypto;
    const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

    class UploadCancelled extends Error {
        constructor() { super(t('Upload annullato')); this.name = 'AbortError'; }
    }

    class FatalUploadError extends Error {} // errori per cui riprovare è inutile

    const MAX_WAIT = 60_000; // attesa massima tra due tentativi quando manca la rete
    const API_TIMEOUT = 60_000;   // risposta del nostro server
    const STALL_NOTICE = 15_000;  // nessun byte da nessuna parte: la vista avvisa
    const STALL_ALL = 90_000;     // nessun byte da nessuna parte: si ricomincia da ciò che è su R2
    const STALL_PART = 180_000;   // una parte ferma mentre le altre avanzano: si riprova solo quella

    /**
     * Segnale che scatta dopo `ms` (errore TimeoutError) oppure quando scatta `cancel`, se c'è.
     * clear() va chiamata a risposta ricevuta.
     */
    function deadline(cancel, ms) {
        if (AbortSignal.timeout && (!cancel || AbortSignal.any)) {
            const timeout = AbortSignal.timeout(ms);
            return { signal: cancel ? AbortSignal.any([cancel, timeout]) : timeout, clear() {} };
        }
        // Browser meno recenti
        const c = new AbortController();
        const stop = () => c.abort(cancel.reason);
        const timer = setTimeout(() => c.abort(new DOMException('', 'TimeoutError')), ms);
        if (cancel?.aborted) stop();
        cancel?.addEventListener('abort', stop, { once: true });
        return { signal: c.signal, clear() { clearTimeout(timer); cancel?.removeEventListener('abort', stop); } };
    }

    class FileDropUploader {
        /**
         * @param {object} opts
         * @param {Blob}   opts.file   un File oppure un pacchetto (FileDropBundle.build().blob)
         * @param {object} [opts.meta] metadati da cifrare; se manca: nome, tipo e data del File
         * @param {{init:string, transfer:string}} opts.endpoints  transfer = base "/api/transfers"
         * @param {number} [opts.concurrency=3]
         * @param {number} [opts.retries=3]       tentativi per parte
         * @param {(p:object)=>void} [opts.onProgress]  phase: encrypting-meta | uploading | paused | finalizing
         * @param {(s:object)=>void} [opts.onSession]   { uuid, token, key, resumeUntil }: quanto serve a continueFrom()
         */
        constructor({ file, meta = null, endpoints, concurrency = 3, retries = 3, onProgress = () => {}, onSession = () => {} }) {
            this.file = file;
            this.meta = meta;
            this.endpoints = endpoints;
            this.concurrency = concurrency;
            this.retries = retries;
            this.onProgress = onProgress;
            this.onSession = onSession;

            this.cancelled = false;
            this.apiController = new AbortController(); // "Annulla" ferma anche le richieste al nostro server
            this.paused = false;       // pausa chiesta dall'utente (o da un limite del server)
            this.wake = null;          // sveglia chi aspetta in waitToResume()
            this.etags = new Map();    // partNumber → ETag delle parti già su R2
            this.failed = false;       // un'altra parte ha fallito definitivamente
            this.xhrs = new Map();     // XHR in corso → ultimo momento in cui ha inviato byte
            this.lastByte = 0;         // ultimo momento in cui una parte qualsiasi ha inviato byte
            this.inflight = new Map(); // partNumber → byte inviati della parte in corso
            this.sentDone = 0;         // byte delle parti completate
            this.samples = [];
            this.session = null;
        }

        /**
         * Avvia l'upload. Restituisce { result, shareUrl, uploadToken } dove shareUrl include "#key=…"
         * e uploadToken permette al mittente di leggere la ricevuta di download o eliminare il file.
         * @param {{expiryDays:number, maxDownloads:?number, password:?string, captcha:?string,
         *          request:?{uuid:string, publicKey:string}}} options
         *        captcha = token di Cloudflare Turnstile (se attivo)
         *        request = invio verso una richiesta di file: la chiave viene avvolta per il richiedente
         */
        async start({ expiryDays, maxDownloads = null, password = null, captcha = null, request = null }) {
            const crypto = C();
            const file = this.file;

            this.emit('encrypting-meta');
            const key = await crypto.generateKey();
            const keyB64 = await crypto.exportKey(key);
            const encryptedMeta = await crypto.encryptMeta(key, this.meta || {
                name: file.name,
                type: file.type || 'application/octet-stream',
                lastModified: file.lastModified,
            });
            // Richiesta di file: solo il richiedente (chiave privata) potrà aprire la chiave del file.
            const wrappedKey = request ? await crypto.wrapKeyFor(request.publicKey, keyB64) : null;

            // La chiave NON è mai nel corpo delle richieste: solo dimensione e metadati già cifrati.
            const init = await this.create({
                size_bytes: file.size,
                encrypted_meta: encryptedMeta,
                expiry_days: expiryDays,
                max_downloads: maxDownloads,
                password,
                cf_turnstile_response: captcha,
                request_uuid: request ? request.uuid : null,
                wrapped_key: wrappedKey,
                // Derivato dalla chiave (HMAC): non la rivela. Serve a contare i download solo a chi ha il link completo.
                download_token: await crypto.downloadToken(keyB64),
            });
            this.session = { uuid: init.uuid, token: init.upload_token, chunkSize: init.chunk_size, parts: init.parts_count };
            this.onSession({ uuid: init.uuid, token: init.upload_token, key: keyB64, resumeUntil: init.resume_until });

            return this.transfer(key, keyB64, false);
        }

        /**
         * Crea il transfer sul server. Con "Annulla" chi aspetta è liberato subito, ma la richiesta non si interrompe:
         * il server potrebbe aver già riservato lo spazio, e solo la risposta dice quale transfer eliminare.
         */
        async create(body) {
            if (this.cancelled) throw new UploadCancelled();
            const { signal } = this.apiController;
            const request = this.api(this.endpoints.init, body);
            const cancelled = new Promise((_, reject) => {
                signal.addEventListener('abort', () => reject(new UploadCancelled()), { once: true });
            });
            try {
                return await Promise.race([request, cancelled]);
            } catch (err) {
                if (!this.cancelled) throw err;
                request.then((init) => {
                    this.session = { uuid: init.uuid, token: init.upload_token, chunkSize: 0, parts: 0 };
                    return this.abortRemote();
                }).catch(() => {});
                throw new UploadCancelled();
            }
        }

        /**
         * Riprende un upload iniziato prima (anche in una pagina ormai chiusa).
         * `file` deve essere identico: chi chiama lo controlla (FileDropBundle.fingerprint).
         * @param {{uuid:string, token:string, key:string}} saved
         */
        async continueFrom({ uuid, token, key: keyB64 }) {
            const key = await C().importKey(keyB64);
            this.session = { uuid, token, chunkSize: 0, parts: 0 };

            return this.transfer(key, keyB64, true);
        }

        /** Carica le parti mancanti e chiude il multipart, aspettando a ogni pausa. */
        async transfer(key, keyB64, sync) {
            let failures = 0;

            for (;;) {
                const before = this.etags.size;
                try {
                    if (this.cancelled) throw new UploadCancelled();
                    const ready = sync ? await this.sync() : null;
                    if (ready) return this.finished(ready, keyB64);
                    if (!sync) this.restartClock();
                    sync = true; // dai prossimi giri si riparte sempre da quello che c'è su R2

                    await this.runPool(key);
                    if (this.cancelled) throw new UploadCancelled();

                    this.emit('finalizing');
                    const parts = [...this.etags].sort((a, b) => a[0] - b[0]).map(([PartNumber, ETag]) => ({ PartNumber, ETag }));

                    return this.finished(await this.api(this.url('complete'), { upload_token: this.session.token, parts }), keyB64);
                } catch (err) {
                    this.abortInflight();
                    if (this.cancelled || (err instanceof FatalUploadError && !err.recoverable)) {
                        await this.abortRemote();
                        throw this.cancelled ? new UploadCancelled() : err;
                    }
                    if (err.code === 'upload_parked') continue; // pausa lunga: basta un altro sync()
                    if (err instanceof UploadCancelled && !this.paused) continue; // "Riprendi" premuto subito dopo "Pausa"

                    failures = this.etags.size > before ? 1 : failures + 1;
                    // Limite raggiunto: riprovare subito è inutile, decide l'utente quando.
                    if (err.recoverable) this.paused = true;
                    await this.waitToResume(failures, this.paused && !err.recoverable ? null : err.message);
                }
            }
        }

        finished(result, keyB64) {
            return { result, shareUrl: `${result.share_url}#key=${keyB64}`, uploadToken: this.session.token };
        }

        /** Chiede al server quali parti sono già su R2. Restituisce il risultato se l'upload era già completo. */
        async sync() {
            const s = this.session;
            let state;
            try {
                state = await this.api(this.url('resume'), { upload_token: s.token });
            } catch (err) {
                // Limite del sito o dell'IP: l'upload resta dov'è, si potrà riprendere più tardi.
                if (err instanceof FatalUploadError && [422, 429].includes(err.status)) err.recoverable = true;
                else if (err.status === 404 || err.status === 409) err.message = t('Questo invio non si può più riprendere: è scaduto o è stato annullato.');
                throw err;
            }
            if (state.completed) return state.result;
            if (state.size_bytes !== this.file.size) throw new FatalUploadError(t('Il file non è lo stesso di prima.'));

            s.chunkSize = state.chunk_size;
            s.parts = state.parts_count;
            this.etags = new Map(state.parts.map((p) => [p.PartNumber, p.ETag]));
            this.sentDone = state.parts.reduce((sum, p) => sum + p.Size, 0);
            this.restartClock();

            return null;
        }

        /** Velocità e tempo rimanente ripartono da qui: il tempo in pausa non conta. */
        restartClock() {
            this.failed = false;
            this.inflight.clear();
            this.totalBytes = C().encryptedSize(this.file.size, this.session.chunkSize);
            this.samples = [{ t: performance.now(), sent: this.sentDone }];
            this.tick();
        }

        /* ---------------- pausa ---------------- */

        /** Tasto "Pausa": le parti a metà si ricaricano alla ripresa, quelle complete no. */
        pause() {
            if (this.paused || this.cancelled) return;
            this.paused = true;
            this.abortInflight();
            this.emit('paused', { reason: 'user', message: null });
            this.wake?.();
        }

        /** Tasto "Riprendi" (anche per non aspettare il prossimo tentativo automatico). */
        resume() {
            this.paused = false;
            this.wake?.();
        }

        /** Aspetta "Riprendi"; se il problema è la rete riprova anche da solo, sempre più di rado. */
        async waitToResume(failures, message) {
            let deadline = this.paused ? Infinity : Date.now() + Math.min(MAX_WAIT, 2000 * 2 ** failures);
            const woken = () => new Promise((resolve) => {
                const timer = deadline === Infinity ? null : setTimeout(resolve, Math.max(0, deadline - Date.now()));
                this.wake = () => { clearTimeout(timer); resolve('wake'); };
            });
            const online = () => { if (!this.paused) this.wake?.(); };
            root.addEventListener('online', online);
            try {
                do {
                    this.emit('paused', { reason: this.paused ? (message ? 'limit' : 'user') : 'network', message });
                    await woken();
                    if (this.paused) { deadline = Infinity; message = null; }
                } while (this.paused && !this.cancelled);
            } finally {
                root.removeEventListener('online', online);
                this.wake = null;
            }
        }

        /** Tasto "Annulla". */
        async cancel() {
            if (this.cancelled) return;
            this.cancelled = true;
            this.apiController.abort();
            this.abortInflight();
            this.wake?.();
        }

        /* ---------------- pool di upload ---------------- */

        async runPool(key) {
            const { parts } = this.session;
            const missing = Array.from({ length: parts }, (_, i) => i + 1).filter((n) => !this.etags.has(n));
            let failure = null;

            const stopWatch = this.watchStalls((err) => {
                failure = failure || err;
                this.failed = true;
                this.abortInflight();
            });

            const worker = async () => {
                while (!failure && !this.stopped() && missing.length) {
                    const partNumber = missing.shift();
                    try {
                        this.etags.set(partNumber, await this.uploadPart(key, partNumber));
                        this.tick();
                    } catch (err) {
                        failure = failure || err;
                        this.failed = true;
                        this.abortInflight(); // ferma subito anche gli altri worker
                    }
                }
            };

            try {
                await Promise.all(Array.from({ length: Math.min(this.concurrency, missing.length) }, worker));
            } finally {
                stopWatch();
            }
            if (failure) throw failure;
            if (this.stopped()) throw new UploadCancelled();
        }

        /** Sorveglia i PUT in corso. onDead(err) se tacciono tutti; se tace una parte sola, riprova quella. */
        watchStalls(onDead) {
            this.lastByte = Date.now();
            const timer = setInterval(() => {
                const now = Date.now();
                // Senza PUT in corso si sta leggendo, cifrando o chiedendo un URL: non è la rete verso R2.
                if (!this.xhrs.size) { this.lastByte = now; return; }
                if (this.stopped()) return;
                if (now - this.lastByte > STALL_ALL) return onDead(new Error(t('La connessione non risponde.')));
                for (const [xhr, last] of this.xhrs) if (now - last > STALL_PART) xhr.giveUp();
                if (now - this.lastByte > STALL_NOTICE) this.tick(true); // velocità a zero e avviso
            }, 5000);

            return () => clearInterval(timer);
        }

        stopped() {
            return this.cancelled || this.paused || this.failed;
        }

        async uploadPart(key, partNumber) {
            const crypto = C();
            const { chunkSize, parts } = this.session;
            const start = (partNumber - 1) * chunkSize;
            const end = Math.min(start + chunkSize, this.file.size);

            // Lettura + cifratura una volta sola; i tentativi ripetono solo il PUT.
            let plain;
            try {
                plain = await this.file.slice(start, end).arrayBuffer();
            } catch (_) {
                throw new FatalUploadError(t('Il file non si può più leggere: è stato spostato, modificato o eliminato durante l\'invio.'));
            }
            if (this.stopped()) throw new UploadCancelled();
            const encrypted = await crypto.encryptChunk(key, plain, partNumber - 1, partNumber === parts);

            for (let attempt = 1; ; attempt++) {
                if (this.stopped()) throw new UploadCancelled();
                try {
                    const { url } = await this.api(this.url('presign-part'), { upload_token: this.session.token, part_number: partNumber });
                    if (this.stopped()) throw new UploadCancelled();
                    const etag = await this.put(url, encrypted, partNumber);
                    this.inflight.delete(partNumber);
                    this.sentDone += encrypted.length;
                    return etag;
                } catch (err) {
                    this.inflight.delete(partNumber);
                    this.tick();
                    if (this.stopped() || err instanceof UploadCancelled) throw new UploadCancelled();
                    if (err.code === 'upload_parked') throw err;
                    if (err instanceof FatalUploadError || attempt >= this.retries) {
                        throw new (err instanceof FatalUploadError ? FatalUploadError : Error)(t('Parte :n/:total', { n: partNumber, total: parts }) + ': ' + err.message);
                    }
                    await sleep(1000 * 2 ** (attempt - 1)); // 1 s, 2 s, …
                }
            }
        }

        /** PUT di una parte con XHR (l'unico che espone il progresso dell'upload). */
        put(url, body, partNumber) {
            return new Promise((resolve, reject) => {
                const xhr = new XMLHttpRequest();
                const alive = () => { this.lastByte = Date.now(); this.xhrs.set(xhr, this.lastByte); };
                let gaveUp = false;
                xhr.giveUp = () => { gaveUp = true; xhr.abort(); };
                alive();
                const done = () => this.xhrs.delete(xhr);

                xhr.open('PUT', url, true);
                xhr.upload.onprogress = (e) => {
                    alive();
                    this.inflight.set(partNumber, e.loaded);
                    this.tick();
                };
                xhr.onload = () => {
                    this.lastByte = Date.now();
                    done();
                    if (xhr.status < 200 || xhr.status >= 300) {
                        // Anche 403 si riprova: con un URL nuovo (potrebbe essere scaduto).
                        return reject(new Error(t('R2 ha risposto HTTP :status', { status: xhr.status })));
                    }
                    const etag = xhr.getResponseHeader('ETag');
                    if (!etag) {
                        // Il PUT è riuscito ma il browser non può leggere l'ETag: manca "ExposeHeaders": ["ETag"] nella CORS.
                        return reject(new FatalUploadError(t('ETag non leggibile: aggiungi "ETag" a ExposeHeaders nella CORS policy del bucket R2.')));
                    }
                    resolve(etag);
                };
                xhr.onerror = () => { done(); reject(new Error(t('errore di rete (connessione o CORS del bucket R2)'))); };
                xhr.onabort = () => { done(); reject(gaveUp ? new Error(t('La connessione non risponde.')) : new UploadCancelled()); };
                xhr.send(body);
            });
        }

        abortInflight() {
            for (const xhr of [...this.xhrs.keys()]) xhr.abort();
            this.xhrs.clear();
        }

        async abortRemote() {
            if (!this.session) return;
            try {
                await this.api(this.url('abort'), { upload_token: this.session.token });
            } catch (_) { /* best effort: ci pensa app:prune-transfers */ }
            this.session = null;
        }

        /* ---------------- progresso ---------------- */

        /** @param {boolean} [stalled] nessun byte inviato da un po': la connessione non risponde */
        tick(stalled = false) {
            if (this.stopped()) return; // la vista mostra già la pausa
            const now = performance.now();
            let sent = this.sentDone;
            for (const v of this.inflight.values()) sent += v;

            this.samples.push({ t: now, sent });
            while (this.samples.length > 2 && now - this.samples[0].t > 3000) this.samples.shift(); // finestra 3 s

            const first = this.samples[0];
            const dt = (now - first.t) / 1000;
            const speed = dt > 0.25 ? Math.max(0, (sent - first.sent) / dt) : 0;
            this.emit('uploading', {
                sent,
                total: this.totalBytes,
                percent: Math.min(100, (sent / this.totalBytes) * 100),
                speed,
                eta: speed > 0 ? (this.totalBytes - sent) / speed : null,
                stalled,
            });
        }

        emit(phase, data = {}) {
            const s = this.session;
            this.onProgress({ phase, partsTotal: s ? s.parts : 0, partsDone: this.etags.size, ...data });
        }

        /* ---------------- HTTP ---------------- */

        url(action) {
            return `${this.endpoints.transfer}/${this.session.uuid}/multipart/${action}`;
        }

        async api(url, body) {
            // "Annulla" non interrompe la creazione (vedi create), la chiusura e l'annullamento stesso.
            const stoppable = url !== this.endpoints.init && !/\/(complete|abort)$/.test(url);
            // La chiusura non ha nemmeno un tempo massimo: può richiedere tempo e a metà non va ripetuta.
            const limit = url.endsWith('/complete') ? null : deadline(stoppable ? this.apiController.signal : null, API_TIMEOUT);
            let res;
            let data;
            try {
                res = await fetch(url, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                    body: JSON.stringify(body),
                    signal: limit?.signal,
                });
                if (res.status === 204) return null;
                data = await res.json().catch((err) => {
                    if (limit?.signal.aborted) throw err; // interrotta a metà risposta
                    return {};
                });
            } catch (err) {
                if (stoppable && this.cancelled) throw new UploadCancelled();
                // Il testo dell'errore del browser è tecnico e in inglese.
                throw err?.name === 'TimeoutError' ? new Error(t('Il server non risponde. Riprova.')) : err;
            } finally {
                limit?.clear();
            }
            if (!res.ok) {
                const first = data.errors ? Object.values(data.errors)[0]?.[0] : null;
                // Il tetto di traffico del sito arriva come 429 con code "traffic_limit".
                if (res.status === 429 && !data.code) throw new Error(t('Troppe richieste, riprova tra poco.'));
                const err = new Error(first || data.message || t('Errore del server (HTTP :status).', { status: res.status }));
                if (res.status >= 400 && res.status < 500 && res.status !== 408) {
                    // Upload in pausa da troppo: transfer() chiede di nuovo al server e continua.
                    const Kind = data.code === 'upload_parked' ? Error : FatalUploadError;
                    throw Object.assign(new Kind(err.message), { code: data.code || null, status: res.status });
                }
                throw err;
            }
            return data;
        }
    }

    FileDropUploader.UploadCancelled = UploadCancelled;
    root.FileDropUploader = FileDropUploader;
})(window);

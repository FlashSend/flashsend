/**
 * FlashSend — download e decifratura lato client.
 *
 *   1. (file grandi) apre subito il "Salva con nome" (File System Access API),
 *      finché il click dell'utente è ancora "fresco";
 *   2. POST /t/{uuid}/download (password + CSRF) → URL GET firmato di R2 (conta un download);
 *   3. fetch in streaming del file cifrato → TransformStream di decifratura
 *      chunk per chunk → disco, oppure memoria (per l'anteprima e i file piccoli).
 *
 * Pausa e ripresa: chiudere la connessione non tocca il resto della catena. source() è un flusso
 * unico di byte cifrati che, dopo una pausa o una caduta della rete, chiede a R2 i byte da dove era
 * arrivato (Range) e continua. Se l'URL firmato è scaduto ne chiede uno nuovo con il biglietto
 * ricevuto al punto 2: niente password e nessun altro download contato. Vale finché la pagina è aperta.
 * Lo stesso vale se la connessione resta appesa: conta il silenzio totale, mai la velocità.
 *
 * Pacchetti di più file: il flusso decifrato diventa uno ZIP creato nel browser
 * (FileDropBundle.zipFromStream), oppure resta in memoria per vedere i file uno per uno.
 *
 * La chiave arriva dal frammento "#key=…" e non lascia mai il browser.
 * Richiede window.FileDropCrypto e window.FileDropBundle. Espone window.FileDropDownloader.
 */
(function (root) {
    'use strict';

    // Traduzioni (public/js/i18n.js); senza i18n.js resta il testo italiano.
    const t = (key, replace) => (root.FlashSendI18n ? root.FlashSendI18n.t(key, replace) : key);

    const ONE_GB = 1024 ** 3;
    const MAX_WAIT = 30_000; // attesa massima tra due tentativi quando manca la rete
    const STALL = 60_000;    // nemmeno un byte per tutto questo tempo: connessione morta senza errore

    class FatalDownloadError extends Error {} // errori per cui riprovare è inutile

    class FileDropDownloader {
        /**
         * @param {object} o
         * @param {CryptoKey} o.key
         * @param {{name:string, type:string}} o.meta  metadati già decifrati
         * @param {?Array} o.files       file del pacchetto (FileDropBundle.filesOf), null per un file singolo
         * @param {number} o.size        dimensione in chiaro
         * @param {number} o.chunkSize   dimensione chunk in chiaro
         * @param {string} o.endpoint    POST /t/{uuid}/download
         * @param {string} o.csrf
         * @param {?string} o.downloadToken  derivato dalla chiave (FileDropCrypto.downloadToken)
         * @param {string} o.resumeEndpoint  POST /api/transfers/{uuid}/download/resume
         * @param {(p:object)=>void} [o.onProgress]
         * @param {(s:'running'|'paused'|'waiting', message?:string)=>void} [o.onState]  waiting = manca la rete, riprova da solo;
         *        message = perché si è fermato da solo (limite del sito)
         */
        constructor({ key, meta, files = null, size, chunkSize, endpoint, resumeEndpoint, csrf, downloadToken = null, onProgress = () => {}, onState = () => {} }) {
            Object.assign(this, { key, meta, files, size, chunkSize, endpoint, resumeEndpoint, csrf, downloadToken, onProgress, onState });
            this.controller = new AbortController(); // annulla tutto
            this.connection = null;                  // solo la connessione in corso: la pausa ferma questa
            this.paused = false;
            this.wake = null;
        }

        /**
         * Da chiamare direttamente nel gestore del click.
         * @param {?string} password
         * @param {{mode?: 'save'|'memory'}} [opts]
         *   save   → salva il file (o lo ZIP del pacchetto); su disco se è grande e il browser lo permette
         *   memory → restituisce { blob } decifrato, senza salvarlo (anteprima)
         */
        async start(password, { mode = 'save' } = {}) {
            const B = root.FileDropBundle;
            const useDisk = mode === 'save' && this.size > ONE_GB && typeof root.showSaveFilePicker === 'function';

            // 1) Destinazione. Il picker va aperto PRIMA di qualsiasi await di rete.
            let writable = null;
            if (useDisk) {
                const handle = await root.showSaveFilePicker({ suggestedName: this.meta.name }).catch((err) => {
                    // Finestra chiusa senza scegliere: non è partito nulla, quindi non è un errore da mostrare.
                    if (err?.name === 'AbortError') err.pickerCancelled = true;
                    throw err;
                });
                writable = await handle.createWritable();
            }

            try {
                let plain = await this.open(password);

                if (mode === 'memory') {
                    return { blob: await this.collect(plain, 'application/octet-stream') };
                }

                if (this.files) plain = B.zipFromStream(plain, this.files);

                if (writable) {
                    // pipeTo chiude il file alla fine e lo annulla in caso di errore.
                    await plain.pipeTo(writable, { signal: this.controller.signal });
                    writable = null;
                    return { savedToDisk: true };
                }

                // Fallback: Blob (Chrome/Firefox lo appoggiano su disco oltre una certa soglia).
                const type = this.files ? 'application/zip' : B.safeType(this.meta.type);
                B.save(await this.collect(plain, type), this.meta.name);
                return { savedToDisk: false };
            } catch (err) {
                // Errore prima dello streaming (es. password errata): il file vuoto creato dal picker va eliminato.
                if (writable) { try { await writable.abort(); } catch (_) {} }
                throw err;
            }
        }

        /** Autorizza il download (password, limite) e apre il flusso decifrato da R2. */
        async open(password) {
            const C = root.FileDropCrypto;
            const res = await fetch(this.endpoint, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': this.csrf },
                body: JSON.stringify({ password: password || null, download_token: this.downloadToken }),
                signal: this.controller.signal,
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                if (res.status === 419) throw new Error(t('Pagina scaduta: ricaricala e riprova.'));
                if (res.status === 429 && !data.message) throw new Error(t('Troppi tentativi, riprova tra un minuto.'));
                const first = data.errors ? Object.values(data.errors)[0]?.[0] : null;
                throw Object.assign(new Error(first || data.message || t('Errore HTTP :status', { status: res.status })), { field: data.errors ? Object.keys(data.errors)[0] : null });
            }

            return this.source(data)
                .pipeThrough(C.createDecryptStream(this.key, { size: this.size, chunkSize: this.chunkSize }));
        }

        /** Il file cifrato come flusso unico, anche se arriva da più connessioni. */
        source({ url, expires_in: expiresIn, resume_ticket: ticket }) {
            const total = root.FileDropCrypto.encryptedSize(this.size, this.chunkSize);
            let link = { url, until: Date.now() + (expiresIn - 30) * 1000 };
            let received = 0;
            let reader = null;
            let failures = 0;
            let samples = [];

            const connect = async () => {
                this.connection = new AbortController();
                const { signal } = this.connection;
                if (Date.now() > link.until) link = await this.renew(ticket, signal);

                // "bytes=N-" per quasi tutti i browser è un header semplice, senza preflight; per gli altri la CORS del bucket ammette Range.
                const res = await fetch(link.url, { signal, headers: received ? { Range: `bytes=${received}-` } : {} });
                if (res.status !== (received ? 206 : 200) || !res.body) {
                    link.until = 0; // il prossimo tentativo usa un URL nuovo
                    const message = t('R2 ha risposto HTTP :status. Riprova.', { status: res.status });
                    throw res.status < 500 && failures >= 2 ? new FatalDownloadError(message) : new Error(message);
                }
                samples = [{ at: performance.now(), received }];
                this.onState('running');
                reader = res.body.getReader();
            };

            const progress = () => {
                const now = performance.now();
                samples.push({ at: now, received });
                while (samples.length > 2 && now - samples[0].at > 3000) samples.shift(); // finestra 3 s
                const secs = (now - samples[0].at) / 1000;
                const speed = secs > 0.25 ? (received - samples[0].received) / secs : 0;
                this.onProgress({
                    percent: Math.min(100, (received / total) * 100),
                    speed,
                    eta: speed > 0 ? (total - received) / speed : null,
                });
            };

            return new ReadableStream({
                pull: async (ctrl) => {
                    for (;;) {
                        if (this.controller.signal.aborted) throw this.controller.signal.reason;
                        if (this.paused) { await this.waitToResume(Infinity); continue; }
                        // Tutto ricevuto: chiedere altro (connessione caduta proprio alla fine) darebbe HTTP 416.
                        if (received >= total) { this.connection?.abort(); ctrl.close(); return; }
                        let stalled = false;
                        let watchdog = null;
                        try {
                            // Copre solo l'attesa della rete: un disco lento non fa scattare nulla.
                            watchdog = setTimeout(() => { stalled = true; this.connection.abort(); }, STALL);
                            if (!reader) await connect();
                            const { value, done } = await reader.read();
                            if (done && received < total) throw new Error(t('Connessione interrotta.'));
                            if (done) { ctrl.close(); return; }
                            failures = 0;
                            received += value.byteLength;
                            progress();
                            ctrl.enqueue(value);
                            return;
                        } catch (err) {
                            const stoppedByUser = !stalled && this.connection.signal.aborted; // Pausa (o Annulla)
                            reader = null;
                            this.connection.abort();
                            if (this.controller.signal.aborted || err instanceof FatalDownloadError) throw err;
                            if (stoppedByUser) continue;
                            // Limite del sito: insistere è inutile. Quanto ricevuto resta, decide l'utente quando riprendere.
                            if (err.limit) { this.paused = true; this.onState('paused', err.message); continue; }
                            // Nemmeno un byte dopo 3 tentativi: non è un'interruzione, il download non parte proprio.
                            if (++failures >= 3 && !received) throw err;
                            this.onState('waiting');
                            await this.waitToResume(Math.min(MAX_WAIT, 1000 * 2 ** failures));
                        } finally {
                            clearTimeout(watchdog);
                        }
                    }
                },
                cancel: () => { this.connection?.abort(); },
            }, { highWaterMark: 0 });
        }

        /** URL nuovo per continuare: non conta un altro download e non richiede la password. */
        async renew(ticket, signal) {
            const res = await fetch(this.resumeEndpoint, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify({ ticket }),
                signal,
            });
            const data = await res.json().catch(() => ({}));
            if (res.ok) return { url: data.url, until: Date.now() + (data.expires_in - 30) * 1000 };
            if (res.status === 404) throw new FatalDownloadError(t('Il file non è più disponibile: è scaduto o è stato eliminato.'));
            if (res.status === 429) {
                // Con "errors" è il tetto del sito, e il messaggio dice quando riparte; senza, troppe richieste.
                throw Object.assign(new Error((data.errors && data.message) || t('Troppi tentativi, riprova tra un minuto.')), { limit: true });
            }
            const message = data.message || t('Errore HTTP :status', { status: res.status });
            throw res.status >= 500 ? new Error(message) : new FatalDownloadError(message);
        }

        /** Aspetta "Riprendi", il ritorno della rete o, se non è in pausa, il tempo indicato. */
        waitToResume(ms) {
            return new Promise((resolve) => {
                const timer = ms === Infinity ? null : setTimeout(() => finish(), ms);
                const online = () => { if (!this.paused) finish(); };
                const finish = () => {
                    clearTimeout(timer);
                    root.removeEventListener('online', online);
                    this.wake = null;
                    resolve();
                };
                root.addEventListener('online', online);
                this.wake = finish;
            });
        }

        /** Tasto "Pausa": chiude la connessione con R2, quanto già ricevuto resta. */
        pause() {
            if (this.paused) return;
            this.paused = true;
            this.onState('paused');
            this.connection?.abort();
            this.wake?.();
        }

        /** Tasto "Riprendi". */
        resume() {
            this.paused = false;
            this.onState('running');
            this.wake?.();
        }

        async collect(stream, type) {
            const parts = [];
            await stream.pipeTo(new WritableStream({ write: (c) => { parts.push(c); } }), { signal: this.controller.signal });
            return new Blob(parts, { type });
        }

        cancel() {
            this.controller.abort();
            this.connection?.abort();
            this.wake?.();
        }
    }

    FileDropDownloader.ONE_GB = ONE_GB;
    root.FileDropDownloader = FileDropDownloader;
})(window);

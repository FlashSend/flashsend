/**
 * Il nostro server e Cloudflare R2, finti e in memoria. Rispondono come TransferController e come R2
 * per la parte che riguarda il browser, e possono guastarsi a comando.
 */
import { unisci } from './browser.mjs';

export const BLOCCO = 1000;
const AGGIUNTI = 28; // IV + tag per blocco, come filedrop.chunk_overhead_bytes

const json = (dati, status = 200) => new Response(dati === null ? null : JSON.stringify(dati), { status });

export class Server {
    richieste = [];         // [azione, corpo] in ordine
    parti = new Map();      // numero → byte cifrati già su R2
    oggetto = null;         // file completo su R2
    annullato = false;
    corpi = [];             // tutto ciò che il browser ha mandato, per cercarci la chiave
    download = 0;           // download contati

    /** Guasti: (azione, corpo) → risposta, errore o undefined per rispondere normalmente. */
    guastoApi = () => undefined;
    /** (numero, tentativo) → 'fermo' | 'rete' | codice HTTP | 'senza-etag' | undefined */
    guastoPut = () => undefined;
    /** (byteDiPartenza, tentativo) → { taglia: n } | { fermoDopo: n } | { status } | { ignoraRange } | undefined */
    guastoGet = () => undefined;

    tentativi = new Map();
    get = [];               // [{ da, url }] richieste del file a R2
    firme = 0;
    password = null;

    conta(azione) { return this.richieste.filter(([a]) => a === azione).length; }

    corpo(azione) { return this.richieste.find(([a]) => a === azione)?.[1]; }

    async fetch(url, opzioni = {}, orologio) {
        const { signal } = opzioni;
        if (signal?.aborted) throw signal.reason;
        if (url.startsWith('r2:')) return this.scarica(url, opzioni);

        const azione = url.split('/').pop();
        this.corpi.push(url, opzioni.body);
        const corpo = JSON.parse(opzioni.body);
        this.richieste.push([azione, corpo]);
        const guasto = this.guastoApi(azione, corpo);
        if (guasto === 'muto') return new Promise((_, no) => signal?.addEventListener('abort', () => no(signal.reason)));
        if (guasto instanceof Error) throw guasto;
        if (guasto) return json(guasto.dati ?? {}, guasto.status);
        return this[`api_${azione.replace('-', '_')}`](corpo, orologio);
    }

    /* ---------------- upload ---------------- */

    api_init(c) {
        this.dimensione = c.size_bytes;
        this.quante = Math.ceil(c.size_bytes / BLOCCO);
        this.meta = c.encrypted_meta;
        return json({ uuid: 'u1', upload_token: 'gettone', chunk_size: BLOCCO, parts_count: this.quante, resume_until: '2030-01-02T00:00:00Z' }, 201);
    }

    api_presign_part(c) { return json({ part_number: c.part_number, url: `r2:put/${c.part_number}` }); }

    api_resume() {
        if (this.annullato) return json({ message: 'annullato' }, 409);
        if (this.oggetto) return json({ completed: true, result: this.risultato() });
        return json({
            completed: false, chunk_size: BLOCCO, parts_count: this.quante, size_bytes: this.dimensione,
            parts: [...this.parti].map(([PartNumber, b]) => ({ PartNumber, ETag: `"e${PartNumber}"`, Size: b.length })),
        });
    }

    api_complete(c) {
        const attesi = Array.from({ length: this.quante }, (_, i) => ({ PartNumber: i + 1, ETag: `"e${i + 1}"` }));
        if (JSON.stringify(c.parts) !== JSON.stringify(attesi)) return json({ errors: { parts: ['Elenco delle parti non valido.'] } }, 422);
        this.oggetto = unisci(attesi.map((p) => this.parti.get(p.PartNumber)));
        return json(this.risultato());
    }

    api_abort() { this.annullato = true; this.parti.clear(); return json(null, 204); }

    risultato() { return { uuid: 'u1', share_url: 'https://esempio.test/t/u1', size_bytes: this.dimensione }; }

    /** I PUT verso R2. `invii` = numeri delle parti di cui è iniziato l'invio, nell'ordine. */
    invii = [];
    inCorso = new Set();
    massimoInsieme = 0;

    XHR() {
        const server = this;
        return class {
            upload = {};
            open(metodo, url) { this.numero = Number(url.split('/').pop()); }
            getResponseHeader() { return this.etag; }

            send(corpo) {
                const n = this.numero;
                const volta = (server.tentativi.get(n) || 0) + 1;
                server.tentativi.set(n, volta);
                server.invii.push(n);
                server.corpi.push(corpo);
                server.inCorso.add(this);
                server.massimoInsieme = Math.max(server.massimoInsieme, server.inCorso.size);
                const guasto = server.guastoPut(n, volta);
                if (guasto === 'fermo') return;
                setImmediate(() => {
                    if (!server.inCorso.delete(this)) return; // interrotto prima
                    if (guasto === 'rete') { this.onerror(); return; }
                    this.status = typeof guasto === 'number' ? guasto : 200;
                    if (this.status === 200) {
                        server.parti.set(n, corpo.slice());
                        this.etag = guasto === 'senza-etag' ? null : `"e${n}"`;
                        this.upload.onprogress({ loaded: corpo.length });
                    }
                    this.onload();
                });
            }

            abort() { if (server.inCorso.delete(this)) this.onabort(); }
        };
    }

    /** Qualche byte parte, ma la parte non finisce: linea lenta, non morta. */
    avanzaLento() { for (const x of this.inCorso) x.upload.onprogress({ loaded: 1 }); }

    /* ---------------- download ---------------- */

    /** Mette su R2 un file già cifrato. */
    pubblica(blocchi, { password = null, durata = 300 } = {}) {
        this.oggetto = unisci(blocchi);
        this.password = password;
        this.durata = durata;
    }

    api_download(c) {
        if (this.password && c.password !== this.password) return json({ errors: { password: ['Password non corretta.'] } }, 422);
        this.download++;
        return json({ url: `r2:get/${++this.firme}`, expires_in: this.durata, resume_ticket: 'biglietto' });
    }

    /** POST …/download/resume: nel browser finto l'azione è "continua". */
    api_continua(c) {
        if (c.ticket !== 'biglietto') return json({ message: 'no' }, 410);
        return json({ url: `r2:get/${++this.firme}`, expires_in: this.durata });
    }

    scarica(url, { headers = {}, signal }) {
        const range = headers.Range;
        const guasto = this.guastoGet(range ? Number(/^bytes=(\d+)-$/.exec(range)[1]) : 0, this.get.length + 1) || {};
        const da = range && !guasto.ignoraRange ? Number(/^bytes=(\d+)-$/.exec(range)[1]) : 0;
        this.get.push({ da: range ? Number(/^bytes=(\d+)-$/.exec(range)[1]) : 0, url });
        if (guasto.rete) return Promise.reject(new TypeError('Failed to fetch'));
        if (guasto.status) return Promise.resolve(new Response('', { status: guasto.status }));

        const byte = this.oggetto;
        const fine = guasto.taglia ?? byte.length;
        let pos = da;
        const corpo = new ReadableStream({
            start(c) { signal?.addEventListener('abort', () => { try { c.error(signal.reason); } catch { /* già chiuso */ } }); },
            pull(c) {
                if (pos >= (guasto.fermoDopo ?? Infinity)) return new Promise(() => {}); // connessione appesa
                if (pos >= fine) { if (guasto.taglia && !guasto.chiudi) c.error(new TypeError('network error')); else c.close(); return undefined; }
                const a = Math.min(pos + 333, fine, guasto.fermoDopo ?? Infinity);
                c.enqueue(byte.slice(pos, a));
                pos = a;
                return undefined;
            },
        }, { highWaterMark: 0 });
        return Promise.resolve(new Response(corpo, { status: range && !guasto.ignoraRange ? 206 : 200 }));
    }
}

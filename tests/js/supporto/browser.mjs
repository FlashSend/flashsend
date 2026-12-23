/**
 * Un browser finto quanto basta per eseguire gli script di public/js così come sono, senza modificarli:
 * orologio comandato dal test, localStorage, XMLHttpRequest e fetch collegati al server finto (server.mjs).
 * La cifratura invece è quella vera (Web Crypto di Node).
 */
import { readFileSync } from 'node:fs';
import { compileFunction } from 'node:vm';
import { fileURLToPath } from 'node:url';

const JS = fileURLToPath(new URL('../../../public/js/', import.meta.url));
const VISTE = fileURLToPath(new URL('../../../resources/views/', import.meta.url));

/** Lascia lavorare promesse, flussi e cifratura, senza far passare il tempo dell'orologio finto. */
export const giro = () => new Promise((r) => setImmediate(r));

/** Aspetta che `cond` diventi vera. L'orologio finto resta fermo: se non succede, il test fallisce. */
export async function finche(cond, cosa = String(cond)) {
    const limite = performance.now() + 5000;
    while (!cond()) {
        if (performance.now() > limite) throw new Error(`Non è mai successo: ${cosa}`);
        await giro();
    }
}

/** Attende una promessa, ma se resta appesa il test fallisce subito invece di bloccarsi. */
export async function entro(promessa) {
    let timer;
    const troppo = new Promise((_, no) => { timer = setTimeout(() => no(new Error('Rimasto in attesa: non finisce mai')), 5000); });
    try { return await Promise.race([promessa, troppo]); } finally { clearTimeout(timer); }
}

/** La cifratura vera lavora fuori dal ciclo di Node: si contano le operazioni aperte per sapere quando ha finito. */
let cifrature = 0;
const subtle = new Proxy(globalThis.crypto.subtle, {
    get: (vero, nome) => (typeof vero[nome] !== 'function' ? vero[nome] : async (...a) => {
        cifrature++;
        try { return await vero[nome](...a); } finally { cifrature--; }
    }),
});

/** Aspetta che promesse, flussi e cifratura non abbiano più nulla da fare. */
async function calma() {
    for (let quieti = 0; quieti < 20; quieti = cifrature ? 0 : quieti + 1) await giro();
}

class Orologio {
    ora = Date.UTC(2030, 0, 1);
    timer = new Map();
    id = 0;

    aggiungi(fn, ms, ogni) {
        this.timer.set(++this.id, { fn, alle: this.ora + Math.max(0, ms || 0), ogni });
        return this.id;
    }

    /** Fa passare `ms` millisecondi eseguendo in ordine i timer che scadono. */
    async avanti(ms) {
        const fine = this.ora + ms;
        for (;;) {
            await calma();
            const [id, t] = [...this.timer].filter(([, x]) => x.alle <= fine).sort((a, b) => a[1].alle - b[1].alle)[0] || [];
            if (!t) break;
            this.ora = Math.max(this.ora, t.alle);
            if (t.ogni) t.alle = this.ora + t.ogni; else this.timer.delete(id);
            t.fn();
        }
        this.ora = fine;
        await calma();
    }

    /** Fa passare il tempo finché la promessa non finisce. */
    async finoA(promessa, passo = 5000) {
        let finita = false;
        const segna = () => { finita = true; };
        promessa.then(segna, segna);
        const limite = performance.now() + 5000;
        while (!finita && performance.now() < limite) await this.avanti(passo);
        return entro(promessa);
    }
}

/**
 * @param {string[]} script  file di public/js da caricare, nell'ordine
 * @param {object} [server]  vedi server.mjs
 * @param {{vecchio?: boolean}} [opzioni]  vecchio = browser senza AbortSignal.timeout e AbortSignal.any
 */
export function browser(script, server = null, { vecchio = false } = {}) {
    const orologio = new Orologio();
    const memoria = new Map();
    const eventi = new EventTarget();
    const lock = new Set();
    const salvati = [];

    const DataFinta = class extends Date {
        constructor(...a) { super(...(a.length ? a : [orologio.ora])); }
        static now() { return orologio.ora; }
    };

    const window = {
        crypto: { subtle, getRandomValues: (u) => globalThis.crypto.getRandomValues(u) },
        localStorage: {
            getItem: (k) => memoria.get(k) ?? null,
            setItem: (k, v) => { memoria.set(k, String(v)); },
            removeItem: (k) => { memoria.delete(k); },
        },
        navigator: {
            locks: {
                query: async () => ({ held: [...lock].map((name) => ({ name })) }),
                request: async (name, fn) => { lock.add(name); try { return await fn(); } finally { lock.delete(name); } },
            },
        },
        addEventListener: eventi.addEventListener.bind(eventi),
        removeEventListener: eventi.removeEventListener.bind(eventi),
    };

    const globali = {
        window,
        document: {
            addEventListener() {},
            createElement: () => ({ remove() {}, click() { salvati.push(this.download); } }),
            body: { appendChild() {} },
        },
        Date: DataFinta,
        performance: { now: () => orologio.ora },
        setTimeout: (fn, ms) => orologio.aggiungi(fn, ms),
        setInterval: (fn, ms) => orologio.aggiungi(fn, ms, ms),
        clearTimeout: (id) => orologio.timer.delete(id),
        clearInterval: (id) => orologio.timer.delete(id),
        fetch: (url, opzioni) => server.fetch(url, opzioni, orologio),
        XMLHttpRequest: server?.XHR(orologio),
        AbortSignal: vecchio ? {} : {
            any: (segnali) => AbortSignal.any(segnali),
            timeout(ms) {
                const c = new AbortController();
                orologio.aggiungi(() => c.abort(new DOMException('scaduto', 'TimeoutError')), ms);
                return c.signal;
            },
        },
    };

    for (const nome of script) {
        const file = JS + nome;
        compileFunction(readFileSync(file, 'utf8'), Object.keys(globali), { filename: file })(...Object.values(globali));
    }

    return { window, globali, orologio, memoria, salvati, tornaLaRete: () => eventi.dispatchEvent(new Event('online')) };
}

/** Esegue lo script scritto dentro una vista Blade e restituisce il componente Alpine `nome`, senza la pagina intorno. */
export function componente(vista, nome, b, cfg) {
    const testo = readFileSync(VISTE + vista, 'utf8');
    const script = [...testo.matchAll(/<script>([\s\S]*?)<\/script>/g)].map((m) => m[1]).find((s) => s.includes(`Alpine.data('${nome}'`));
    const js = script.replace(/@js\([^)]*\)/g, 'null').replace(/\{\{[\s\S]*?\}\}/g, '0');
    const componenti = {};
    b.window.FlashSendI18n ??= { t: (k, dati = {}) => k.replace(/:(\w+)/g, (tutto, x) => dati[x] ?? tutto), bytes: String, number: String, date: String };
    const globali = {
        ...b.globali,
        Alpine: { data: (n, fn) => { componenti[n] = fn; } },
        document: { ...b.globali.document, visibilityState: 'visible', addEventListener: (_, fn) => fn() },
    };
    compileFunction(js, Object.keys(globali), { filename: vista })(...Object.values(globali));
    const c = componenti[nome](cfg);
    return Object.assign(c, { $nextTick: () => {}, $refs: {} });
}

export const casuali = (n) => {
    const u = new Uint8Array(n);
    for (let i = 0; i < n; i += 65536) globalThis.crypto.getRandomValues(u.subarray(i, Math.min(n, i + 65536)));
    return u;
};

export const file = (contenuto, nome = 'prova.bin', type = 'application/octet-stream') =>
    new File([contenuto], nome, { type, lastModified: 1_700_000_000_000 });

export const unisci = (pezzi) => new Uint8Array(Buffer.concat(pezzi));

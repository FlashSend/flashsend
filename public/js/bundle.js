/**
 * FlashSend — più file e cartelle in un solo link.
 *
 * Invio: i file scelti diventano un unico Blob concatenato (new Blob([f1, f2, …]) non copia
 * i dati: il browser legge dai file originali solo quando serve). Il Blob passa
 * dall'uploader come un file normale: cifratura a chunk, multipart su R2, nessuna modifica
 * lato server. L'elenco dei file (percorsi, dimensioni, tipi) va nei metadati cifrati,
 * quindi il server non vede nemmeno quanti file ci sono né come si chiamano.
 *
 * Ricezione: il flusso decifrato viene diviso di nuovo nei file originali e, per lo
 * scaricamento, impacchettato in uno ZIP (senza compressione, con ZIP64 oltre i 4 GB)
 * direttamente nel browser, in streaming.
 *
 * Anche l'anteprima (immagini, PDF, video, audio, testo) avviene solo nel browser.
 *
 * Nessuna dipendenza, nessun build: espone window.FileDropBundle.
 */
(function (root) {
    'use strict';

    // Traduzioni (public/js/i18n.js); senza i18n.js resta il testo italiano.
    const t = (key, replace) => (root.FlashSendI18n ? root.FlashSendI18n.t(key, replace) : key);

    const MAX_FILES = 2000;

    /* ================================================================== */
    /*  Raccolta dei file (input, cartelle, drag & drop)                    */
    /* ================================================================== */

    /** Da FileList (input multiple o webkitdirectory) a [{file, path}]. */
    function fromFileList(list) {
        return Array.from(list || []).map((file) => ({ file, path: cleanPath(file.webkitRelativePath || file.name) }));
    }

    /** Dal drop: segue le cartelle con webkitGetAsEntry, se disponibile. */
    async function fromDataTransfer(dt) {
        const items = Array.from(dt?.items || []).filter((i) => i.kind === 'file');
        const entries = items.map((i) => (i.webkitGetAsEntry ? i.webkitGetAsEntry() : null));

        if (!entries.length || entries.some((e) => !e)) return fromFileList(dt?.files);

        const out = [];
        for (const entry of entries) {
            await walk(entry, '', out);
            if (out.length > MAX_FILES) break;
        }
        return out;
    }

    async function walk(entry, prefix, out) {
        if (out.length > MAX_FILES) return;
        if (entry.isFile) {
            const file = await new Promise((res, rej) => entry.file(res, rej));
            out.push({ file, path: cleanPath(prefix + file.name) });
            return;
        }
        if (!entry.isDirectory) return;
        const reader = entry.createReader();
        // readEntries restituisce al massimo ~100 voci per chiamata: va ripetuta finché è vuota.
        for (;;) {
            const batch = await new Promise((res, rej) => reader.readEntries(res, rej));
            if (!batch.length) break;
            for (const child of batch) await walk(child, `${prefix}${entry.name}/`, out);
        }
    }

    // Caratteri di controllo e di direzione del testo: con questi "fattura[U+202E]fdp.exe" si leggerebbe "fatturaexe.pdf".
    const HIDDEN = /[\u0000-\u001f\u007f-\u009f\u061c\u200e\u200f\u202a-\u202e\u2066-\u2069]/g;

    /** Percorso relativo sicuro per uno ZIP: niente "..", niente percorsi assoluti, separatore "/". */
    function cleanPath(p) {
        const parts = String(p).replace(/\\/g, '/').split('/')
            .map((s) => s.replace(HIDDEN, '').trim())
            .filter((s) => s && s !== '.' && s !== '..');
        return parts.join('/').slice(0, 500) || 'file';
    }

    /** Rende unici i percorsi duplicati: "foto.jpg", "foto (2).jpg", … */
    function dedupe(items) {
        const seen = new Set();
        return items.map(({ file, path }) => {
            let p = path;
            for (let n = 2; seen.has(p.toLowerCase()); n++) {
                const dot = path.lastIndexOf('.');
                p = dot > path.lastIndexOf('/') + 1 ? `${path.slice(0, dot)} (${n})${path.slice(dot)}` : `${path} (${n})`;
            }
            seen.add(p.toLowerCase());
            return { file, path: p };
        });
    }

    const byText = (a, b) => (a < b ? -1 : a > b ? 1 : 0);

    /** Ordine che non dipende da come si scelgono i file: per riprendere un invio devono tornare gli stessi byte. */
    function sorted(items) {
        return [...items].sort((a, b) => byText(a.path, b.path) || a.file.size - b.file.size || a.file.lastModified - b.file.lastModified);
    }

    /**
     * Impronta SHA-256 di percorsi, dimensioni e date dei file scelti (non del contenuto): riconosce
     * se sono gli stessi di un invio interrotto. Non esce dal browser.
     */
    async function fingerprint(items) {
        const list = sorted(items).map(({ file, path }) => [path, file.size, file.lastModified]);
        const hash = await root.crypto.subtle.digest('SHA-256', new TextEncoder().encode(JSON.stringify(list)));
        return Array.from(new Uint8Array(hash), (b) => b.toString(16).padStart(2, '0')).join('');
    }

    /** Nome dello ZIP: la cartella comune, se c'è, altrimenti "FlashSend - N file". */
    function bundleName(items) {
        const tops = new Set(items.map((i) => i.path.split('/')[0]));
        if (tops.size === 1 && items[0].path.includes('/')) return `${[...tops][0]}.zip`;
        return `FlashSend - ${items.length} file.zip`;
    }

    /**
     * Prepara l'invio. Un solo file (fuori da cartelle) resta un file normale;
     * più file diventano un pacchetto.
     * @returns {{blob: Blob, meta: object, count: number, size: number}}
     */
    function build(items) {
        if (!items.length) throw new Error(t('Nessun file selezionato.'));
        if (items.length > MAX_FILES) throw new Error(t('Puoi inviare al massimo :max file per link: comprimili in uno .zip.', { max: MAX_FILES }));

        if (items.length === 1 && !items[0].path.includes('/')) {
            const f = items[0].file;
            return {
                blob: f,
                count: 1,
                size: f.size,
                meta: { name: f.name, type: f.type || 'application/octet-stream', lastModified: f.lastModified },
            };
        }

        const list = dedupe(sorted(items));
        return {
            blob: new Blob(list.map((i) => i.file)),
            count: list.length,
            size: list.reduce((s, i) => s + i.file.size, 0),
            meta: {
                name: bundleName(list),
                type: 'application/zip',
                bundle: 1,
                // Chiavi corte: l'elenco viaggia cifrato nei metadati (p = percorso, s = byte, t = tipo, m = data).
                files: list.map(({ file, path }) => ({ p: path, s: file.size, t: file.type || '', m: file.lastModified || Date.now() })),
            },
        };
    }

    /** Elenco normalizzato dei file contenuti nei metadati decifrati (anche per un file singolo). */
    function filesOf(meta) {
        if (meta?.bundle && Array.isArray(meta.files)) {
            // Una dimensione che non è un numero resta NaN, non 0: chi apre il pacchetto deve accorgersene.
            return meta.files.map((f) => ({ path: cleanPath(f.p), size: typeof f.s === 'number' ? f.s : NaN, type: String(f.t || ''), lastModified: Number(f.m) || Date.now() }));
        }
        return null;
    }

    /* ================================================================== */
    /*  Divisione del flusso decifrato nei file originali                   */
    /* ================================================================== */

    /**
     * Legge da `reader` esattamente `size` byte e li restituisce come ReadableStream.
     * `state.rest` conserva i byte avanzati per il file successivo.
     */
    function sliceReader(reader, size, state) {
        let left = size;
        return new ReadableStream({
            async pull(ctrl) {
                if (left === 0) { ctrl.close(); return; }
                let chunk = state.rest;
                state.rest = null;
                if (!chunk) {
                    const { value, done } = await reader.read();
                    if (done) { ctrl.error(new Error(t('Il pacchetto è incompleto.'))); return; }
                    chunk = value instanceof Uint8Array ? value : new Uint8Array(value);
                }
                if (chunk.length > left) {
                    state.rest = chunk.subarray(left);
                    chunk = chunk.subarray(0, left);
                }
                left -= chunk.length;
                if (chunk.length) ctrl.enqueue(chunk);
                if (left === 0) ctrl.close();
            },
        });
    }

    /* ================================================================== */
    /*  ZIP in streaming (metodo "store", ZIP64 quando serve)               */
    /* ================================================================== */

    const CRC_TABLE = (() => {
        const t = new Uint32Array(256);
        for (let n = 0; n < 256; n++) {
            let c = n;
            for (let k = 0; k < 8; k++) c = c & 1 ? 0xEDB88320 ^ (c >>> 1) : c >>> 1;
            t[n] = c >>> 0;
        }
        return t;
    })();

    function crc32(crc, u8) {
        let c = crc ^ 0xFFFFFFFF;
        for (let i = 0; i < u8.length; i++) c = CRC_TABLE[(c ^ u8[i]) & 0xFF] ^ (c >>> 8);
        return (c ^ 0xFFFFFFFF) >>> 0;
    }

    const U32 = 0xFFFFFFFF;

    function dosDateTime(ms) {
        const d = new Date(ms || Date.now());
        const year = Math.max(1980, d.getFullYear());
        return {
            time: (d.getHours() << 11) | (d.getMinutes() << 5) | Math.floor(d.getSeconds() / 2),
            date: ((year - 1980) << 9) | ((d.getMonth() + 1) << 5) | d.getDate(),
        };
    }

    class Bytes {
        constructor(n) { this.u8 = new Uint8Array(n); this.dv = new DataView(this.u8.buffer); this.o = 0; }
        u16(v) { this.dv.setUint16(this.o, v, true); this.o += 2; return this; }
        u32(v) { this.dv.setUint32(this.o, v >>> 0, true); this.o += 4; return this; }
        u64(v) { this.dv.setBigUint64(this.o, BigInt(v), true); this.o += 8; return this; }
        bytes(b) { this.u8.set(b, this.o); this.o += b.length; return this; }
    }

    /**
     * Crea uno ZIP come ReadableStream.
     * @param {Array<{path:string, size:number, lastModified:number, stream:()=>ReadableStream}>} entries
     *        `stream` viene chiamata solo quando tocca a quel file (lettura sequenziale).
     */
    function zipStream(entries) {
        const enc = new TextEncoder();
        const central = [];
        let offset = 0;
        let i = 0;
        let current = null; // { reader, crc, size, entry, header... }

        function localHeader(e, name, zip64) {
            const { time, date } = dosDateTime(e.lastModified);
            const b = new Bytes(30 + name.length + (zip64 ? 20 : 0));
            b.u32(0x04034b50).u16(zip64 ? 45 : 20).u16(0x0808).u16(0).u16(time).u16(date)
                .u32(0).u32(zip64 ? U32 : 0).u32(zip64 ? U32 : 0)
                .u16(name.length).u16(zip64 ? 20 : 0).bytes(name);
            if (zip64) b.u16(0x0001).u16(16).u64(0).u64(0);
            return b.u8;
        }

        function descriptor(crc, size, zip64) {
            const b = new Bytes(zip64 ? 24 : 16);
            b.u32(0x08074b50).u32(crc);
            if (zip64) b.u64(size).u64(size); else b.u32(size).u32(size);
            return b.u8;
        }

        function centralRecord(c) {
            const bigSize = c.size >= U32;
            const bigOff = c.offset >= U32;
            const extraLen = (bigSize ? 16 : 0) + (bigOff ? 8 : 0);
            const b = new Bytes(46 + c.name.length + (extraLen ? 4 + extraLen : 0));
            b.u32(0x02014b50).u16(45).u16(c.zip64 || bigOff ? 45 : 20).u16(0x0808).u16(0).u16(c.time).u16(c.date)
                .u32(c.crc).u32(bigSize ? U32 : c.size).u32(bigSize ? U32 : c.size)
                .u16(c.name.length).u16(extraLen ? 4 + extraLen : 0).u16(0).u16(0).u16(0).u32(0)
                .u32(bigOff ? U32 : c.offset).bytes(c.name);
            if (extraLen) {
                b.u16(0x0001).u16(extraLen);
                if (bigSize) b.u64(c.size).u64(c.size);
                if (bigOff) b.u64(c.offset);
            }
            return b.u8;
        }

        function end() {
            const parts = central.map(centralRecord);
            const cdSize = parts.reduce((s, p) => s + p.length, 0);
            const cdOffset = offset;
            const zip64 = central.length >= 0xFFFF || cdOffset >= U32 || cdSize >= U32;
            if (zip64) {
                const z = new Bytes(56 + 20);
                z.u32(0x06064b50).u64(44).u16(45).u16(45).u32(0).u32(0)
                    .u64(central.length).u64(central.length).u64(cdSize).u64(cdOffset);
                z.u32(0x07064b50).u32(0).u64(cdOffset + cdSize).u32(1);
                parts.push(z.u8);
            }
            const e = new Bytes(22);
            e.u32(0x06054b50).u16(0).u16(0)
                .u16(zip64 ? 0xFFFF : central.length).u16(zip64 ? 0xFFFF : central.length)
                .u32(zip64 ? U32 : cdSize).u32(zip64 ? U32 : cdOffset).u16(0);
            parts.push(e.u8);
            return parts;
        }

        return new ReadableStream({
            async pull(ctrl) {
                for (;;) {
                    if (!current) {
                        if (i >= entries.length) {
                            for (const p of end()) ctrl.enqueue(p);
                            ctrl.close();
                            return;
                        }
                        const e = entries[i++];
                        const name = enc.encode(e.path);
                        const zip64 = e.size >= U32;
                        const { time, date } = dosDateTime(e.lastModified);
                        current = { e, name, zip64, time, date, offset, crc: 0, size: 0, reader: e.stream().getReader() };
                        const h = localHeader(e, name, zip64);
                        offset += h.length;
                        ctrl.enqueue(h);
                        return;
                    }
                    const { value, done } = await current.reader.read();
                    if (!done) {
                        const u8 = value instanceof Uint8Array ? value : new Uint8Array(value);
                        if (!u8.length) continue;
                        current.crc = crc32(current.crc, u8);
                        current.size += u8.length;
                        offset += u8.length;
                        ctrl.enqueue(u8);
                        return;
                    }
                    const c = current;
                    current = null;
                    if (c.size !== c.e.size) { ctrl.error(new Error(t('Dimensione errata per :path.', { path: c.e.path }))); return; }
                    const d = descriptor(c.crc, c.size, c.zip64);
                    offset += d.length;
                    central.push({ name: c.name, crc: c.crc, size: c.size, offset: c.offset, time: c.time, date: c.date, zip64: c.zip64 });
                    ctrl.enqueue(d);
                    return;
                }
            },
            cancel(reason) { current?.reader.cancel(reason).catch(() => {}); },
        });
    }

    /** ZIP di un pacchetto dal flusso decifrato (lettura sequenziale, poca memoria). */
    function zipFromStream(plain, files) {
        const reader = plain.getReader();
        const state = { rest: null };
        return zipStream(files.map((f) => ({ ...f, stream: () => sliceReader(reader, f.size, state) })));
    }

    /** ZIP di un pacchetto già decifrato in memoria (Blob concatenato). */
    function zipFromBlob(blob, files) {
        let off = 0;
        return zipStream(files.map((f) => {
            const start = off;
            off += f.size;
            return { ...f, stream: () => blob.slice(start, start + f.size).stream() };
        }));
    }

    /** Blob di ogni file del pacchetto (fette del Blob decifrato, senza copie). */
    function splitBlob(blob, files) {
        let off = 0;
        return files.map((f) => {
            const part = blob.slice(off, off + f.size, safeType(f.type));
            off += f.size;
            return { ...f, blob: part };
        });
    }

    /* ================================================================== */
    /*  Anteprima                                                           */
    /* ================================================================== */

    // Solo tipi innocui: niente HTML/SVG/XML, che in un URL blob: girerebbero col nostro dominio.
    const PREVIEW_TYPES = {
        image: ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif', 'image/bmp'],
        video: ['video/mp4', 'video/webm', 'video/ogg', 'video/quicktime'],
        audio: ['audio/mpeg', 'audio/mp4', 'audio/ogg', 'audio/wav', 'audio/webm', 'audio/x-m4a', 'audio/aac', 'audio/flac'],
        pdf: ['application/pdf'],
        text: ['text/plain', 'text/csv', 'text/markdown', 'application/json'],
    };
    const EXT_TYPES = {
        jpg: 'image/jpeg', jpeg: 'image/jpeg', png: 'image/png', gif: 'image/gif', webp: 'image/webp', avif: 'image/avif', bmp: 'image/bmp',
        mp4: 'video/mp4', m4v: 'video/mp4', webm: 'video/webm', ogv: 'video/ogg', mov: 'video/quicktime',
        mp3: 'audio/mpeg', m4a: 'audio/mp4', ogg: 'audio/ogg', oga: 'audio/ogg', wav: 'audio/wav', aac: 'audio/aac', flac: 'audio/flac',
        pdf: 'application/pdf', txt: 'text/plain', csv: 'text/csv', md: 'text/markdown', json: 'application/json', log: 'text/plain',
    };

    /** Tipo MIME ammesso per l'anteprima (dal tipo dichiarato o dall'estensione), altrimenti null. */
    function previewType(name, type) {
        const all = Object.values(PREVIEW_TYPES).flat();
        const t = String(type || '').toLowerCase().split(';')[0].trim();
        if (all.includes(t)) return t;
        const base = String(name || '').split('/').pop();
        const ext = base.includes('.') ? base.split('.').pop().toLowerCase() : ''; // un file chiamato solo "pdf" non è un PDF
        return EXT_TYPES[ext] || null;
    }

    function previewKind(mime) {
        for (const [kind, list] of Object.entries(PREVIEW_TYPES)) if (list.includes(mime)) return kind;
        return null;
    }

    /** Tipo usato per i Blob da salvare: mai un tipo eseguibile dal browser. */
    function safeType(type) {
        const t = String(type || '').toLowerCase();
        return /html|xml|svg|javascript|ecmascript/.test(t) || !t ? 'application/octet-stream' : t;
    }

    /** Fa scaricare un Blob con un nome. */
    function save(blob, name) {
        const href = URL.createObjectURL(blob);
        const a = Object.assign(document.createElement('a'), { href, download: name.split('/').pop() || 'file' });
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(href), 60_000);
    }

    root.FileDropBundle = Object.freeze({
        MAX_FILES,
        fromFileList,
        fromDataTransfer,
        build,
        fingerprint,
        filesOf,
        cleanPath,
        crc32,
        zipStream,
        zipFromStream,
        zipFromBlob,
        splitBlob,
        previewType,
        previewKind,
        safeType,
        save,
    });
})(typeof window !== 'undefined' ? window : globalThis);

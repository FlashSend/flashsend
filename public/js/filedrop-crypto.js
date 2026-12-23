/**
 * DropR2 — cifratura end-to-end lato client (Zero-Knowledge).
 *
 * Algoritmo: AES-256-GCM (Web Crypto API), una chiave casuale per transfer.
 *
 * Formato del file cifrato su R2 ("FD1"):
 *   il file in chiaro è diviso in chunk da `chunkSize` byte (l'ultimo può essere più corto);
 *   ogni chunk cifrato è   IV (12 byte casuali) || ciphertext || tag GCM (16 byte)
 *   e corrisponde esattamente a una parte del multipart upload.
 *
 * Ogni chunk è autenticato con dati aggiuntivi (AAD) = "FD1" | indice (uint32 BE) | ultimo (0/1):
 *   chi controlla lo storage non può riordinare, duplicare o troncare i chunk
 *   senza che la decifratura fallisca.
 *
 * La chiave è esportata in base64url e viaggia solo nel frammento "#key=…" dell'URL,
 * che i browser non inviano mai al server.
 *
 * Richieste di file ("chiedimi un file"): chi chiede genera una coppia di chiavi ECDH P-256.
 * La chiave pubblica viaggia nel link di caricamento (#pk=…), quella privata solo nel link
 * della sua casella (#sk=…). Chi carica cifra il file con una chiave AES casuale, come sempre,
 * e la "avvolge" per il richiedente: ECDH(effimera, pubblica) → HKDF-SHA256 → AES-256-GCM.
 * Il server conserva solo la chiave avvolta, che non può aprire.
 *
 * Nessuna dipendenza, nessun build: espone window.FileDropCrypto.
 */
(function (root) {
    'use strict';

    // Traduzioni (public/js/i18n.js); senza i18n.js resta il testo italiano.
    const t = (key, replace) => (root.FlashSendI18n ? root.FlashSendI18n.t(key, replace) : key);

    const subtle = root.crypto && root.crypto.subtle;
    const IV_BYTES = 12;
    const TAG_BYTES = 16;
    const OVERHEAD = IV_BYTES + TAG_BYTES; // 28 byte per chunk
    const MAGIC = new TextEncoder().encode('FD1');
    const META_AAD = new TextEncoder().encode('FD1-meta');

    function assertSupported() {
        if (!subtle) {
            throw new Error(t('Il browser non supporta la Web Crypto API (serve HTTPS o localhost).'));
        }
    }

    /* ---------------- base64url ---------------- */

    function toBase64Url(bytes) {
        const u8 = bytes instanceof Uint8Array ? bytes : new Uint8Array(bytes);
        let bin = '';
        for (let i = 0; i < u8.length; i += 0x8000) {
            bin += String.fromCharCode.apply(null, u8.subarray(i, i + 0x8000));
        }
        return btoa(bin).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
    }

    function fromBase64Url(str) {
        if (!/^[A-Za-z0-9_-]*$/.test(str)) throw new Error('base64url non valido');
        const b64 = str.replace(/-/g, '+').replace(/_/g, '/') + '==='.slice((str.length + 3) % 4);
        const bin = atob(b64);
        const out = new Uint8Array(bin.length);
        for (let i = 0; i < bin.length; i++) out[i] = bin.charCodeAt(i);
        return out;
    }

    /* ---------------- chiavi ---------------- */

    async function generateKey() {
        assertSupported();
        return subtle.generateKey({ name: 'AES-GCM', length: 256 }, true, ['encrypt', 'decrypt']);
    }

    async function exportKey(key) {
        return toBase64Url(await subtle.exportKey('raw', key));
    }

    /** Importa la chiave dal frammento URL. Non estraibile: il codice della pagina non può più rileggerla. */
    async function importKey(b64url) {
        assertSupported();
        const raw = fromBase64Url(b64url);
        if (raw.length !== 32) throw new Error(t('Chiave di decifratura non valida.'));
        return subtle.importKey('raw', raw, { name: 'AES-GCM' }, false, ['encrypt', 'decrypt']);
    }

    /** Legge "#key=…" dall'URL corrente (o da una stringa hash). */
    function keyFromHash(hash) {
        const params = new URLSearchParams((hash || '').replace(/^#/, ''));
        return params.get('key');
    }

    /**
     * Token di download: HMAC-SHA256(chiave, "FlashSend download v1") in base64url (43 caratteri).
     * Il server ne conserva solo l'hash e lo chiede per contare un download: così chi conosce
     * solo l'indirizzo senza #key non può consumare i download limitati. Dal token non si
     * ricava la chiave.
     */
    async function downloadToken(keyB64) {
        assertSupported();
        const raw = fromBase64Url(keyB64);
        const hmac = await subtle.importKey('raw', raw, { name: 'HMAC', hash: 'SHA-256' }, false, ['sign']);
        return toBase64Url(await subtle.sign('HMAC', hmac, new TextEncoder().encode('FlashSend download v1')));
    }

    /* ---------------- chunk ---------------- */

    function chunkAad(index, isLast) {
        const aad = new Uint8Array(MAGIC.length + 5);
        aad.set(MAGIC, 0);
        new DataView(aad.buffer).setUint32(MAGIC.length, index, false);
        aad[MAGIC.length + 4] = isLast ? 1 : 0;
        return aad;
    }

    /** Cifra un chunk: restituisce IV || ciphertext || tag. */
    async function encryptChunk(key, plain, index, isLast) {
        const iv = root.crypto.getRandomValues(new Uint8Array(IV_BYTES));
        const ct = await subtle.encrypt({ name: 'AES-GCM', iv, additionalData: chunkAad(index, isLast) }, key, plain);
        const out = new Uint8Array(IV_BYTES + ct.byteLength);
        out.set(iv, 0);
        out.set(new Uint8Array(ct), IV_BYTES);
        return out;
    }

    /** Decifra un chunk (IV in testa). Lancia un errore se dati, indice o posizione non tornano. */
    async function decryptChunk(key, enc, index, isLast) {
        const u8 = enc instanceof Uint8Array ? enc : new Uint8Array(enc);
        if (u8.length < OVERHEAD) throw new Error(t('Chunk cifrato troppo corto.'));
        try {
            return new Uint8Array(await subtle.decrypt(
                { name: 'AES-GCM', iv: u8.subarray(0, IV_BYTES), additionalData: chunkAad(index, isLast) },
                key,
                u8.subarray(IV_BYTES),
            ));
        } catch (_) {
            throw new Error(t('Decifratura fallita (blocco :n): chiave errata o file manomesso.', { n: index + 1 }));
        }
    }

    /* ---------------- metadati (nome, tipo) ---------------- */

    async function encryptMeta(key, meta) {
        const iv = root.crypto.getRandomValues(new Uint8Array(IV_BYTES));
        const plain = new TextEncoder().encode(JSON.stringify(meta));
        const ct = await subtle.encrypt({ name: 'AES-GCM', iv, additionalData: META_AAD }, key, plain);
        const out = new Uint8Array(IV_BYTES + ct.byteLength);
        out.set(iv, 0);
        out.set(new Uint8Array(ct), IV_BYTES);
        return toBase64Url(out);
    }

    async function decryptMeta(key, b64url) {
        const u8 = fromBase64Url(b64url);
        try {
            const plain = await subtle.decrypt(
                { name: 'AES-GCM', iv: u8.subarray(0, IV_BYTES), additionalData: META_AAD }, key, u8.subarray(IV_BYTES),
            );
            return JSON.parse(new TextDecoder().decode(plain));
        } catch (_) {
            throw new Error(t('Chiave non valida per questo transfer.'));
        }
    }

    /* ---------------- calcoli di layout ---------------- */

    function partsCount(size, chunkSize) {
        return Math.max(1, Math.ceil(size / chunkSize));
    }

    function encryptedSize(size, chunkSize) {
        return size + partsCount(size, chunkSize) * OVERHEAD;
    }

    /**
     * TransformStream che riceve il file cifrato a pezzi arbitrari (come arrivano
     * dalla rete) e restituisce il file in chiaro, un chunk alla volta.
     * In memoria c'è al massimo ~1 chunk cifrato: va bene anche per 30 GB.
     */
    function createDecryptStream(key, { size, chunkSize }) {
        const parts = partsCount(size, chunkSize);
        const fullEnc = chunkSize + OVERHEAD;
        const lastEnc = (size - (parts - 1) * chunkSize) + OVERHEAD;
        const expectedLen = (i) => (i === parts - 1 ? lastEnc : fullEnc);

        let pieces = [];
        let buffered = 0;
        let index = 0;

        function take(n) {
            const out = new Uint8Array(n);
            let off = 0;
            while (off < n) {
                const head = pieces[0];
                const need = n - off;
                if (head.length <= need) {
                    out.set(head, off);
                    off += head.length;
                    pieces.shift();
                } else {
                    out.set(head.subarray(0, need), off);
                    pieces[0] = head.subarray(need);
                    off += need;
                }
            }
            buffered -= n;
            return out;
        }

        async function drain(controller) {
            while (index < parts && buffered >= expectedLen(index)) {
                const enc = take(expectedLen(index));
                controller.enqueue(await decryptChunk(key, enc, index, index === parts - 1));
                index++;
            }
            if (index >= parts && buffered > 0) throw new Error(t('Dati in eccesso dopo la fine del file.'));
        }

        return new TransformStream({
            async transform(chunk, controller) {
                const u8 = chunk instanceof Uint8Array ? chunk : new Uint8Array(chunk);
                if (!u8.length) return;
                pieces.push(u8);
                buffered += u8.length;
                await drain(controller);
            },
            async flush(controller) {
                await drain(controller);
                if (index !== parts) throw new Error(t('Il file scaricato è incompleto.'));
            },
        });
    }

    /* ---------------- richieste di file (ECDH P-256) ---------------- */

    const EC = { name: 'ECDH', namedCurve: 'P-256' };
    const WRAP_INFO = new TextEncoder().encode('FlashSend request v1');
    const WRAP_AAD = new TextEncoder().encode('FD1-wrap');
    const EC_PUB_BYTES = 65; // punto non compresso

    /** Coppia di chiavi del richiedente: { publicKey, privateKey } in base64url (raw / pkcs8). */
    async function generateRequestKeyPair() {
        assertSupported();
        const pair = await subtle.generateKey(EC, true, ['deriveBits']);
        return {
            publicKey: toBase64Url(await subtle.exportKey('raw', pair.publicKey)),
            privateKey: toBase64Url(await subtle.exportKey('pkcs8', pair.privateKey)),
        };
    }

    /** La chiave pubblica nel link (#pk=…) è un vero punto della curva? Una troncata o alterata non lo è. */
    async function isValidPublicKey(b64url) {
        assertSupported();
        try {
            const raw = fromBase64Url(b64url);
            if (raw.length !== EC_PUB_BYTES) return false;
            await subtle.importKey('raw', raw, EC, false, []);
            return true;
        } catch (_) {
            return false;
        }
    }

    async function wrappingKey(privateKey, publicKey, salt) {
        const bits = await subtle.deriveBits({ name: 'ECDH', public: publicKey }, privateKey, 256);
        const hkdf = await subtle.importKey('raw', bits, 'HKDF', false, ['deriveKey']);
        return subtle.deriveKey(
            { name: 'HKDF', hash: 'SHA-256', salt, info: WRAP_INFO },
            hkdf, { name: 'AES-GCM', length: 256 }, false, ['encrypt', 'decrypt'],
        );
    }

    /**
     * Avvolge la chiave AES di un transfer (base64url) per il richiedente.
     * Risultato: pubblica effimera (65) || IV (12) || chiave cifrata + tag (48), in base64url.
     */
    async function wrapKeyFor(recipientPublicB64, transferKeyB64) {
        assertSupported();
        const recipientRaw = fromBase64Url(recipientPublicB64);
        if (recipientRaw.length !== EC_PUB_BYTES) throw new Error(t('Chiave pubblica del richiedente non valida.'));
        const recipient = await subtle.importKey('raw', recipientRaw, EC, false, []);
        const eph = await subtle.generateKey(EC, true, ['deriveBits']);
        const ephRaw = new Uint8Array(await subtle.exportKey('raw', eph.publicKey));
        const wk = await wrappingKey(eph.privateKey, recipient, ephRaw);
        const iv = root.crypto.getRandomValues(new Uint8Array(IV_BYTES));
        const ct = new Uint8Array(await subtle.encrypt({ name: 'AES-GCM', iv, additionalData: WRAP_AAD }, wk, fromBase64Url(transferKeyB64)));
        const out = new Uint8Array(ephRaw.length + IV_BYTES + ct.length);
        out.set(ephRaw, 0);
        out.set(iv, ephRaw.length);
        out.set(ct, ephRaw.length + IV_BYTES);
        return toBase64Url(out);
    }

    /** Apre una chiave avvolta con la chiave privata del richiedente (pkcs8 base64url). Restituisce la chiave AES in base64url. */
    async function unwrapKey(privateKeyB64, wrappedB64) {
        assertSupported();
        const priv = await subtle.importKey('pkcs8', fromBase64Url(privateKeyB64), EC, false, ['deriveBits']);
        const u8 = fromBase64Url(wrappedB64);
        if (u8.length < EC_PUB_BYTES + IV_BYTES + TAG_BYTES) throw new Error(t('Chiave avvolta non valida.'));
        const ephRaw = u8.subarray(0, EC_PUB_BYTES);
        const eph = await subtle.importKey('raw', ephRaw, EC, false, []);
        const wk = await wrappingKey(priv, eph, ephRaw);
        try {
            const raw = await subtle.decrypt(
                { name: 'AES-GCM', iv: u8.subarray(EC_PUB_BYTES, EC_PUB_BYTES + IV_BYTES), additionalData: WRAP_AAD },
                wk, u8.subarray(EC_PUB_BYTES + IV_BYTES),
            );
            return toBase64Url(raw);
        } catch (_) {
            throw new Error(t('Questa casella non può aprire il file (chiave privata errata).'));
        }
    }

    /** Parametri del frammento URL (#a=…&b=…) come oggetto. */
    function hashParams(hash) {
        return Object.fromEntries(new URLSearchParams((hash || '').replace(/^#/, '')));
    }

    root.FileDropCrypto = Object.freeze({
        OVERHEAD,
        generateKey,
        exportKey,
        importKey,
        keyFromHash,
        downloadToken,
        encryptChunk,
        decryptChunk,
        encryptMeta,
        decryptMeta,
        partsCount,
        encryptedSize,
        createDecryptStream,
        toBase64Url,
        fromBase64Url,
        generateRequestKeyPair,
        isValidPublicKey,
        wrapKeyFor,
        unwrapKey,
        hashParams,
    });
})(typeof window !== 'undefined' ? window : globalThis);

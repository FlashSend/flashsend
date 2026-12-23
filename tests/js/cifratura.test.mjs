/** public/js/filedrop-crypto.js: ciò che si cifra si riapre, e ciò che è stato toccato viene rifiutato. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { browser, casuali, unisci } from './supporto/browser.mjs';

const C = browser(['filedrop-crypto.js']).window.FileDropCrypto;
const BLOCCO = 1000;
const chiave = await C.generateKey();

async function cifra(dati, key = chiave) {
    const n = C.partsCount(dati.length, BLOCCO);
    return Promise.all(Array.from({ length: n }, (_, i) => C.encryptChunk(key, dati.slice(i * BLOCCO, (i + 1) * BLOCCO), i, i === n - 1)));
}

/** Decifra come il download: i byte arrivano dalla rete in pezzi di dimensione qualsiasi. */
async function decifra(blocchi, size, { key = chiave, pezzo = 500 } = {}) {
    const tutto = unisci(blocchi);
    const rete = new ReadableStream({
        start(c) {
            for (let i = 0; i < tutto.length; i += pezzo) c.enqueue(tutto.slice(i, i + pezzo));
            c.close();
        },
    });
    return new Uint8Array(await new Response(rete.pipeThrough(C.createDecryptStream(key, { size, chunkSize: BLOCCO }))).arrayBuffer());
}

test('il file torna identico, qualunque sia la dimensione e come arriva dalla rete', async () => {
    for (const size of [1, 999, 1000, 1001, 2000, 5432]) {
        const dati = casuali(size);
        const blocchi = await cifra(dati);
        assert.equal(unisci(blocchi).length, C.encryptedSize(size, BLOCCO));
        for (const pezzo of [1, 7, 1028, 99999]) assert.deepEqual(await decifra(blocchi, size, { pezzo }), dati, `${size} byte a pezzi di ${pezzo}`);
    }
});

test('byte aggiunti a ogni blocco: browser e server usano lo stesso numero', () => {
    const php = readFileSync(new URL('../../config/filedrop.php', import.meta.url), 'utf8');
    assert.equal(Number(/'chunk_overhead_bytes' => (\d+)/.exec(php)[1]), C.OVERHEAD);
});

test('lo stesso file cifrato due volte dà risultati diversi (IV sempre nuovo)', async () => {
    const dati = casuali(100);
    const [a, b] = [await cifra(dati), await cifra(dati)];
    assert.notDeepEqual(a[0].slice(0, 12), b[0].slice(0, 12));
    assert.notDeepEqual(a[0], b[0]);
});

test('un file manomesso non si apre', async (t) => {
    const b = await cifra(casuali(3500)); // 4 blocchi, l'ultimo più corto
    const casi = {
        'blocchi scambiati': [[b[1], b[0], b[2], b[3]], 3500],
        'blocco ripetuto': [[b[0], b[0], b[2], b[3]], 3500],
        'fine mancante': [b.slice(0, 3), 3500],
        'fine mancante e dimensione corretta di conseguenza': [b.slice(0, 3), 3000],
        'byte in più': [[...b, casuali(5)], 3500],
        'un bit cambiato': [b.map((u, i) => (i === 2 ? u.map((x, j) => (j === 50 ? x ^ 1 : x)) : u)), 3500],
    };
    for (const [nome, [blocchi, size]] of Object.entries(casi)) await t.test(nome, () => assert.rejects(decifra(blocchi, size)));
});

test('con un\'altra chiave non si apre nulla', async () => {
    const altra = await C.generateKey();
    await assert.rejects(decifra(await cifra(casuali(10)), 10, { key: altra }), /chiave errata/);
    await assert.rejects(C.decryptMeta(altra, await C.encryptMeta(chiave, { name: 'a' })), /Chiave non valida/);
});

test('chiave nel link e nome del file', async () => {
    const b64 = await C.exportKey(chiave);
    assert.match(b64, /^[A-Za-z0-9_-]{43}$/);
    const dalLink = await C.importKey(C.keyFromHash(`#key=${b64}`));
    assert.equal(dalLink.extractable, false);
    assert.deepEqual(await C.decryptMeta(dalLink, await C.encryptMeta(chiave, { name: 'è 😀.pdf' })), { name: 'è 😀.pdf' });
    await assert.rejects(C.importKey(b64.slice(0, -4)), /non valida/); // link tagliato
    assert.equal(C.keyFromHash(''), null);
});

test('il codice di download dipende dalla chiave e non la contiene', async () => {
    const b64 = await C.exportKey(chiave);
    const codice = await C.downloadToken(b64);
    assert.match(codice, /^[A-Za-z0-9_-]{43}$/);
    assert.notEqual(codice, b64);
    assert.equal(codice, await C.downloadToken(b64));
});

test('richiesta di file: solo la casella giusta apre la chiave', async () => {
    const [mia, altra] = [await C.generateRequestKeyPair(), await C.generateRequestKeyPair()];
    const b64 = await C.exportKey(chiave);
    const avvolta = await C.wrapKeyFor(mia.publicKey, b64);
    assert.equal(await C.unwrapKey(mia.privateKey, avvolta), b64);
    await assert.rejects(C.unwrapKey(altra.privateKey, avvolta), /casella/);
    await assert.rejects(C.wrapKeyFor(mia.publicKey.slice(0, 60), b64), /non valida/);
});

test('chiave pubblica nel link: accettata solo se è un vero punto della curva', async () => {
    const C = browser(['filedrop-crypto.js']).window.FileDropCrypto;
    const { publicKey } = await C.generateRequestKeyPair();
    assert.equal(await C.isValidPublicKey(publicKey), true);
    const alterata = C.fromBase64Url(publicKey);
    alterata[40] ^= 1; // stessa lunghezza, ma fuori dalla curva
    for (const pk of [C.toBase64Url(alterata), publicKey.slice(0, -4), publicKey + 'AAAA', 'non valida!', '', undefined]) {
        assert.equal(await C.isValidPublicKey(pk), false, String(pk));
    }
});

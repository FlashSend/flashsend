/** public/js/bundle.js: più file in un link, ZIP creato nel browser, anteprima. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { browser, casuali, file } from './supporto/browser.mjs';

const { window } = browser(['bundle.js']);
const B = window.FileDropBundle;
const voce = (path, contenuto, type = '') => ({ path, file: file(contenuto, path.split('/').pop(), type) });
const byte = async (flusso) => new Uint8Array(await new Response(flusso).arrayBuffer());

/** Legge uno ZIP dall'indice in fondo, come fanno i programmi veri, controllando posizioni e CRC. */
function leggiZip(zip) {
    const v = new DataView(zip.buffer);
    const fine = zip.length - 22;
    assert.equal(v.getUint32(fine, true), 0x06054b50, 'chiusura dello ZIP');
    const out = {};
    let p = v.getUint32(fine + 16, true);
    for (let i = 0; i < v.getUint16(fine + 10, true); i++) {
        assert.equal(v.getUint32(p, true), 0x02014b50, 'voce dell\'indice');
        const [crc, size, nome, extra, inizio] = [v.getUint32(p + 16, true), v.getUint32(p + 24, true), v.getUint16(p + 28, true), v.getUint16(p + 30, true), v.getUint32(p + 42, true)];
        const path = new TextDecoder().decode(zip.subarray(p + 46, p + 46 + nome));
        assert.equal(v.getUint32(inizio, true), 0x04034b50, 'intestazione del file');
        const dati = inizio + 30 + v.getUint16(inizio + 26, true) + v.getUint16(inizio + 28, true);
        out[path] = zip.slice(dati, dati + size);
        assert.equal(B.crc32(0, out[path]), crc, `CRC di ${path}`);
        p += 46 + nome + extra;
    }
    return out;
}

const grande = casuali(70000);
const scelti = [voce('d/b.txt', casuali(3000)), voce('d/a.txt', 'ciao'), voce('d/vuoto.txt', ''), voce('d/sub/è.bin', grande)];

test('CRC-32: valore di riferimento dello standard', () => {
    assert.equal(B.crc32(0, new TextEncoder().encode('123456789')), 0xCBF43926);
});

test('i file di una cartella tornano tutti, identici', async () => {
    const pacco = B.build(scelti);
    const files = B.filesOf(pacco.meta);
    assert.equal(pacco.meta.name, 'd.zip');
    assert.equal(pacco.size, pacco.blob.size);

    for (const [nome, flusso] of [['dalla rete', B.zipFromStream(pacco.blob.stream(), files)], ['dalla memoria', B.zipFromBlob(pacco.blob, files)]]) {
        const zip = leggiZip(await byte(flusso));
        assert.deepEqual(Object.keys(zip).sort(), ['d/a.txt', 'd/b.txt', 'd/sub/è.bin', 'd/vuoto.txt'], nome);
        assert.deepEqual(zip['d/sub/è.bin'], grande, nome);
        assert.equal(new TextDecoder().decode(zip['d/a.txt']), 'ciao', nome);
        assert.equal(zip['d/vuoto.txt'].length, 0, nome);
    }
    const parte = B.splitBlob(pacco.blob, files).find((p) => p.path === 'd/sub/è.bin');
    assert.deepEqual(new Uint8Array(await parte.blob.arrayBuffer()), grande);
});

test('un pacchetto incompleto dà errore, non uno ZIP rotto', async () => {
    const pacco = B.build(scelti);
    await assert.rejects(byte(B.zipFromStream(pacco.blob.slice(0, 5000).stream(), B.filesOf(pacco.meta))), /incompleto/);
});

test('un file solo resta com\'è', () => {
    const f = file('x', 'foto.jpg', 'image/jpeg');
    const pacco = B.build([{ path: 'foto.jpg', file: f }]);
    assert.equal(pacco.blob, f);
    assert.equal(B.filesOf(pacco.meta), null);
});

test('nomi uguali non si sovrascrivono, troppi file vengono rifiutati', () => {
    const nomi = B.build([voce('foto.jpg', 'a'), voce('foto.jpg', 'bb'), voce('FOTO.jpg', 'c')]).meta.files.map((f) => f.p.toLowerCase());
    assert.equal(new Set(nomi).size, 3);
    assert.throws(() => B.build([]));
    assert.throws(() => B.build(Array.from({ length: B.MAX_FILES + 1 }, (_, i) => voce(`${i}`, ''))), /al massimo/);
});

test('un pacchetto non può scrivere fuori dalla cartella scelta', () => {
    for (const p of ['../../etc/passwd', '/a/../b', 'C:\\..\\x', '..']) {
        const pulito = B.filesOf({ bundle: 1, files: [{ p, s: 1 }] })[0].path;
        assert.ok(!pulito.split('/').includes('..') && !pulito.startsWith('/'), `${p} → ${pulito}`);
    }
});

test('impronta per riprendere: conta quali file sono, non l\'ordine in cui si scelgono', async () => {
    const f = await B.fingerprint(scelti);
    assert.equal(await B.fingerprint([...scelti].reverse()), f);
    assert.notEqual(await B.fingerprint(scelti.slice(1)), f);
    assert.notEqual(await B.fingerprint([voce('d/b.txt', casuali(3001)), ...scelti.slice(1)]), f);
});

test('HTML e SVG non si aprono mai nel sito', () => {
    for (const [nome, tipo] of [['x.svg', 'image/svg+xml'], ['x.html', 'text/html'], ['x', 'application/xhtml+xml']]) {
        assert.equal(B.previewType(nome, tipo), null);
        assert.equal(B.safeType(tipo), 'application/octet-stream');
    }
    assert.equal(B.previewKind(B.previewType('foto.JPG', '')), 'image');
});

test('i nomi non possono nascondere la vera estensione con caratteri invisibili', () => {
    assert.equal(B.cleanPath('fattura\u202efdp.exe'), 'fatturafdp.exe');
    for (const c of ['\u0000', '\u007f', '\u009f', '\u061c', '\u200e', '\u200f', '\u202a', '\u202e', '\u2066', '\u2069']) {
        assert.equal(B.cleanPath(`a${c}b/c${c}.txt`), 'ab/c.txt', c.codePointAt(0).toString(16));
    }
    assert.equal(B.cleanPath('.\u202e./.\u200e/x'), 'x', 'tolti i caratteri non deve restare ".."');
    assert.equal(B.cleanPath('é/日本/😀 a.txt'), 'é/日本/😀 a.txt');
});

test('anteprima: il tipo si ricava solo da una vera estensione', () => {
    for (const nome of ['pdf', 'png', 'cartella.v2/pdf', '', undefined]) assert.equal(B.previewType(nome, ''), null, String(nome));
    assert.equal(B.previewType('a.b/foto.PNG', ''), 'image/png');
    assert.equal(B.previewType('pdf', 'application/pdf'), 'application/pdf');
});

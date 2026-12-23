/** public/js/downloader.js: download, pausa, ripresa, rete che cade, connessioni appese. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { browser, casuali, entro, file, finche } from './supporto/browser.mjs';
import { Server, BLOCCO } from './supporto/server.mjs';

const byte = async (blob) => new Uint8Array(await blob.arrayBuffer());

async function prepara({ dati = casuali(5500), size = dati.length, files = null, pubblica = {}, server = new Server() } = {}) {
    const b = browser(['filedrop-crypto.js', 'bundle.js', 'downloader.js'], server);
    const C = b.window.FileDropCrypto;
    const key = await C.generateKey();
    const n = C.partsCount(dati.length, BLOCCO);
    server.pubblica(await Promise.all(Array.from({ length: n }, (_, i) => C.encryptChunk(key, dati.slice(i * BLOCCO, (i + 1) * BLOCCO), i, i === n - 1))), pubblica);
    const stati = [];
    const visto = { ricevuti: 0 };
    const d = new b.window.FileDropDownloader({
        key, files, size, chunkSize: BLOCCO, csrf: 'csrf', downloadToken: 'codice',
        meta: { name: 'foto.png', type: 'image/png' },
        endpoint: '/t/u1/download', resumeEndpoint: '/api/transfers/u1/download/continua',
        onProgress: (p) => { visto.percent = p.percent; },
        onState: (s) => stati.push(s),
    });
    return { ...b, d, server, dati, stati, visto };
}

const memoria = { mode: 'memory' };

test('download completo: il file torna identico e conta una volta', async () => {
    const p = await prepara({ pubblica: { password: 'segreta-1' } });
    const { blob } = await p.d.start('segreta-1', memoria);
    assert.deepEqual(await byte(blob), p.dati);
    assert.equal(p.server.download, 1);
    assert.equal(p.visto.percent, 100);
    assert.equal(p.server.corpo('download').download_token, 'codice');
});

test('salvataggio: nome giusto, e un pacchetto diventa uno ZIP', async () => {
    const p = await prepara();
    assert.deepEqual(await p.d.start(null), { savedToDisk: false });
    assert.deepEqual(p.salvati, ['foto.png']);

    const B = p.window.FileDropBundle;
    const pacco = B.build([{ path: 'c/a.txt', file: file('ciao', 'a.txt') }, { path: 'c/b.txt', file: file('mondo', 'b.txt') }]);
    const z = await prepara({ dati: await byte(pacco.blob), files: B.filesOf(pacco.meta) });
    let zip;
    z.d.collect = async (flusso, tipo) => { zip = new Uint8Array(await new Response(flusso).arrayBuffer()); return new Blob([zip], { type: tipo }); };
    await z.d.start(null);
    assert.equal(Buffer.from(zip.subarray(0, 4)).toString('latin1'), 'PK\x03\x04');
    assert.ok(Buffer.from(zip).includes('mondo'));
});

test('pausa e Riprendi: continua dal byte a cui era arrivato, senza contare un altro download', async () => {
    const server = new Server();
    server.guastoGet = (da, volta) => (volta === 1 ? { fermoDopo: 2000 } : undefined);
    const p = await prepara({ server, pubblica: { password: 'segreta-1' } });
    const fine = p.d.start('segreta-1', memoria);
    await finche(() => p.visto.percent > 30);
    p.d.pause();
    await p.orologio.avanti(200_000);
    p.tornaLaRete();
    await p.orologio.avanti(1000);
    assert.equal(p.stati.at(-1), 'paused');
    assert.equal(server.get.length, 1, 'in pausa non parte nulla');

    p.d.resume();
    assert.deepEqual(await byte((await entro(fine)).blob), p.dati);
    assert.deepEqual(server.get.map((g) => g.da), [0, 2000]);
    assert.equal(server.download, 1);
});

test('URL scaduto durante la pausa: ne chiede uno nuovo con il biglietto, senza password', async () => {
    const server = new Server();
    server.guastoGet = (da, volta) => (volta === 1 ? { fermoDopo: 2000 } : undefined);
    const p = await prepara({ server, pubblica: { password: 'segreta-1', durata: 300 } });
    const fine = p.d.start('segreta-1', memoria);
    await finche(() => p.visto.percent > 30);
    p.d.pause();
    await p.orologio.avanti(400_000);
    p.d.resume();
    assert.deepEqual(await byte((await entro(fine)).blob), p.dati);
    assert.deepEqual(server.corpo('continua'), { ticket: 'biglietto' });
    assert.deepEqual(server.get.map((g) => g.url), ['r2:get/1', 'r2:get/2']);
    assert.equal(server.download, 1);
});

test('file eliminato durante la pausa: errore chiaro invece di attese infinite', async () => {
    const server = new Server();
    server.guastoGet = () => ({ fermoDopo: 2000 });
    server.guastoApi = (a) => (a === 'continua' ? { status: 404 } : undefined);
    const p = await prepara({ server });
    const fine = p.d.start(null, memoria);
    await finche(() => p.visto.percent > 30);
    p.d.pause();
    await p.orologio.avanti(400_000);
    p.d.resume();
    await assert.rejects(entro(fine), /non è più disponibile/);
});

test('cade la rete più volte: riprende da solo e il file è identico', async () => {
    const server = new Server();
    server.guastoGet = (da, volta) => ([{ taglia: 1500 }, { rete: true }, { taglia: 1501 }, { taglia: 4000, chiudi: true }][volta - 1]);
    const p = await prepara({ server });
    const fine = p.d.start(null, memoria);
    assert.deepEqual(await byte((await p.orologio.finoA(fine)).blob), p.dati);
    assert.deepEqual(server.get.map((g) => g.da), [0, 1500, 1500, 1501, 4000]);
    assert.ok(p.stati.includes('waiting'));
    assert.equal(server.download, 1);
});

test('connessione appesa: dopo 60 secondi di silenzio riprende da dove era', async () => {
    const server = new Server();
    server.guastoGet = (da, volta) => (volta === 1 ? { fermoDopo: 2500 } : undefined);
    const p = await prepara({ server });
    const fine = p.d.start(null, memoria);
    await finche(() => p.visto.percent > 40);
    await p.orologio.avanti(50_000);
    assert.equal(server.get.length, 1);
    await p.orologio.avanti(30_000);
    assert.deepEqual(await byte((await entro(fine)).blob), p.dati);
    assert.deepEqual(server.get.map((g) => g.da), [0, 2500]);
});

test('se alla ripresa R2 rimanda il file dall\'inizio, i byte non vengono mescolati', async () => {
    const server = new Server();
    server.guastoGet = (da, volta) => ([{ taglia: 2000 }, { ignoraRange: true }][volta - 1]);
    const p = await prepara({ server });
    const fine = p.d.start(null, memoria);
    assert.deepEqual(await byte((await p.orologio.finoA(fine)).blob), p.dati);
});

test('se il download non parte proprio, dopo tre tentativi lo dice', async () => {
    const server = new Server();
    server.guastoGet = () => ({ rete: true });
    const p = await prepara({ server });
    const fine = assert.rejects(p.d.start(null, memoria));
    await p.orologio.finoA(fine);
    assert.equal(server.get.length, 3);
});

test('file manomesso su R2: errore, non un file sbagliato', async () => {
    const p = await prepara();
    p.server.oggetto[3000] ^= 1;
    await assert.rejects(p.d.start(null, memoria), /manomesso/);
});

test('password sbagliata: segnala il campo e non lascia file vuoti sul disco', async () => {
    const p = await prepara({ size: 2 * 1024 ** 3, pubblica: { password: 'segreta-1' } });
    let eliminato = false;
    p.window.showSaveFilePicker = async () => ({ createWritable: async () => ({ abort: async () => { eliminato = true; } }) });
    await assert.rejects(p.d.start('sbagliata'), { field: 'password', message: 'Password non corretta.' });
    assert.equal(eliminato, true);
    assert.equal(p.server.download, 0);
});

test('Annulla durante il download e durante la pausa', async () => {
    for (const daPausa of [false, true]) {
        const server = new Server();
        server.guastoGet = () => ({ fermoDopo: 2000 });
        const p = await prepara({ server });
        const fine = assert.rejects(p.d.start(null, memoria), { name: 'AbortError' });
        await finche(() => p.visto.percent > 30);
        if (daPausa) { p.d.pause(); await p.orologio.avanti(1000); }
        p.d.cancel();
        await entro(fine);
    }
});

test('connessione caduta dopo l\'ultimo byte: finisce, senza chiedere un pezzo che non esiste', async () => {
    const server = new Server();
    const p = await prepara({ server });
    server.guastoGet = () => ({ taglia: server.oggetto.length }); // tutti i byte, poi un errore invece della fine
    const { blob } = await p.orologio.finoA(p.d.start(null, memoria));
    assert.deepEqual(await byte(blob), p.dati);
    assert.equal(server.get.length, 1);
});

test('tetto del sito raggiunto alla ripresa: si ferma con il messaggio, e dopo riprende da dove era', async () => {
    const server = new Server();
    server.guastoGet = (da, volta) => (volta === 1 ? { fermoDopo: 2000 } : undefined);
    let pieno = true;
    const messaggio = 'Il conteggio riparte domani.';
    server.guastoApi = (a) => (a === 'continua' && pieno ? { status: 429, dati: { message: messaggio, errors: { transfer: [messaggio] } } } : undefined);
    const p = await prepara({ server });
    const avvisi = [];
    p.d.onState = (s, m) => avvisi.push([s, m]);
    const fine = p.d.start(null, memoria);
    await finche(() => p.visto.percent > 30);
    p.d.pause();
    await p.orologio.avanti(400_000);
    p.d.resume();
    await p.orologio.avanti(3_600_000);
    assert.equal(server.conta('continua'), 1, 'nessun nuovo tentativo da solo');
    assert.deepEqual(avvisi.at(-1), ['paused', messaggio]);

    pieno = false;
    p.d.resume();
    assert.deepEqual(await byte((await entro(fine)).blob), p.dati);
    assert.equal(server.download, 1);
});

test('"Salva con nome" chiuso: riconoscibile, e non parte nessun download', async () => {
    const p = await prepara({ size: 2 * 1024 ** 3 });
    p.window.showSaveFilePicker = async () => { throw new DOMException('chiuso', 'AbortError'); };
    await assert.rejects(p.d.start(null), { name: 'AbortError', pickerCancelled: true });
    assert.equal(p.server.richieste.length, 0);
});

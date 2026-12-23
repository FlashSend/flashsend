/** public/js/uploader.js: invio, pausa, ripresa, rete che cade, connessioni appese. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { browser, casuali, entro, file, finche } from './supporto/browser.mjs';
import { Server, BLOCCO } from './supporto/server.mjs';

const OPZIONI = { expiryDays: 3 };

function prepara({ size = 5500, server = new Server(), dati = casuali(size), vecchio = false, ...altro } = {}) {
    const b = browser(['filedrop-crypto.js', 'uploader.js'], server, { vecchio });
    const fasi = [];
    let sessione = null;
    const u = new b.window.FileDropUploader({
        file: file(dati, 'contratto segreto.pdf'),
        endpoints: { init: '/api/transfers/multipart/init', transfer: '/api/transfers' },
        onProgress: (p) => { fasi.push(p); },
        onSession: (s) => { sessione = s; },
        ...altro,
    });
    return { ...b, u, server, dati, fasi, sessione: () => sessione, fase: () => fasi.at(-1) };
}

/** Il file su R2, aperto con la chiave del link, è quello di partenza. */
async function controllaArrivato({ window, server, dati }, shareUrl) {
    const C = window.FileDropCrypto;
    const key = await C.importKey(C.keyFromHash(new URL(shareUrl).hash));
    const flusso = new Blob([server.oggetto]).stream().pipeThrough(C.createDecryptStream(key, { size: dati.length, chunkSize: BLOCCO }));
    assert.deepEqual(new Uint8Array(await new Response(flusso).arrayBuffer()), dati);
    return C.decryptMeta(key, server.meta);
}

test('invio completo: su R2 arriva il file giusto, tre parti alla volta', async () => {
    const p = prepara();
    const out = await p.u.start({ ...OPZIONI, password: 'segreta-1', maxDownloads: 1 });
    const meta = await controllaArrivato(p, out.shareUrl);
    assert.equal(meta.name, 'contratto segreto.pdf');
    assert.equal(out.uploadToken, 'gettone');
    assert.ok(p.server.massimoInsieme <= 3);
    assert.deepEqual([...p.server.invii].sort(), [1, 2, 3, 4, 5, 6]);
    const init = p.server.corpo('init');
    assert.deepEqual([init.size_bytes, init.expiry_days, init.password, init.max_downloads], [5500, 3, 'segreta-1', 1]);
    assert.equal(p.fase().phase, 'finalizing');
});

test('la chiave, il nome e il contenuto non partono mai in chiaro', async () => {
    const dati = new TextEncoder().encode('TESTO-RISERVATO '.repeat(200));
    const p = prepara({ dati });
    const { shareUrl } = await p.u.start(OPZIONI);
    const chiave = shareUrl.split('#key=')[1];
    const grezza = Buffer.from(p.window.FileDropCrypto.fromBase64Url(chiave));
    assert.equal(chiave.length, 43);
    const mandato = Buffer.concat(p.server.corpi.map((c) => Buffer.from(c ?? '')));
    for (const segreto of [chiave, grezza, grezza.toString('hex'), grezza.toString('base64'), 'contratto', 'RISERVATO']) assert.ok(!mandato.includes(segreto));
});

test('invio verso una richiesta: la chiave arriva solo avvolta per il richiedente', async () => {
    const p = prepara({ size: 10 });
    const C = p.window.FileDropCrypto;
    const casella = await C.generateRequestKeyPair();
    const { shareUrl } = await p.u.start({ ...OPZIONI, request: { uuid: 'r1', publicKey: casella.publicKey } });
    const init = p.server.corpo('init');
    assert.equal(init.request_uuid, 'r1');
    assert.equal(await C.unwrapKey(casella.privateKey, init.wrapped_key), shareUrl.split('#key=')[1]);
});

test('pausa e Riprendi: si ricaricano solo le parti che mancano', async () => {
    const server = new Server();
    server.guastoPut = (n, volta) => (n > 2 && volta === 1 ? 'fermo' : undefined);
    const p = prepara({ server });
    const fine = p.u.start(OPZIONI);
    await finche(() => server.parti.size === 2 && server.inCorso.size === 3);

    p.u.pause();
    assert.deepEqual([p.fase().phase, p.fase().reason], ['paused', 'user']);
    assert.equal(server.inCorso.size, 0);
    const primi = server.invii.length;
    await p.orologio.avanti(3_600_000);
    p.tornaLaRete();
    await p.orologio.avanti(1000);
    assert.equal(server.invii.length, primi, 'in pausa non parte nulla, nemmeno se torna la rete');
    assert.equal(server.annullato, false);

    server.guastoPut = () => undefined;
    p.u.resume();
    const out = await entro(fine);
    assert.deepEqual([...new Set(server.invii.slice(primi))].sort(), [3, 4, 5, 6]);
    assert.equal(server.conta('init'), 1);
    await controllaArrivato(p, out.shareUrl);
});

test('ripresa dopo aver chiuso la pagina, con chiave e token salvati nel browser', async () => {
    const server = new Server();
    server.guastoPut = (n) => (n > 3 ? 'fermo' : undefined);
    const prima = prepara({ server });
    prima.u.start(OPZIONI);
    await finche(() => server.parti.size === 3 && server.inCorso.size === 3);
    const salvato = prima.sessione();
    assert.deepEqual([salvato.uuid, salvato.token], ['u1', 'gettone']);

    // Pagina nuova: la vecchia è sparita con le sue connessioni.
    server.inCorso.clear();
    server.guastoPut = () => undefined;
    server.invii.length = 0;
    const dopo = prepara({ server, dati: prima.dati });
    const out = await dopo.u.continueFrom(salvato);
    assert.deepEqual([...server.invii].sort(), [4, 5, 6]);
    assert.equal(out.shareUrl.split('#key=')[1], salvato.key);
    await controllaArrivato(dopo, out.shareUrl);
});

test('ripresa con un file di dimensione diversa: rifiutata', async () => {
    const server = new Server();
    server.dimensione = 5500; server.quante = 6;
    const p = prepara({ server, size: 4000 });
    const key = await p.window.FileDropCrypto.exportKey(await p.window.FileDropCrypto.generateKey());
    await assert.rejects(p.u.continueFrom({ uuid: 'u1', token: 'gettone', key }), /non è lo stesso/);
    assert.equal(server.invii.length, 0);
});

test('cade la rete: va in attesa da solo e riparte quando torna, senza perdere le parti', async () => {
    const server = new Server();
    let rete = true;
    server.guastoApi = () => (rete ? undefined : new TypeError('Failed to fetch'));
    server.guastoPut = (n) => { if (n === 4) rete = false; return rete ? undefined : 'rete'; };
    const p = prepara({ server });
    const fine = p.u.start(OPZIONI);
    await finche(() => !rete);
    for (let i = 0; i < 10 && p.fase().phase !== 'paused'; i++) await p.orologio.avanti(1000);
    assert.deepEqual([p.fase().phase, p.fase().reason], ['paused', 'network']);
    assert.ok(server.parti.size >= 1);
    const gia = [...server.parti.keys()];

    await p.orologio.avanti(600_000); // dieci minuti senza rete: non si arrende
    assert.equal(p.fase().phase, 'paused');
    rete = true;
    server.guastoPut = () => undefined;
    server.invii.length = 0;
    p.tornaLaRete();
    await controllaArrivato(p, (await entro(fine)).shareUrl);
    assert.ok(gia.every((n) => !server.invii.includes(n)));
});

test('un errore passeggero su una parte si riprova con un URL nuovo', async () => {
    const server = new Server();
    server.guastoPut = (n, volta) => (n === 2 && volta < 3 ? 403 : undefined);
    const p = prepara({ server });
    const fine = p.u.start(OPZIONI);
    await finche(() => server.tentativi.get(2) === 1);
    await controllaArrivato(p, (await p.orologio.finoA(fine, 1000)).shareUrl);
    assert.equal(server.richieste.filter(([a, c]) => a === 'presign-part' && c.part_number === 2).length, 3);
});

test('connessione appesa: avviso dopo 15 secondi, si riparte da sola dopo 90', async () => {
    const server = new Server();
    server.guastoPut = (n, volta) => (volta === 1 && n > 1 ? 'fermo' : undefined);
    const p = prepara({ server });
    const fine = p.u.start(OPZIONI);
    await finche(() => server.parti.size === 1 && server.inCorso.size === 3);
    await p.orologio.avanti(10_000);
    assert.ok(!p.fase().stalled);
    await p.orologio.avanti(15_000);
    assert.equal(p.fase().stalled, true);
    server.guastoPut = () => undefined;
    await p.orologio.avanti(80_000);
    await controllaArrivato(p, (await entro(fine)).shareUrl);
    assert.equal(server.annullato, false);
});

test('una linea lentissima che avanza non viene mai interrotta', async () => {
    const server = new Server();
    server.guastoPut = () => 'fermo';
    const p = prepara({ server });
    p.u.start(OPZIONI);
    await finche(() => server.inCorso.size === 3);
    for (let i = 0; i < 60; i++) { await p.orologio.avanti(10_000); server.avanzaLento(); }
    assert.deepEqual([server.invii.length, p.fase().phase, p.fase().stalled], [3, 'uploading', false]);
});

test('una parte sola ferma mentre le altre avanzano: si riprova solo quella', async () => {
    const server = new Server();
    server.guastoPut = (n, volta) => (n === 1 && volta === 1 ? 'fermo' : n === 2 ? 'fermo' : undefined);
    const p = prepara({ server, size: 2000 });
    p.u.start(OPZIONI);
    await finche(() => server.inCorso.size === 2);
    const lenta = [...server.inCorso].find((x) => x.numero === 2);
    for (let i = 0; i < 20; i++) { await p.orologio.avanti(10_000); lenta.upload.onprogress({ loaded: i }); }
    assert.ok(server.parti.has(1));
    assert.equal(server.tentativi.get(2), 1);
});

test('il nostro server non risponde: scade l\'attesa e si riprova', async () => {
    const server = new Server();
    let muto = true;
    server.guastoApi = (a) => (a === 'presign-part' && muto ? 'muto' : undefined);
    const p = prepara({ server, size: 10 });
    const fine = p.u.start(OPZIONI);
    await finche(() => server.conta('presign-part') === 1);
    muto = false;
    await p.orologio.avanti(70_000);
    await controllaArrivato(p, (await entro(fine)).shareUrl);
});

test('dopo una pausa lunga il server chiede di riprendere: succede da solo', async () => {
    const server = new Server();
    let volte = 0;
    server.guastoApi = (a) => (a === 'presign-part' && volte++ === 0 ? { status: 409, dati: { code: 'upload_parked', message: 'in pausa' } } : undefined);
    const p = prepara({ server, size: 10 });
    await controllaArrivato(p, (await p.u.start(OPZIONI)).shareUrl);
    assert.equal(server.conta('resume'), 1);
});

test('limite raggiunto alla ripresa: resta in pausa con il motivo, senza buttare via nulla', async () => {
    const server = new Server();
    server.guastoPut = (n, volta) => (n === 3 && volta === 1 ? 'fermo' : undefined);
    const p = prepara({ server, size: 3000 });
    const fine = p.u.start(OPZIONI);
    await finche(() => server.parti.size === 2 && server.inCorso.size === 1);
    p.u.pause();
    server.guastoApi = (a) => (a === 'resume' ? { status: 429, dati: { code: 'traffic_limit', message: 'Limite raggiunto' } } : undefined);
    p.u.resume();
    await finche(() => p.fase().reason === 'limit');
    assert.equal(p.fase().message, 'Limite raggiunto');
    assert.equal(server.annullato, false);
    server.guastoApi = () => undefined;
    p.u.resume();
    await controllaArrivato(p, (await entro(fine)).shareUrl);
});

test('la risposta finale si perde: il link arriva lo stesso, senza ricaricare', async () => {
    const server = new Server();
    server.guastoApi = (a, corpo) => {
        if (a !== 'complete' || server.oggetto) return undefined;
        server.api_complete(corpo); // il server ha finito, ma la risposta non arriva
        return new TypeError('Failed to fetch');
    };
    const p = prepara({ server });
    const fine = p.u.start(OPZIONI);
    await finche(() => p.fase()?.reason === 'network');
    p.tornaLaRete();
    await controllaArrivato(p, (await entro(fine)).shareUrl);
    assert.equal(server.invii.length, 6);
});

test('Annulla: ferma tutto ed elimina le parti da R2, anche dalla pausa', async () => {
    for (const daPausa of [false, true]) {
        const server = new Server();
        server.guastoPut = (n) => (n > 1 ? 'fermo' : undefined);
        const p = prepara({ server });
        const fine = p.u.start(OPZIONI);
        await finche(() => server.parti.size === 1 && server.inCorso.size === 3);
        if (daPausa) { p.u.pause(); await p.orologio.avanti(0); }
        p.u.cancel();
        await assert.rejects(entro(fine), { name: 'AbortError' });
        assert.equal(server.annullato, true);
        assert.equal(server.inCorso.size, 0);
    }
});

test('errori definitivi: messaggio del server, e nulla resta su R2', async () => {
    const rifiutato = new Server();
    rifiutato.guastoApi = (a) => (a === 'init' ? { status: 422, dati: { errors: { password: ['La password deve avere almeno 8 caratteri.'] } } } : undefined);
    await assert.rejects(prepara({ server: rifiutato }).u.start(OPZIONI), /almeno 8 caratteri/);
    assert.equal(rifiutato.invii.length, 0);

    const cors = new Server();
    cors.guastoPut = () => 'senza-etag';
    await assert.rejects(prepara({ server: cors }).u.start(OPZIONI), /ETag/);
    assert.equal(cors.annullato, true);
});

test('file spostato o cancellato durante l\'invio: errore chiaro', async () => {
    const p = prepara();
    p.u.file = { size: 5500, name: 'x', type: '', lastModified: 0, slice: () => ({ arrayBuffer: () => Promise.reject(new DOMException('', 'NotReadableError')) }) };
    await assert.rejects(p.u.start(OPZIONI), /non si può più leggere/);
    assert.equal(p.server.annullato, true);
});

test('Annulla mentre il server non risponde: si ferma subito, anche nei browser meno recenti', async () => {
    for (const vecchio of [false, true]) {
        const server = new Server();
        server.guastoApi = (a) => (a === 'presign-part' ? 'muto' : undefined);
        const p = prepara({ server, vecchio });
        const fine = assert.rejects(p.u.start(OPZIONI), { name: 'AbortError' });
        await finche(() => server.conta('presign-part') === 3);
        p.u.cancel();
        await entro(fine); // l'orologio è fermo: non è il tempo massimo a sbloccarlo
        assert.equal(server.annullato, true);
    }
});

test('senza AbortSignal.timeout una richiesta muta ha comunque un tempo massimo', async () => {
    const server = new Server();
    let mute = 1;
    server.guastoApi = (a) => (a === 'presign-part' && mute-- > 0 ? 'muto' : undefined);
    const p = prepara({ server, vecchio: true, size: 500 });
    const { shareUrl } = await p.orologio.finoA(p.u.start(OPZIONI));
    await controllaArrivato(p, shareUrl);
});

test('Annulla durante la creazione: chi aspetta è libero subito, e il transfer appena creato si elimina', async () => {
    const p = prepara();
    const fetchVero = p.server.fetch.bind(p.server);
    let rispondi;
    p.server.fetch = async (url, o, orologio) => {
        if (url.endsWith('/init')) await new Promise((r) => { rispondi = r; });
        return fetchVero(url, o, orologio);
    };
    const fine = assert.rejects(p.u.start(OPZIONI), { name: 'AbortError' });
    await finche(() => rispondi);
    p.u.cancel();
    await entro(fine);
    assert.equal(p.server.annullato, false);
    rispondi();
    await finche(() => p.server.annullato);
    assert.deepEqual(p.server.corpo('abort'), { upload_token: 'gettone' });
    assert.equal(p.server.invii.length, 0);
});

test('Annulla durante la chiusura: non la interrompe a metà', async () => {
    const p = prepara({ size: 500 });
    const fetchVero = p.server.fetch.bind(p.server);
    p.server.fetch = (url, o, orologio) => {
        if (url.endsWith('/complete')) { p.u.cancel(); assert.equal(o.signal, undefined); }
        return fetchVero(url, o, orologio);
    };
    await controllaArrivato(p, (await p.u.start(OPZIONI)).shareUrl);
    assert.equal(p.server.annullato, false);
});

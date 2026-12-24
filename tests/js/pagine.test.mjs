/** Il JavaScript scritto dentro le viste Blade: download, caricamento verso una richiesta, home, ricevuta, casella. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { browser, casuali, componente, file, finche } from './supporto/browser.mjs';

const SCRIPT = ['filedrop-crypto.js', 'bundle.js', 'downloader.js', 'picker.js', 'history.js'];

/** La pagina di download aperta con un link valido, per i metadati indicati. */
async function download(meta, size) {
    const b = browser(SCRIPT);
    const C = b.window.FileDropCrypto;
    const key = await C.generateKey();
    b.window.location = { hash: '#key=' + await C.exportKey(key) };
    const p = componente('download.blade.php', 'encryptedDownload', b, { size, previewMax: 100, zipMemoryMax: 1e9, encryptedMeta: await C.encryptMeta(key, meta) });
    await p.init();
    return Object.assign(p, { b });
}

const pacco = (...dimensioni) => ({ name: 'c.zip', bundle: 1, files: dimensioni.map((s, i) => ({ p: `f${i}.txt`, s })) });

test('pacchetto: si apre solo se le dimensioni danno esattamente il file intero', async () => {
    assert.equal((await download(pacco(10, 0, 20), 30)).state, 'ready');
    for (const [dimensioni, size] of [[[10, 20], 31], [[10, 20], 29], [[40, -10], 30], [[], 30], [['x', 20], 30],
        [['x', 20], 20], [['x', 30], 30], [[1.5, 1.5], 3], [[null, 20], 20], [['20'], 20], [[2 ** 53, 0], 2 ** 53]]) {
        assert.equal((await download(pacco(...dimensioni), size)).state, 'badkey', JSON.stringify(dimensioni));
    }
    assert.equal((await download({ name: 'uno.txt' }, 30)).state, 'ready', 'file singolo');
});

test('file singolo: nome senza percorsi né caratteri che nascondono l\'estensione', async () => {
    const p = await download({ name: '../x/fattura\u202efdp.exe', type: 'application/pdf' }, 30);
    assert.equal(p.fileName(), 'fatturafdp.exe');
    assert.equal(p.dangerous().length, 1);
});

test('avviso sui file che possono eseguire codice', async () => {
    const p = await download({ name: 'x' }, 30);
    const pericoloso = (name) => { p.meta = { name }; return p.dangerous().length === 1; };
    for (const n of ['a.exe', 'fattura.exe.', 'fattura.exe. . ', 'foto.jpg.EXE', 'Gioco.app/Contents/x', 'Gioco.app./Contents/x', ...['reg', 'pif', 'cpl', 'wsf', 'wsh', 'command', 'docm', 'xlsm', 'pptm', 'vhd', 'vhdx', 'html', 'htm', 'svg'].map((e) => `a.${e}`)]) {
        assert.ok(pericoloso(n), n);
    }
    for (const n of ['a.pdf', 'exe', 'html/a.txt', 'a.exe/b.txt', 'a.docx', '...', '']) assert.ok(!pericoloso(n), n);
});

test('"Salva con nome" chiuso: la pagina torna pronta, senza errore', async () => {
    const p = await download({ name: 'grande.bin' }, 2 * 1024 ** 3);
    p.b.window.showSaveFilePicker = async () => { throw new DOMException('chiuso', 'AbortError'); };
    await p.download();
    assert.deepEqual([p.state, p.error, p.downloads], ['ready', null, 0]);
});

test('salvataggio del pacchetto: un doppio click crea un solo ZIP, "salvato" solo se riesce', async () => {
    const p = await download(pacco(4, 6), 10);
    const B = p.b.window.FileDropBundle;
    const salvati = [];
    p.b.window.FileDropBundle = { ...B, save: (blob, nome) => salvati.push(nome) };
    p.loaded = new Blob([casuali(10)]);
    const primo = p.saveLoaded();
    assert.deepEqual([p.saving, p.saved], [true, false]);
    await Promise.all([primo, p.saveLoaded()]);
    assert.deepEqual([salvati, p.saving, p.saved], [['c.zip'], false, true]);

    p.saved = false;
    p.loaded = new Blob([casuali(3)]); // più corto dell'elenco: lo ZIP non riesce
    await p.saveLoaded();
    assert.deepEqual([salvati.length, p.saving, p.saved, !!p.error], [1, false, false, true]);
});

test('download fermato dal limite del sito: la pagina dice perché', async () => {
    const p = await download({ name: 'a.bin' }, 30);
    const d = p.newDownloader();
    d.onState('paused', 'Riparte domani.');
    assert.ok(p.stopped);
    assert.match(p.stoppedNote(), /^Riparte domani\. /);
    d.onState('running');
    assert.doesNotMatch(p.stoppedNote(), /domani/);
});

test('richiesta di file: una chiave pubblica alterata si scopre subito', async () => {
    const b = browser(SCRIPT);
    const C = b.window.FileDropCrypto;
    const key = await C.generateKey();
    const { publicKey } = await C.generateRequestKeyPair();
    const alterata = C.fromBase64Url(publicKey);
    alterata[40] ^= 1;
    const encryptedMeta = await C.encryptMeta(key, { title: 'Documenti' });
    for (const [pk, stato] of [[publicKey, 'ready'], [C.toBase64Url(alterata), 'nokey'], [publicKey.slice(0, 40), 'nokey']]) {
        b.window.location = { hash: `#k=${await C.exportKey(key)}&pk=${pk}` };
        const p = componente('requests/upload.blade.php', 'requestUpload', b, { encryptedMeta });
        await p.init();
        assert.equal(p.state, stato);
    }
});

test('solo file vuoti dopo averne tolto uno: avviso e invio spento', () => {
    const b = browser(SCRIPT);
    for (const [vista, nome, puo] of [['requests/upload.blade.php', 'requestUpload', (p) => p.canSend()], ['app.blade.php', 'fileDrop', (p) => p.canSubmit]]) {
        const p = componente(vista, nome, b, { maxSize: 1e6, expiryDays: [1], defaultExpiry: 1 });
        p.addItems([{ path: 'pieno.txt', file: file('ciao', 'pieno.txt') }, { path: 'vuoto.txt', file: file('', 'vuoto.txt') }]);
        assert.equal(puo(p), true, nome);
        p.removeItem(0);
        assert.deepEqual([puo(p), p.error], [false, 'I file sono vuoti.'], nome);
        p.removeItem(0);
        assert.deepEqual([puo(p), p.error], [false, null], nome);
    }
});

test('ricevuta: quando il file non c\'è più smette di chiedere', async () => {
    const b = browser(SCRIPT);
    b.window.location = { hash: '#t=gettone' };
    const p = componente('receipt.blade.php', 'receipt', b, { uuid: 'u', base: '/api' });
    let richieste = 0;
    let stato = { download_count: 0 };
    b.window.FlashSendHistory.status = async () => { richieste++; return stato; };
    await p.init();
    await b.orologio.avanti(20_000);
    assert.equal(richieste, 2);
    stato = { gone: true };
    await b.orologio.avanti(20_000);
    assert.equal(b.orologio.timer.size, 0);
    await b.orologio.avanti(100_000);
    assert.equal(richieste, 3);

    stato = { download_count: 0 };
    await p.init();
    b.window.confirm = () => true;
    b.window.FlashSendHistory.destroy = async () => ({});
    await p.destroy();
    assert.equal(b.orologio.timer.size, 0);

    stato = { gone: true };
    await p.init(); // già eliminato all'apertura
    assert.equal(b.orologio.timer.size, 0);
});

test('casella: senza chiavi non mostra un link inutilizzabile', () => {
    const p = componente('requests/inbox.blade.php', 'inbox', browser(SCRIPT), { uploadBase: 'https://x.test/r/1' });
    assert.equal(p.uploadUrl, '');
    p.keys = { k: 'a', pk: 'b' };
    assert.equal(p.uploadUrl, 'https://x.test/r/1#k=a&pk=b');
});

test('nuova richiesta senza anti-bot: si crea, e le chiavi restano solo nei link', async () => {
    const inviate = [];
    const risposta = { uuid: 'r1', upload_url: 'https://x.test/r/r1', inbox_url: 'https://x.test/r/r1/casella', owner_token: 'gettone', expires_at: '2030-01-03T00:00:00Z' };
    let ok = true;
    const server = { fetch: async (url, o) => { inviate.push([url, JSON.parse(o.body)]); return { ok, status: ok ? 201 : 500, json: async () => (ok ? risposta : {}) }; }, XHR() {} };
    const b = browser(SCRIPT, server);
    b.window.isSecureContext = true;
    b.window.qrcode = () => ({ addData() {}, make() {}, createDataURL: () => 'data:qr' });
    const p = componente('requests/create.blade.php', 'createRequest', b, { endpoint: '/api/richieste', defaultExpiry: 3, captchaUrl: null });
    assert.equal(b.window.FlashSendCaptcha, undefined);
    p.init();
    p.title = 'Documenti';
    await p.create();
    assert.deepEqual([p.error, p.created, p.busy], [null, true, false]);
    assert.equal(inviate.length, 1);
    const [url, corpo] = inviate[0];
    assert.equal(url, '/api/richieste');
    assert.deepEqual(Object.keys(corpo), ['encrypted_meta', 'expiry_days']);
    const h = new URLSearchParams(new URL(p.uploadUrl).hash.slice(1));
    const C = b.window.FileDropCrypto;
    assert.equal((await C.decryptMeta(await C.importKey(h.get('k')), corpo.encrypted_meta)).title, 'Documenti');
    assert.ok(await C.isValidPublicKey(h.get('pk')));
    assert.ok(!JSON.stringify(corpo).includes(h.get('k')));
    assert.equal(p.mine.length, 1);

    ok = false; // il server rifiuta: la pagina mostra il suo errore, non uno del codice
    await p.create();
    assert.deepEqual([p.error, p.busy], ['Errore del server (HTTP 500).', false]);
});

test('troppo grande: il limite si legge anche se il testo pronto manca', () => {
    const b = browser(SCRIPT);
    for (const [vista, nome] of [['requests/upload.blade.php', 'requestUpload'], ['app.blade.php', 'fileDrop']]) {
        for (const [maxSizeLabel, atteso] of [['3 B tondi', '3 B tondi'], [undefined, '3']]) {
            const p = componente(vista, nome, b, { maxSize: 3, maxSizeLabel, expiryDays: [1], defaultExpiry: 1 });
            p.addItems([{ path: 'a.txt', file: file('ciao', 'a.txt') }]);
            assert.deepEqual([p.items.length, p.error], [0, `I file superano il limite di ${atteso} in totale.`], nome);
        }
    }
});

test('avviso per telefoni: solo invii grandi da schermo touch, e non si rompe senza matchMedia', () => {
    const b = browser(SCRIPT);
    const p = componente('app.blade.php', 'fileDrop', b, { maxSize: 1e12, expiryDays: [1], defaultExpiry: 1 });
    let byte = 2 * 1024 ** 3;
    p.totalSize = () => byte;
    assert.equal(p.phoneNotice(), false);
    b.window.matchMedia = () => ({ matches: true });
    assert.equal(p.phoneNotice(), true);
    byte = 1000;
    assert.equal(p.phoneNotice(), false);
});

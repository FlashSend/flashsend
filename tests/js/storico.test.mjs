/** "I tuoi invii recenti" nella home: stato, limite di richieste del server, altre schede, eliminazione. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { browser, componente, file, giro } from './supporto/browser.mjs';

const invio = (uuid) => ({ uuid, name: `${uuid}.pdf`, size_human: '1 MB', url: `https://x.test/t/${uuid}#key=k`, token: 't', expires_at: '2030-01-04T00:00:00Z' });
const attivo = { state: 'active', download_count: 0 };

/** La home con questi invii salvati; `stato(uuid)` risponde al posto del server. */
function home(uuids, stato) {
    const b = browser(['filedrop-crypto.js', 'bundle.js', 'picker.js', 'history.js']);
    const H = b.window.FlashSendHistory;
    [...uuids].reverse().forEach((u) => H.addSent(invio(u)));
    const chieste = [];
    H.status = async (_, uuid) => { chieste.push(uuid); await giro(); return stato(uuid); };
    b.window.confirm = () => true;
    const p = componente('app.blade.php', 'fileDrop', b, { endpoints: { transfer: '/api/transfers' }, expiryDays: [1], defaultExpiry: 1 });
    const fermo = async () => { do await giro(); while (p.historyBusy); };
    return { p, H, chieste, fermo, orologio: b.orologio, window: b.window };
}

test('finché lo stato non arriva lo dice, senza sembrare un errore', async () => {
    const { p, fermo } = home(['a'], () => attivo);
    p.loadHistory();
    assert.equal(p.sentLabel(p.history[0]), 'Controllo lo stato… · 1 MB');
    await fermo();
    assert.equal(p.sentLabel(p.history[0]), 'Non ancora scaricato · 1 MB');
});

test('tornare sulla scheda non richiede stati appena letti, "Aggiorna" sì', async () => {
    const { p, chieste, fermo, orologio } = home(['a', 'b'], (u) => (u === 'b' ? { gone: true } : attivo));
    p.loadHistory(); await fermo();
    p.loadHistory(); await fermo();
    assert.deepEqual(chieste, ['a', 'b']);
    p.refreshHistory(true); p.refreshHistory(true); await fermo();
    assert.deepEqual(chieste, ['a', 'b', 'a'], 'una volta sola, e mai per un file già eliminato');
    await orologio.avanti(61_000);
    p.loadHistory(); await fermo();
    assert.equal(chieste.length, 4, 'dopo un minuto si aggiorna da solo');
});

test('troppe richieste: si ferma, avvisa e tiene gli stati già letti', async () => {
    let blocco = false;
    const { p, chieste, fermo } = home(['a', 'b', 'c', 'd'], () => { if (blocco) throw new Error('Too Many Attempts.'); return attivo; });
    p.loadHistory(); await fermo();
    blocco = true;
    p.refreshHistory(true); await fermo();
    assert.equal(chieste.length, 6);
    assert.match(p.historyError, /Riprova tra un minuto/);
    assert.equal(p.sentLabel(p.history[0]), 'Non ancora scaricato · 1 MB');
    blocco = false;
    p.refreshHistory(true); await fermo();
    assert.equal(p.historyError, null);
});

test('invii aggiunti o tolti in un\'altra scheda, anche a metà di un controllo', async () => {
    const { p, H, fermo } = home(['a', 'b'], () => attivo);
    p.loadHistory();
    H.addSent(invio('nuovo'));
    H.removeSent('b');
    p.loadHistory();
    await fermo();
    assert.deepEqual(p.history.map((h) => [h.uuid, h.status?.state]), [['nuovo', 'active'], ['a', 'active']]);
});

test('"Copia link" solo se il link funziona ancora', () => {
    const { p } = home([], () => attivo);
    const link = (status) => p.linkWorks({ status });
    assert.deepEqual([null, attivo].map(link), [true, true]);
    assert.deepEqual([{ gone: true }, { state: 'expired' }, { state: 'used_up' }, { state: 'disabled' }].map(link), [false, false, false, false]);
});

test('un file disattivato si toglie dall\'elenco, anche se lo si scopre eliminandolo', async () => {
    let stato = attivo;
    const { p, H, fermo } = home(['a'], () => stato);
    let eliminazioni = 0;
    H.destroy = async () => { eliminazioni++; throw new Error('Questo file è stato disattivato'); };
    p.loadHistory(); await fermo();
    stato = { state: 'disabled' };
    await p.deleteSent(p.history[0]);
    assert.deepEqual([p.historyError, p.history.length, p.onlyRemovable(p.history[0])], ['Questo file è stato disattivato', 1, true]);
    await p.deleteSent(p.history[0]);
    assert.deepEqual([p.historyError, p.history.length, H.sent().length, eliminazioni], [null, 0, 0, 1]);
});

test('a fine invio dice di averlo in elenco solo se il browser lo ha salvato davvero', async () => {
    for (const salva of [true, false]) {
        const { p, H, window } = home([], () => attivo);
        window.FileDropUploader = class {};
        if (!salva) H.addSent = () => {}; // dati del sito bloccati o pieni: history.js non dà errori
        Object.assign(p, { items: [{ path: 'a.pdf', file: file('ciao', 'a.pdf') }], step() {}, makeQr() {}, watchReceipt() {}, loadPending() {} });
        await p.send(async () => ({ result: { uuid: 'a', size_human: '1 MB', expires_at: '2030-01-04T00:00:00Z' }, shareUrl: 'https://x.test/t/a#key=k', uploadToken: 't' }));
        assert.deepEqual([p.error, p.screen, p.savedHere, H.sent().length], [null, 'ready', salva, salva ? 1 : 0]);
    }
});

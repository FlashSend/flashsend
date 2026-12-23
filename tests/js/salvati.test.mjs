/** public/js/history.js e link-key.js: cosa resta nel browser per riprendere, e la chiave tolta dai testi. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { browser, giro } from './supporto/browser.mjs';
import { Server } from './supporto/server.mjs';

const invio = (uuid, ore = 24) => ({ uuid, token: 't', key: 'k', resume_until: new Date(Date.UTC(2030, 0, 1) + ore * 3_600_000).toISOString(), percent: 0 });

test('invio interrotto: si ritrova, si aggiorna, e alla fine chiave e token spariscono', async () => {
    const { window, memoria } = browser(['history.js']);
    const H = window.FlashSendHistory;
    H.addPending(invio('a'));
    H.updatePending('a', { percent: 40 });
    assert.deepEqual((await H.pending()).map((i) => [i.uuid, i.key, i.percent]), [['a', 'k', 40]]);
    H.removePending('a');
    assert.equal(memoria.size, 0);
});

test('invio non più riprendibile: chiave e token si cancellano dal browser', async () => {
    const { window, memoria, orologio } = browser(['history.js']);
    window.FlashSendHistory.addPending(invio('a', 24));
    await orologio.avanti(25 * 3_600_000);
    assert.deepEqual(await window.FlashSendHistory.pending(), []);
    assert.equal(memoria.size, 0);
});

test('un invio in corso in un\'altra scheda non si propone', async () => {
    const H = browser(['history.js']).window.FlashSendHistory;
    H.addPending(invio('a'));
    H.addPending(invio('b'));
    const libera = H.lockPending('a');
    await giro();
    assert.deepEqual((await H.pending()).map((i) => i.uuid), ['b']);
    libera();
    await giro();
    assert.equal((await H.pending()).length, 2);
});

test('rinunciare a un invio elimina le parti da R2', async () => {
    const server = new Server();
    const H = browser(['history.js'], server).window.FlashSendHistory;
    await H.abortPending('/api/transfers', invio('a'));
    assert.equal(server.annullato, true);
    assert.deepEqual(server.corpo('abort'), { upload_token: 't' });
});

test('la chiave viene tolta dai testi prima di mandarli', () => {
    const { strip } = browser(['link-key.js']).window.FlashSendLinkKey;
    const chiave = 'AAECAwQFBgcICQoLDA0ODxAREhMUFRYXGBkaGxwdHh8';
    for (const testo of [`https://x.test/t/1#key=${chiave} ciao`, `x%23key%3D${chiave}`, `la chiave è ${chiave}.`, `#k=${chiave}&pk=abc`]) {
        assert.ok(!strip(testo).includes(chiave), testo);
    }
    assert.equal(strip('Solo un commento, n. 3'), 'Solo un commento, n. 3');
});

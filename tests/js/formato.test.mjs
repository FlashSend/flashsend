/**
 * Dati cifrati il 23 dicembre 2026 e copiati qui: devono aprirsi sempre. Se questo test fallisce, chi ha già
 * ricevuto un link non riuscirebbe più ad aprirlo: non si aggiornano i valori, si cambia il codice in modo
 * che legga anche il formato vecchio. La chiave e la casella servono solo a questo test.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { browser } from './supporto/browser.mjs';

const C = browser(['filedrop-crypto.js']).window.FileDropCrypto;

const V = {
    chiave: 'AAECAwQFBgcICQoLDA0ODxAREhMUFRYXGBkaGxwdHh8',
    codiceDownload: 'CuQ9caQXUUQnVSebbH43bmy2th1HqtG7pKEUUVfCxjE',
    file: 'GHfMqT4fX8AFLsTG3TF2dNzppL9fRXS1o4pYRBtXcV65XPVxbV6G7XgpChc-fqMG6jiupMId8-Vp3La8lEJJdl32suMXJF-Xoii2q1CyGV-bllPa4LqC2SRKiXoPAUHB7msF_QvnFkmRT7TxVJv4i92YQoN8Ulg_DXEQv9sehRH1GQ',
    meta: 'FZvnpJsdX6WIPfDKx5nNo6xn0ii1111DLWYNQwtA30hii3bgChNmTruTv_Yk8V6-DzO8bajbdI24wJFZ5R5MpzLPqKTCWMvHRbrw-BY',
    casella: 'MIGHAgEAMBMGByqGSM49AgEGCCqGSM49AwEHBG0wawIBAQQgC5gaDijdMjIrEneXlhd5L-vcVd48EnOtv8duw0XlfX2hRANCAAS1qSSN1UiqppVT_c4-zsaX_xrYiAKAw3A1sGSWPlBAZQFogqUYe41OhpInW3Ae_-Nru-wW_e8ZcHzGZxacOTnO',
    avvolta: 'BLC3uQMTk7Xm2Rb_m-PuF5IR1inKxxjqZsammVVCnX0pZZaf8cXX_eK0-mddLZTSjKl4juET9zUKplNTVibAIQ8e8qkNBZHZ6xTaDUYF5pQng4nvcTVh8IJ9VdO2P-8rCzFJe-7JxqLrkIWyyZjY0qa3jAAnPv3ruWvHuIE',
};

test('un file già inviato si apre ancora', async () => {
    const key = await C.importKey(V.chiave);
    const flusso = new Blob([C.fromBase64Url(V.file)]).stream().pipeThrough(C.createDecryptStream(key, { size: 46, chunkSize: 20 }));
    assert.equal(await new Response(flusso).text(), 'FlashSend: questo file deve restare leggibile.');
    assert.deepEqual(await C.decryptMeta(key, V.meta), { name: 'contratto.pdf', type: 'application/pdf' });
});

test('il codice di download dei link già inviati resta lo stesso', async () => {
    assert.equal(await C.downloadToken(V.chiave), V.codiceDownload);
});

test('un file già arrivato in una casella si apre ancora', async () => {
    assert.equal(await C.unwrapKey(V.casella, V.avvolta), V.chiave);
});

/** public/js/captcha.js e steps.js: avviso quando la verifica anti-bot non funziona. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { compileFunction } from 'node:vm';

const FRAME = 'https://verifica.esempio.test/captcha';

/** Il minimo di pagina: un contenitore che tiene i figli, i messaggi e un orologio con un solo gesto (scatta). */
function pagina(script) {
    const figli = [];
    const crea = (tag) => {
        const n = { tag, contentWindow: {}, style: {}, setAttribute() {}, remove() { figli.splice(figli.indexOf(n), 1); } };
        return n;
    };
    const ascolta = [];
    const timer = new Map();
    const chiamate = [];
    const window = { location: { origin: 'https://esempio.test' }, FlashSendI18n: { t: (k) => k, locale: 'it' }, addEventListener: (_, fn) => ascolta.push(fn) };
    const globali = {
        window,
        document: { createElement: crea },
        setTimeout: (fn) => { timer.set(timer.size + 1, fn); return timer.size; },
        clearTimeout: (id) => timer.delete(id),
        fetch: async (url) => { chiamate.push(url.split('?s=')[1]); },
    };
    const codice = readFileSync(new URL(`../../public/js/${script}`, import.meta.url), 'utf8');
    compileFunction(codice, Object.keys(globali))(...Object.values(globali));
    const messaggio = (type, token = null, origin = new URL(FRAME).origin) => ascolta.forEach((fn) => fn({
        origin, source: figli.find((f) => f.tag === 'iframe')?.contentWindow, data: { source: 'flashsend-captcha', type, token },
    }));
    return { window, el: { append: (n) => figli.push(n) }, avvisi: () => figli.filter((f) => f.tag === 'p').length, scatta: () => timer.forEach((fn) => fn()), messaggio, chiamate };
}

test('errore di Turnstile: un solo avviso, niente token, e sparisce quando la verifica riesce', () => {
    const p = pagina('captcha.js');
    const c = p.window.FlashSendCaptcha(p.el, FRAME, 'upload');
    p.messaggio('ready');
    p.messaggio('token', 'abc');
    assert.equal(c.token(), 'abc');
    p.messaggio('error');
    p.messaggio('error');
    assert.equal(c.token(), null);
    assert.equal(p.avvisi(), 1);
    p.messaggio('token', 'def');
    assert.equal(c.token(), 'def');
    assert.equal(p.avvisi(), 0);
    p.messaggio('error');
    assert.equal(p.avvisi(), 1);
});

test('riquadro mai caricato: avviso dopo il tempo massimo, non raddoppiato da un errore', () => {
    const p = pagina('captcha.js');
    p.window.FlashSendCaptcha(p.el, FRAME, 'upload');
    p.scatta();
    p.messaggio('error');
    assert.equal(p.avvisi(), 1);
    p.messaggio('token', 'abc', 'https://altro.test');
    assert.equal(p.avvisi(), 1, 'i messaggi di altre origini non contano');
});

test('token scaduto: non è un errore', () => {
    const p = pagina('captcha.js');
    const c = p.window.FlashSendCaptcha(p.el, FRAME, 'upload');
    p.messaggio('token', 'abc');
    p.messaggio('expired');
    assert.equal(c.token(), null);
    assert.equal(p.avvisi(), 0);
});

test('contatori: un errore vale come anti-bot non riuscito, una volta sola', () => {
    const p = pagina('steps.js');
    p.window.FlashSendSteps('/passi', FRAME);
    p.messaggio('ready');
    p.messaggio('error');
    p.messaggio('error');
    assert.deepEqual(p.chiamate, ['view', 'captcha_loaded', 'captcha_failed']);
});

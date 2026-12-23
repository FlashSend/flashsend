/*
 * Contatori anonimi dei passaggi sulla home (vedi App\Services\Funnel): visibili solo nell'area admin.
 *
 * Ogni passaggio si manda al massimo una volta per pagina aperta, senza cookie e senza dati:
 * solo il nome del passaggio. Non aspetta risposte e non lancia mai errori, così non può
 * rallentare né fermare un invio.
 *
 * FlashSendSteps(url, captchaUrl) restituisce { mark(nome) }. Con url null non fa nulla.
 */
(function (root) {
    'use strict';

    const CAPTCHA_TIMEOUT = 20000; // come in captcha.js

    root.FlashSendSteps = (url, captchaUrl) => {
        const sent = new Set();

        const mark = (step) => {
            if (!url || sent.has(step)) return;
            sent.add(step);
            try {
                fetch(url + '?s=' + encodeURIComponent(step), {
                    method: 'POST', keepalive: true, credentials: 'omit', mode: 'same-origin', cache: 'no-store',
                }).catch(() => {});
            } catch (_) { /* mai un problema per la pagina */ }
        };

        // Anti-bot: si ascoltano gli stessi messaggi del riquadro che legge captcha.js, senza toccarlo.
        if (url && captchaUrl) {
            try {
                const origin = new URL(captchaUrl).origin;
                const failed = setTimeout(() => mark('captcha_failed'), CAPTCHA_TIMEOUT);
                root.addEventListener('message', (e) => {
                    const d = e.data;
                    if (e.origin !== origin || !d || d.source !== 'flashsend-captcha') return;
                    if (d.type === 'ready') { clearTimeout(failed); mark('captcha_loaded'); }
                    else if (d.type === 'token' && typeof d.token === 'string') mark('captcha_passed');
                    else if (d.type === 'error') mark('captcha_failed');
                });
            } catch (_) {}
        }

        mark('view');
        return { mark };
    };
})(window);

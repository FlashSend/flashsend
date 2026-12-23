/*
 * Verifica anti-bot (Cloudflare Turnstile), se configurata.
 *
 * Lo script di Cloudflare non gira in questa pagina: sta in un iframe di un'altra origine
 * (resources/views/captcha.blade.php), da cui il browser non lascia leggere né l'indirizzo con la
 * chiave (#key=…) né il contenuto della pagina. Da lì arriva solo il token da mandare al server.
 *
 * FlashSendCaptcha(el, frameUrl, action) crea il riquadro in `el` e restituisce { enabled, token(), reset() }.
 * `action` ("upload", "report", "request") deve coincidere con quella che il server verifica.
 */
(function (root) {
    'use strict';

    const LOAD_TIMEOUT = 20000;

    root.FlashSendCaptcha = (el, frameUrl, action) => {
        let token = null;
        let frame = null;
        const i18n = root.FlashSendI18n;

        if (frameUrl && el) {
            const url = new URL(frameUrl);
            url.searchParams.set('action', action);
            if (i18n) url.searchParams.set('lang', i18n.locale);

            // Stessa origine della pagina = nessun isolamento: meglio nessuna verifica che una che può leggere la chiave.
            if (url.origin === root.location.origin) throw new Error('captcha: serve un\'origine separata');

            frame = document.createElement('iframe');
            frame.title = i18n ? i18n.t('Verifica anti-bot') : 'Captcha';
            frame.width = '300';
            frame.height = '65';
            frame.style.border = '0';
            frame.referrerPolicy = 'no-referrer';
            // allow-same-origin lascia al riquadro la SUA origine (serve a Turnstile), non la nostra.
            // Senza allow-top-navigation non può portare altrove la pagina.
            frame.setAttribute('sandbox', 'allow-scripts allow-same-origin allow-forms allow-popups allow-popups-to-escape-sandbox');

            // Un solo avviso, anche se gli errori si ripetono (Turnstile riprova da solo).
            let notice = null;
            const warn = (show) => {
                if (!show) { notice?.remove(); notice = null; return; }
                if (notice) return;
                notice = document.createElement('p');
                notice.className = 'text-xs text-amber-300';
                notice.textContent = i18n ? i18n.t('La verifica anti-bot non si è caricata. Disattiva eventuali blocchi e ricarica la pagina.') : '';
                el.append(notice);
            };
            const failed = setTimeout(() => warn(true), LOAD_TIMEOUT);

            root.addEventListener('message', (e) => {
                if (e.source !== frame.contentWindow || e.origin !== url.origin) return;
                const d = e.data;
                if (!d || d.source !== 'flashsend-captcha') return;
                if (d.type === 'ready') { clearTimeout(failed); return; }
                token = d.type === 'token' && typeof d.token === 'string' ? d.token : null;
                if (token) warn(false);
                else if (d.type === 'error') warn(true);
            });

            frame.src = url.href;
            el.append(frame);
        }

        return {
            enabled: !!frameUrl,
            token: () => token,
            /** Il token vale una sola volta: ne chiede uno nuovo. */
            reset() {
                if (!frame) return;
                token = null;
                frame.contentWindow?.postMessage('reset', new URL(frameUrl).origin);
            },
        };
    };
})(window);

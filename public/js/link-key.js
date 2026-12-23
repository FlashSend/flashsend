/*
 * La chiave di decifratura non deve mai uscire dal browser: la toglie dai testi liberi prima
 * dell'invio e dai campi in cui si incolla un link (input con data-strip-key).
 * Stesse regole di App\Support\LinkKey.
 */
(function () {
    'use strict';

    window.FlashSendLinkKey = {
        strip: function (text) {
            return String(text || '')
                .replace(/(?:#|%23)\s*[a-z]{1,4}(?:=|%3D)[^\s<>"']*/gi, '#[chiave rimossa]')
                .replace(/(^|[^A-Za-z0-9_-])[A-Za-z0-9_-]{43}(?![A-Za-z0-9_-])/g, '$1[chiave rimossa]');
        },
    };

    // Ricerche: basta la parte prima del #, così la chiave non finisce nell'URL né nei log.
    function clean(event) {
        const el = event.target;
        if (el && el.matches && el.matches('input[data-strip-key]') && /#|%23/i.test(el.value)) {
            el.value = el.value.split(/#|%23/i)[0];
        }
    }
    document.addEventListener('input', clean, true);
    document.addEventListener('change', clean, true);
})();

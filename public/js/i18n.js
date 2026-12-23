/**
 * FlashSend — traduzioni lato browser, compatibili con la CSP (nessun eval).
 *
 * Il layout mette le traduzioni della lingua corrente in
 * <script type="application/json" id="i18n-strings"> (dati, non codice eseguibile).
 * Le chiavi sono le frasi italiane, come in lang/*.json: se manca una traduzione
 * resta il testo italiano.
 *
 *   FlashSendI18n.t('Copia link')                    → "Copy link" (in inglese)
 *   FlashSendI18n.t('Parte :n di :total', {n: 1, total: 3})
 *   In Alpine: x-text="$t('Copia link')"
 *
 * Espone window.FlashSendI18n e la magic Alpine $t.
 */
(function (root) {
    'use strict';

    let dict = null;

    function strings() {
        if (dict) return dict;
        try {
            dict = JSON.parse(root.document.getElementById('i18n-strings')?.textContent || '{}') || {};
        } catch (_) {
            dict = {};
        }
        return dict;
    }

    /** Traduce e sostituisce i segnaposto :nome (i nomi più lunghi per primi, come Laravel). */
    function t(key, replace) {
        let text = Object.prototype.hasOwnProperty.call(strings(), key) ? strings()[key] : key;
        if (replace) {
            Object.keys(replace).sort((a, b) => b.length - a.length).forEach((k) => {
                text = text.split(':' + k).join(String(replace[k]));
            });
        }
        return text;
    }

    const locale = root.document.documentElement.lang || 'en';

    /** Numero con i separatori della lingua corrente (1.5 / 1,5). */
    function number(value, digits = 0) {
        return Number(value).toLocaleString(locale, { minimumFractionDigits: digits, maximumFractionDigits: digits });
    }

    function bytes(value) {
        if (!value) return '0 B';
        const units = ['B', 'KB', 'MB', 'GB', 'TB'];
        const i = Math.min(units.length - 1, Math.floor(Math.log(value) / Math.log(1024)));
        return `${number(value / 1024 ** i, i === 0 ? 0 : 1)} ${units[i]}`;
    }

    function date(iso, options) {
        if (!iso) return '';
        return new Date(iso).toLocaleString(locale, options || { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
    }

    root.FlashSendI18n = Object.freeze({ t, locale, number, bytes, date });

    // Selettore lingua: il link porta l'URL corrente con ?lang=xx, ma il server non vede
    // la parte dopo il # (dove c'è la chiave di decifratura): la riattacchiamo qui.
    root.document.addEventListener('click', (e) => {
        const a = e.target.closest?.('[data-lang-switch] a[href]');
        if (a && root.location.hash) a.href = a.href.split('#')[0] + root.location.hash;
    });

    root.document.addEventListener('alpine:init', () => {
        root.Alpine.magic('t', () => t);
    });
})(window);

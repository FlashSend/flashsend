/**
 * FlashSend — i tuoi invii e le tue richieste, salvati SOLO in questo browser (localStorage).
 *
 * Per ogni invio si conservano il link completo (con la chiave) e il token di upload, che
 * serve a leggere la ricevuta di download e a eliminare il file prima della scadenza.
 * Per un invio interrotto si conservano anche chiave, token e un'impronta dei file scelti, il
 * minimo per riprenderlo: si cancellano appena l'invio finisce, viene annullato o scade.
 * Niente di tutto questo va al server, tranne il token quando chiedi lo stato.
 *
 * Espone window.FlashSendHistory.
 */
(function (root) {
    'use strict';

    // Traduzioni (public/js/i18n.js); senza i18n.js resta il testo italiano.
    const t = (key, replace) => (root.FlashSendI18n ? root.FlashSendI18n.t(key, replace) : key);

    const SENT = 'flashsend.sent.v1';
    const REQUESTS = 'flashsend.requests.v1';
    const PENDING = 'flashsend.pending.v1';
    const MAX = 30;

    function read(k) {
        try { return JSON.parse(root.localStorage.getItem(k) || '[]'); } catch (_) { return []; }
    }

    function write(k, list) {
        try {
            if (list.length) root.localStorage.setItem(k, JSON.stringify(list.slice(0, MAX)));
            else root.localStorage.removeItem(k);
        } catch (_) { /* privata o piena */ }
    }

    /** Elimina le voci scadute da più di un giorno. */
    function fresh(list) {
        const limit = Date.now() - 86400000;
        return list.filter((i) => !i.expires_at || new Date(i.expires_at).getTime() > limit);
    }

    /** Legge un elenco. Le voci scadute (link, chiavi e token) si cancellano davvero dal browser, non solo dalla vista. */
    function readFresh(k) {
        const raw = read(k);
        const clean = fresh(raw);
        if (clean.length !== raw.length) write(k, clean);
        return clean;
    }

    async function post(url, body) {
        const res = await fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
            body: JSON.stringify(body),
        });
        const data = await res.json().catch(() => ({}));
        if (res.status === 404) return { gone: true };
        if (!res.ok) throw new Error(data.message || t('Errore HTTP :status', { status: res.status }));
        return data;
    }

    const api = {
        /* ---------- invii ---------- */
        sent() { return readFresh(SENT); },

        addSent(item) {
            write(SENT, [item, ...api.sent().filter((i) => i.uuid !== item.uuid)]);
        },

        removeSent(uuid) {
            write(SENT, api.sent().filter((i) => i.uuid !== uuid));
        },

        /** Cancella da questo browser tutti i link, le chiavi e i token degli invii (i file restano online). */
        clearSent() {
            try { root.localStorage.removeItem(SENT); } catch (_) { /* niente da fare */ }
        },

        /** Ricevuta: { download_count, first_downloaded_at, last_downloaded_at, state, … } oppure { gone: true }. */
        status(base, uuid, token) {
            return post(`${base}/${uuid}/status`, { upload_token: token });
        },

        destroy(base, uuid, token) {
            return post(`${base}/${uuid}/delete`, { upload_token: token });
        },

        /** Link privato della ricevuta (apribile anche da un altro dispositivo). */
        receiptUrl(receiptBase, uuid, token) {
            return `${receiptBase}/${uuid}#t=${encodeURIComponent(token)}`;
        },

        /* ---------- invii interrotti, da riprendere ---------- */

        /** Esclude gli invii ancora in corso in un'altra scheda (tengono un lock con il loro uuid). */
        async pending() {
            const list = read(PENDING).filter((i) => new Date(i.resume_until).getTime() > Date.now());
            write(PENDING, list);
            if (!list.length || !root.navigator.locks) return list;
            const { held } = await root.navigator.locks.query();
            const busy = new Set(held.map((l) => l.name));
            return list.filter((i) => !busy.has(PENDING + i.uuid));
        },

        addPending(item) {
            write(PENDING, [item, ...read(PENDING).filter((i) => i.uuid !== item.uuid)]);
        },

        updatePending(uuid, changes) {
            write(PENDING, read(PENDING).map((i) => (i.uuid === uuid ? { ...i, ...changes } : i)));
        },

        removePending(uuid) {
            write(PENDING, read(PENDING).filter((i) => i.uuid !== uuid));
        },

        /** Segna l'invio come "in corso in questa scheda" finché non si chiama la funzione restituita. */
        lockPending(uuid) {
            let release = () => {};
            root.navigator.locks?.request(PENDING + uuid, () => new Promise((resolve) => { release = resolve; })).catch(() => {});
            return () => release();
        },

        /** Rinuncia a un invio interrotto: elimina da R2 le parti già caricate. */
        abortPending(base, item) {
            return post(`${base}/${item.uuid}/multipart/abort`, { upload_token: item.token }).catch(() => {});
        },

        /* ---------- richieste di file ---------- */
        requests() { return readFresh(REQUESTS); },

        addRequest(item) {
            write(REQUESTS, [item, ...api.requests().filter((i) => i.uuid !== item.uuid)]);
        },

        removeRequest(uuid) {
            write(REQUESTS, api.requests().filter((i) => i.uuid !== uuid));
        },

        clearRequests() {
            try { root.localStorage.removeItem(REQUESTS); } catch (_) { /* niente da fare */ }
        },

        /* ---------- testo ---------- */
        describe(s) {
            if (!s) return t('Stato non disponibile');
            if (s.gone) return t('Eliminato o scaduto');
            if (s.state === 'disabled') return t('Rimosso per violazione dei Termini');
            const n = s.download_count || 0;
            const when = (iso) => (root.FlashSendI18n ? root.FlashSendI18n.date(iso) : new Date(iso).toLocaleString());
            if (n === 0) return s.state === 'expired' ? t('Scaduto senza essere scaricato') : t('Non ancora scaricato');
            let text = n === 1 ? t('Scaricato 1 volta') : t('Scaricato :n volte', { n });
            if (s.last_downloaded_at) text += n === 1 ? ' ' + t('il :date', { date: when(s.last_downloaded_at) }) : ', ' + t("l'ultima il :date", { date: when(s.last_downloaded_at) });
            if (s.state === 'used_up') text += ' · ' + t('autodistrutto');
            if (s.state === 'expired') text += ' · ' + t('scaduto');
            return text;
        },
    };

    root.FlashSendHistory = api;
})(window);

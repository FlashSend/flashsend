/**
 * FlashSend — stato e metodi Alpine per scegliere più file e cartelle
 * (vista: resources/views/partials/file-picker.blade.php).
 *
 * Uso: Alpine.data('x', (cfg) => ({ ...window.FlashSendPicker(), cfg, … })).
 * Solo metodi (niente getter), così lo spread dell'oggetto non li "congela".
 * Richiede window.FileDropBundle. Espone window.FlashSendPicker.
 */
(function (root) {
    'use strict';

    // Traduzioni (public/js/i18n.js); senza i18n.js resta il testo italiano.
    const t = (key, replace) => (root.FlashSendI18n ? root.FlashSendI18n.t(key, replace) : key);

    root.FlashSendPicker = () => ({
        items: [],          // [{ file, path }]
        dragging: false,
        dragDepth: 0,

        async onDrop(e) {
            this.dragging = false;
            this.dragDepth = 0;
            try {
                this.addItems(await root.FileDropBundle.fromDataTransfer(e.dataTransfer));
            } catch (_) {
                this.addFiles(e.dataTransfer?.files);
            }
        },

        addFiles(list) {
            this.addItems(root.FileDropBundle.fromFileList(list));
        },

        addItems(list) {
            this.error = null;
            const B = root.FileDropBundle;
            const next = [...this.items, ...list];
            if (next.length > B.MAX_FILES) {
                this.error = t('Puoi inviare al massimo :max file per link: comprimili in uno .zip.', { max: B.MAX_FILES });
                return;
            }
            const total = next.reduce((s, i) => s + i.file.size, 0);
            if (total > this.cfg.maxSize) {
                this.error = t('I file superano il limite di :size in totale.', { size: this.cfg.maxSizeLabel || this.formatBytes(this.cfg.maxSize) });
                return;
            }
            if (list.length && total === 0) {
                this.error = t('I file sono vuoti.');
                return;
            }
            this.items = next;
        },

        removeItem(i) {
            this.items.splice(i, 1);
            // Possono restare solo file da 0 byte, che non si possono inviare.
            this.error = this.items.length && this.totalSize() === 0 ? t('I file sono vuoti.') : null;
        },

        clearFiles() {
            this.items = [];
            this.error = null;
            if (this.$refs.input) this.$refs.input.value = '';
        },

        totalSize() {
            return this.items.reduce((s, i) => s + i.file.size, 0);
        },

        label() {
            if (!this.items.length) return '';
            if (this.items.length === 1 && !this.items[0].path.includes('/')) return this.items[0].file.name;
            const tops = new Set(this.items.map((i) => i.path.split('/')[0]));
            if (tops.size === 1 && this.items[0].path.includes('/')) return t('Cartella “:name”', { name: [...tops][0] });
            return t(':n file', { n: this.items.length });
        },

        labelExt() {
            if (this.items.length === 1 && !this.items[0].path.includes('/')) return this.extension(this.items[0].file.name);
            return 'zip';
        },

        extension(name) {
            const ext = String(name).includes('.') ? String(name).split('.').pop() : 'file';
            return ext.slice(0, 4);
        },

        formatBytes(bytes) {
            return root.FlashSendI18n.bytes(bytes);
        },

        /* ---------------- Avvisi prima dell'invio (partials/upload-notices) ---------------- */

        /** cfg.space arriva dal server solo quando il limite di caricamenti è vicino; dopo l'azzeramento non vale più. */
        spaceLow() {
            // Leggere items fa rivalutare l'avviso a ogni scelta di file, anche in una scheda aperta da ieri.
            return this.items.length >= 0 && !!this.cfg.space && Date.now() < Date.parse(this.cfg.space.until);
        },
        /** I file scelti non ci stanno. Un invio da riprendere ha già il suo posto. */
        spaceTooSmall() {
            if (!this.spaceLow() || (this.pending || []).some((p) => p.fingerprint === this.chosen)) return false;
            return this.totalSize() > this.cfg.space.left;
        },
        spaceNotice() {
            if (!this.spaceLow()) return '';
            const { left, resets } = this.cfg.space;
            const data = { left: this.formatBytes(left), size: this.formatBytes(this.totalSize()), date: resets };
            if (left <= 0) return t('Il sito ha raggiunto il limite di caricamenti. Il conteggio riparte il :date.', data);
            if (this.spaceTooSmall()) return t('I file scelti (:size) superano quanto resta del limite di caricamenti del sito (:left). Togline qualcuno oppure riprova dal :date.', data);
            return t('Il sito è vicino al suo limite di caricamenti: restano :left. Il conteggio riparte il :date.', data);
        },
        /** Invio lungo da un telefono: se lo schermo si spegne il browser può sospendere la pagina. */
        phoneNotice() {
            return this.totalSize() > 1024 ** 3 && typeof root.matchMedia === 'function' && root.matchMedia('(hover: none) and (pointer: coarse)').matches;
        },

        /* Testi e gestori per la vista: la build CSP di Alpine non accetta più istruzioni
           in un attributo, template literal né assegnazioni a elementi del DOM. */
        dragEnter() {
            this.dragDepth++;
            this.dragging = true;
        },
        dragLeave() {
            if (--this.dragDepth <= 0) {
                this.dragDepth = 0;
                this.dragging = false;
            }
        },
        noop() {},
        pickFiles(e) {
            this.addFiles(e.target.files);
            e.target.value = '';
        },
        openFolderPicker() {
            this.$refs.folderInput.click();
        },
        filesCountLabel() {
            return ' · ' + t(':n file, arriveranno in un unico link', { n: this.items.length });
        },
        removeLabel(it) {
            return t('Rimuovi :name', { name: it.path });
        },
    });
})(window);

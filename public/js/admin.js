/* Area admin: conferme con finestra, selezione multipla, aggiornamento della panoramica, QR del secondo fattore. */
(function () {
    'use strict';

    // Conferma: <form data-confirm="testo">. Senza JavaScript il server rifiuta, perché manca "confirm".
    function ask(text, danger) {
        return new Promise(function (resolve) {
            var dialog = document.getElementById('confirm-dialog');
            dialog.querySelector('[data-text]').textContent = text;
            var ok = dialog.querySelector('[value="ok"]');
            ok.className = ok.dataset.base + ' ' + (danger ? 'bg-rose-500 hover:bg-rose-400' : 'bg-indigo-500 hover:bg-indigo-400');
            dialog.returnValue = '';
            dialog.addEventListener('close', function () { resolve(dialog.returnValue === 'ok'); }, { once: true });
            dialog.showModal();
        });
    }

    document.addEventListener('submit', function (event) {
        var form = event.target;
        var button = event.submitter;
        var text = (button && button.dataset.confirm) || form.dataset.confirm;
        if (!text) return;

        event.preventDefault();
        var count = document.querySelectorAll('[data-select]:checked').length;
        ask(text.replace(':n', count), form.dataset.danger !== undefined || (button && button.dataset.danger !== undefined)).then(function (yes) {
            if (!yes) return;
            var fields = { confirm: '1' };
            if (button && button.name) fields[button.name] = button.value;
            Object.keys(fields).forEach(function (name) {
                var input = document.createElement('input');
                input.type = 'hidden';
                input.name = name;
                input.value = fields[name];
                form.appendChild(input);
            });
            form.submit();
        });
    });

    // Selezione multipla nella tabella dei link.
    function refreshSelection() {
        var bar = document.querySelector('[data-bulk]');
        if (!bar) return;
        var boxes = document.querySelectorAll('[data-select]');
        var count = document.querySelectorAll('[data-select]:checked').length;
        bar.querySelector('[data-count]').textContent = count;
        bar.querySelectorAll('button').forEach(function (b) { b.disabled = count === 0; });
        var all = document.querySelector('[data-select-all]');
        all.checked = count > 0 && count === boxes.length;
        all.indeterminate = count > 0 && count < boxes.length;
    }
    document.addEventListener('change', function (event) {
        if (event.target.matches('[data-select-all]')) {
            document.querySelectorAll('[data-select]').forEach(function (box) { box.checked = event.target.checked; });
        }
        if (event.target.matches('[data-select], [data-select-all]')) refreshSelection();
    });

    // Panoramica: riquadri aggiornati ogni 30 secondi, solo con la scheda in primo piano.
    var live = document.querySelector('[data-live]');
    if (live) {
        setInterval(function () {
            if (document.hidden || live.contains(document.activeElement) || document.querySelector('dialog[open]')) return;
            fetch(live.dataset.live, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                .then(function (response) {
                    if (response.status === 401 || response.redirected) return location.reload(); // sessione scaduta: porta al login
                    return response.ok ? response.text().then(function (html) { live.innerHTML = html; }) : null;
                })
                .catch(function () { /* si riprova al giro dopo */ });
        }, 30000);
    }

    var qr = document.querySelector('[data-qr]');
    if (qr && window.qrcode) {
        var code = window.qrcode(0, 'M');
        code.addData(qr.dataset.qr);
        code.make();
        qr.innerHTML = code.createSvgTag({ cellSize: 5, margin: 12, scalable: true });
    }

    refreshSelection();
})();

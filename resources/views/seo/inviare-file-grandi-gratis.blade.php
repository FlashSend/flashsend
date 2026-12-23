<x-seo-page :page="$page" :slug="$slug" :related="$related" :faqs="[
    ['Quanto pesa al massimo un file che posso inviare?', 'Fino a 30 GB per invio. Puoi scegliere anche più file o intere cartelle insieme: arrivano tutti nello stesso link.'],
    ['Devo creare un account?', 'No. Né tu né chi riceve il file dovete registrarvi o lasciare un indirizzo email.'],
    ['Per quanto tempo resta disponibile il file?', 'Scegli tu: 1, 3, 7, 15 o 30 giorni (se lo spazio del sito è quasi pieno, solo 1 o 3). Alla scadenza il file viene cancellato in automatico dal server. Fanno eccezione i file disattivati dopo una segnalazione di abuso, di cui possiamo conservare la copia cifrata.'],
    ['C\'è un limite di caricamento giornaliero?', 'Sì: puoi caricare fino a 30 GB al giorno dalla stessa connessione, e il servizio nel complesso accetta al massimo '.\App\Services\TrafficCap::label().'. '.(\App\Services\TrafficCap::monthly() ? 'Il primo limite si azzera a mezzanotte, il secondo a inizio mese.' : 'I limiti si azzerano a mezzanotte, ora italiana.').''],
    ['Il destinatario deve installare qualcosa?', 'No. Apre il link nel browser e scarica il file. Per file oltre qualche GB conviene usare Chrome o Edge da computer, che salvano il file direttamente su disco.'],
]">
    <x-slot:lead>Un video del matrimonio, l'export di un progetto, una cartella di foto in RAW: carichi il file, copi il link e lo mandi a chi vuoi. Niente account, niente abbonamento.</x-slot:lead>

    <h2>Come inviare un file grande in tre passaggi</h2>
    <ol>
        <li><strong>Scegli i file</strong> dalla <a href="{{ route('home') }}">pagina di invio</a>, trascinandoli o sfogliando le cartelle: anche più file o cartelle intere, fino a 30 GB in totale.</li>
        <li><strong>Imposta le opzioni</strong>: scadenza da 1 a 30 giorni, numero massimo di download e, se vuoi, una password.</li>
        <li><strong>Copia il link</strong> e incollalo dove ti serve: email, WhatsApp, Telegram, Slack. C'è anche un QR code da inquadrare con il telefono.</li>
    </ol>

    <h2>Perché è gratis e senza registrazione</h2>
    <p>Il servizio è pensato per una cosa sola: spostare un file da una persona all'altra. Non c'è un archivio permanente da gestire, non ci sono cartelle condivise o profili. Per questo non serve un account: il file resta online solo per il tempo che scegli e poi viene eliminato.</p>

    <h2>Il file viene cifrato prima di partire</h2>
    <p>Prima del caricamento il tuo browser cifra il file con <strong>AES-256-GCM</strong>. La chiave per decifrarlo finisce solo nel link che condividi, dopo il simbolo <code>#</code>, una parte dell'indirizzo che i browser non inviano mai al server. Sul nostro server e sullo storage arriva soltanto un blocco di dati illeggibile, e anche il nome del file viene cifrato.</p>
    <p>Se vuoi sapere tutti i dettagli, li trovi nella pagina su <a href="{{ route('seo.crittografia-end-to-end') }}">come funziona la crittografia end-to-end</a>.</p>

    <h2>Cosa puoi fare e cosa no</h2>
    <table>
        <thead><tr><th>Funzione</th><th>Disponibile</th></tr></thead>
        <tbody>
            <tr><td>File fino a 30 GB</td><td>Sì</td></tr>
            <tr><td>Nessun account per chi invia e per chi riceve</td><td>Sì</td></tr>
            <tr><td>Cifratura end-to-end nel browser</td><td>Sì</td></tr>
            <tr><td>Pausa e ripresa di invio e download</td><td>Sì</td></tr>
            <tr><td>Password e limite di download</td><td>Sì, facoltativi</td></tr>
            <tr><td>Scadenza</td><td>1, 3, 7, 15 o 30 giorni</td></tr>
            <tr><td>Più file e cartelle nello stesso invio</td><td>Sì</td></tr>
            <tr><td>Anteprima nel browser di foto, PDF, video e audio</td><td>Sì, fino a 100 MB</td></tr>
            <tr><td>Ricevuta di download (se e quando è stato scaricato)</td><td>Sì</td></tr>
            <tr><td>Pubblicità</td><td>Nessuna</td></tr>
            <tr><td>Archivio permanente dei file</td><td>No: è un servizio di trasferimento, non un cloud</td></tr>
        </tbody>
    </table>

    <h2>Consigli per i file molto grandi</h2>
    <ul>
        <li><strong>Usa una connessione stabile</strong>: il file viaggia in blocchi da 50 MB e se la rete cade l'invio riparte da solo da dove era arrivato. Puoi anche metterlo in pausa. Se chiudi la pagina lo riprendi dallo stesso browser entro {{ (int) config('filedrop.pending_ttl_hours') }} ore dall'inizio, scegliendo di nuovo lo stesso file.</li>
        <li><strong>Trascina direttamente le cartelle</strong>: la struttura resta com'è e il destinatario può scaricare tutto insieme in uno .zip creato nel suo browser.</li>
        <li><strong>Avvisa chi riceve</strong> che per file di molti GB conviene scaricare da computer con Chrome o Edge. Il download si può mettere in pausa e riprendere, ma la pagina deve restare aperta.</li>
    </ul>
</x-seo-page>

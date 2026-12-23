<x-seo-page :page="$page" :slug="$slug" :related="$related" :faqs="[
    ['Cosa vuol dire «zero-knowledge»?', 'Che il servizio non conosce il contenuto dei file che conserva: riceve solo dati cifrati e non ha la chiave per decifrarli.'],
    ['Se la chiave è nel link, chi ha il link può aprire il file?', 'Sì, il link completo è la chiave. Per questo puoi aggiungere una password e un limite di download, e conviene condividerlo solo con il destinatario.'],
    ['Perché la parte dopo il # non arriva al server?', 'È il «frammento» dell\'indirizzo: per standard i browser lo usano solo localmente e non lo includono nelle richieste al server.'],
    ['La password serve anche a cifrare il file?', 'No. La password (almeno 8 caratteri, con lettere e numeri) è un controllo in più fatto dal server prima di consegnare il file cifrato, e dopo troppi tentativi sbagliati il download si blocca per un tempo crescente. La cifratura usa la chiave casuale contenuta nel link.'],
    ['Posso recuperare un file se perdo il link?', 'No. La chiave esiste solo nel link: senza di essa nessuno, noi compresi, può decifrare il file.'],
]">
    <x-slot:lead>«Crittografia end-to-end» è una frase che usano in tanti. Qui spieghiamo cosa succede davvero al tuo file, passo per passo, e cosa resta visibile a noi.</x-slot:lead>

    <h2>Due tipi di «sicuro»</h2>
    <p>Molti servizi di trasferimento cifrano il file <strong>durante il viaggio</strong> (HTTPS) e <strong>sui loro dischi</strong>. È utile, ma le chiavi le tiene il servizio: tecnicamente può aprire i file, e può essere obbligato a farlo.</p>
    <p>Con la cifratura end-to-end il file viene cifrato <strong>sul tuo dispositivo</strong>, prima di partire, e decifrato <strong>sul dispositivo di chi lo riceve</strong>. In mezzo, server compreso, c'è solo un blocco di dati illeggibile.</p>

    <h2>Cosa succede al tuo file, passo per passo</h2>
    <ol>
        <li><strong>Generazione della chiave.</strong> Quando scegli il file, il browser crea una chiave casuale a 256 bit con le API crittografiche integrate (Web Crypto). La chiave non lascia il tuo dispositivo.</li>
        <li><strong>Cifratura del nome.</strong> Nome e tipo del file vengono cifrati, e se invii più file anche il loro elenco: il server non sa nemmeno come si chiamano né quanti sono.</li>
        <li><strong>Cifratura a blocchi.</strong> Il file viene diviso in blocchi da 50 MB. Ogni blocco è cifrato con <strong>AES-256-GCM</strong>, con un vettore di inizializzazione diverso per ogni blocco. GCM aggiunge anche un codice di autenticazione: se qualcuno modifica anche un solo byte, la decifratura fallisce invece di restituire un file alterato.</li>
        <li><strong>Ordine protetto.</strong> Ogni blocco porta con sé il proprio numero e un segnale di «ultimo blocco», legati alla cifratura. Così non si possono scambiare, togliere o troncare blocchi senza che il destinatario se ne accorga.</li>
        <li><strong>Caricamento.</strong> I blocchi cifrati vengono caricati direttamente sullo storage (Cloudflare R2) tramite indirizzi firmati e temporanei.</li>
        <li><strong>Il link.</strong> Ottieni un link del tipo <code>/t/codice#key=…</code>. La chiave sta dopo il <code>#</code>, nel frammento dell'indirizzo, che i browser non inviano mai al server.</li>
        <li><strong>Download.</strong> Chi apre il link scarica i blocchi cifrati e il suo browser li decifra uno alla volta, verificando l'integrità di ciascuno.</li>
    </ol>

    <h2>Cosa vediamo noi, e cosa no</h2>
    <table>
        <thead><tr><th>Vediamo</th><th>Non vediamo</th></tr></thead>
        <tbody>
            <tr><td>La dimensione del file cifrato</td><td>Il contenuto del file</td></tr>
            <tr><td>Quando è stato caricato e quando scade</td><td>Il nome e il tipo del file</td></tr>
            <tr><td>Quante volte e quando è stato scaricato</td><td>La chiave di decifratura</td></tr>
            <tr><td>Se è protetto da password (la password arriva su HTTPS solo per essere controllata)</td><td>La password salvata: conserviamo solo un hash</td></tr>
            <tr><td>L'indirizzo IP di chi carica e di chi scarica, per i limiti giornalieri e contro gli abusi: resta nel registro di sicurezza per {{ config('admin.security_log_days', 30) }} giorni, poi si cancella (di più solo per i file conservati dopo una segnalazione di abuso)</td><td>Chi è il destinatario</td></tr>
        </tbody>
    </table>

    <h2>I limiti, detti chiaramente</h2>
    <ul>
        <li><strong>Il link è la chiave.</strong> Chiunque abbia il link completo può aprire il file. Aggiungi una password se il link può finire nelle mani sbagliate.</li>
        <li><strong>Niente recupero.</strong> Se perdi il link, il file è perso: non abbiamo una copia della chiave.</li>
        <li><strong>Il codice gira nel browser.</strong> Ti fidi del codice JavaScript che la pagina carica. Il codice di cifratura è leggibile da chiunque nella pagina stessa, le librerie sono servite dal nostro dominio (nessun CDN esterno) e puoi controllarne le impronte nella pagina <a href="{{ route('security') }}">Sicurezza</a>.</li>
    </ul>

    <p>Vuoi provarlo? <a href="{{ route('home') }}">Invia un file</a> e guarda l'indirizzo del link: la chiave è tutta lì, dopo il <code>#</code>.</p>
</x-seo-page>

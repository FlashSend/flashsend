{{-- Dati su SwissTransfer controllati a dicembre 2026 sulle pagine collegate in fondo: ricontrollali prima di cambiarli. --}}
<x-seo-page :page="$page" :slug="$slug" :related="$related" :faqs="[
    ['SwissTransfer è sicuro?', 'Cifra i file durante il trasferimento e sui suoi server, in Svizzera, e dichiara di non analizzarne il contenuto. Dichiara anche che non si tratta di cifratura end-to-end: la differenza è che lì devi fidarti del servizio, qui la chiave resta nel link.'],
    ['SwissTransfer richiede la registrazione?', 'No, non serve un account. Per inviare chiede però il tuo indirizzo email e lo verifica con un codice, una sola volta per dispositivo.'],
    ['FlashSend è anonimo?', 'No. Non chiediamo nome, email o account, ma l\'indirizzo IP resta nel registro di sicurezza, di norma per 30 giorni.'],
    ['Quale accetta i file più grandi?', 'SwissTransfer: 50 GB per invio, contro i 30 GB di FlashSend.'],
    ['Se perdo il link, posso recuperare il file?', 'Con FlashSend no: la chiave è solo nel link e nessuno può ricostruirla. È il prezzo della cifratura end-to-end.'],
]">
    <x-slot:lead>In breve: per i file normali SwissTransfer è un'ottima scelta, spesso migliore. Se il contenuto non deve poterlo leggere nessun altro, nemmeno il servizio, usa {{ config('filedrop.brand') }}.</x-slot:lead>

    <h2>Le differenze</h2>
    <table>
        <thead><tr><th></th><th>{{ config('filedrop.brand') }}</th><th>SwissTransfer gratis</th></tr></thead>
        <tbody>
            <tr><td>Cifratura end-to-end</td><td><strong>Sì</strong></td><td>No: in transito e sui server</td></tr>
            <tr><td>Email di chi invia</td><td><strong>Non richiesta</strong></td><td>Richiesta, con codice di verifica</td></tr>
            <tr><td>Account</td><td>Non serve</td><td>Non serve</td></tr>
            <tr><td>Dimensione per invio</td><td>30 GB</td><td><strong>50 GB</strong></td></tr>
            <tr><td>Durata</td><td>Da 1 a 30 giorni</td><td>Da 1 a 30 giorni</td></tr>
            <tr><td>Password</td><td>Facoltativa</td><td>Facoltativa</td></tr>
            <tr><td>Limite di download</td><td>Facoltativo, da 1 a 50</td><td>Da 1 a 250</td></tr>
            <tr><td>Email al destinatario</td><td>No, mandi tu il link</td><td><strong>Sì, se vuoi</strong></td></tr>
            <tr><td>App per telefono</td><td>No, si usa dal browser</td><td><strong>iOS e Android</strong></td></tr>
            <tr><td>Chi lo gestisce</td><td>Un progetto piccolo e recente</td><td><strong>Infomaniak, azienda svizzera nota</strong></td></tr>
        </tbody>
    </table>

    <h2>Quando scegliere SwissTransfer</h2>
    <ul>
        <li>Il file supera i 30 GB.</li>
        <li>Vuoi che sia il servizio a mandare l'email al destinatario.</li>
        <li>Preferisci un'azienda conosciuta, con server propri in Svizzera, e il contenuto non è delicato.</li>
    </ul>

    <h2>Quando scegliere {{ config('filedrop.brand') }}</h2>
    <ul>
        <li><strong>Il contenuto è riservato</strong>: contratti, referti, documenti d'identità, lavori non ancora pubblicati. Il file viene cifrato nel tuo browser e noi non possiamo aprirlo.</li>
        <li><strong>Non vuoi lasciare la tua email</strong>: superi la verifica anti-bot, carichi e copi il link.</li>
        <li><strong>Devi ricevere documenti</strong>: <a href="{{ route('requests.create') }}">crei un link</a>, l'altra persona carica i file cifrati e li apri solo tu.</li>
    </ul>

    <h2>Cosa cambia con la cifratura end-to-end</h2>
    <p>Quando un servizio cifra i file «in transito e sui server», li protegge da chi intercetta la connessione o ruba un disco. Le chiavi però le gestisce il servizio. Non significa che legga i tuoi file: SwissTransfer dichiara di non farlo. Significa che devi fidarti.</p>
    <p>Con la cifratura end-to-end la chiave nasce nel tuo browser e resta nel link, dopo il <code>#</code>. Al server arrivano solo dati illeggibili. Una parte di fiducia serve comunque, perché il codice della pagina lo mandiamo noi: nella pagina <a href="{{ route('security') }}">Sicurezza</a> spieghiamo come controllarlo e quali sono i limiti.</p>

    <h2>Da dove vengono questi dati</h2>
    <p>Li abbiamo controllati a dicembre 2026 sul <a href="https://www.swisstransfer.com/it" target="_blank" rel="noopener noreferrer">sito di SwissTransfer</a> e nella <a href="https://www.infomaniak.com/it/assistenza/faq/2557/invia-file-tramite-swisstransfer-infomaniak" target="_blank" rel="noopener noreferrer">guida di Infomaniak</a>. Possono cambiare: prima di decidere dai un'occhiata alle loro pagine. {{ config('filedrop.brand') }} non è collegato a SwissTransfer o Infomaniak.</p>
</x-seo-page>

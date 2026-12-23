<x-seo-page :page="$page" :slug="$slug" :related="$related" :request="true" :faqs="[
    ['Voi potete vedere i miei referti?', 'No. Vengono cifrati nel tuo browser prima di partire e la chiave sta solo nel link. Non vediamo il contenuto né i nomi dei file.'],
    ['Posso mandare radiografie, TAC e risonanze?', 'Sì. Se le hai su CD o DVD puoi trascinare tutta la cartella, fino a 30 GB. Il medico la scarica così com\'è e la apre con il suo programma: nel browser l\'anteprima funziona solo per foto, PDF, video e audio.'],
    ['Per quanto tempo restano online?', 'Da 1 a 30 giorni, a tua scelta, poi si cancellano da soli. Fanno eccezione i file disattivati dopo una segnalazione di abuso, di cui possiamo conservare la copia cifrata. Con la ricevuta puoi anche eliminarli prima.'],
    ['Uno studio medico può usarlo per mandare referti ai pazienti?', 'Deve valutarlo lui. Chi cura i pazienti ha obblighi precisi sui dati sanitari, e la cifratura da sola non basta a rispettarli. Questa guida è pensata per chi invia i propri documenti.'],
    ['L\'invio è anonimo?', 'No. Non chiediamo nome o email, ma l\'indirizzo IP resta nel registro di sicurezza, di norma per 30 giorni.'],
]">
    <x-slot:lead>Un secondo parere, uno specialista lontano, un familiare che ti aiuta: a volte un referto va mandato in fretta. Ecco come farlo senza lasciarlo in giro tra email e chat.</x-slot:lead>

    <h2>Prima di tutto: serve davvero inviarlo?</h2>
    <p>Chiedi al medico se può già vedere il referto nel tuo Fascicolo Sanitario Elettronico, o se la struttura ha un suo portale. In quel caso non devi mandare niente. Se invece il file lo devi consegnare tu, continua a leggere.</p>

    <h2>Cosa succede a un referto mandato in chat o per email</h2>
    <p>Resta nella cronologia della conversazione, nella galleria del telefono, nella posta inviata e nei backup, sia da te sia da chi lo riceve. Anche se la chat è cifrata, dopo anni il referto è ancora lì. Un link che scade evita che la copia di passaggio rimanga in giro.</p>

    <h2>Come inviare un referto</h2>
    <ol>
        <li>Apri la <a href="{{ route('home') }}">pagina di invio</a> e scegli i file. Più esami possono stare nello stesso link.</li>
        <li>Scegli la scadenza: 1 giorno se il medico li scarica subito, 3 o 7 giorni se non sei sicuro. Per dati così delicati conviene non andare oltre il necessario.</li>
        <li>Attiva la <strong>password</strong>: per i dati sulla salute vale sempre la pena.</li>
        <li>Manda il link al medico e la password con un altro mezzo, per esempio al telefono.</li>
        <li>Guarda la ricevuta di download per sapere se il file è stato scaricato.</li>
    </ol>

    <h2>Radiografie, TAC e risonanze</h2>
    <p>Le immagini arrivano spesso su un disco con molte cartelle e pesano troppo per un'email. Copia tutto il contenuto del disco in una cartella e trascinala: {{ config('filedrop.brand') }} mantiene la struttura, che serve al programma del medico per aprirle. Una foto dello schermo invece perde dettagli e può non bastare.</p>

    <h2>Controlla di mandare solo quello che serve</h2>
    <ul>
        <li>Invia solo gli esami richiesti, non tutta la tua storia clinica.</li>
        <li>Controlla due volte il numero o l'indirizzo a cui mandi il link.</li>
        <li>Se il referto è di un'altra persona, chiedile prima il permesso.</li>
        <li>Conserva l'originale: la copia online sparisce e non si può recuperare.</li>
    </ul>

    <h2>I limiti, detti chiaramente</h2>
    <p>Noi non possiamo aprire i file, ma chi ha il link completo sì, se non c'è una password. Dopo il download la copia è sul dispositivo di chi l'ha ricevuta. Il link non è adatto alle emergenze: se è urgente, chiama il medico.</p>
    <p>Per saperne di più leggi <a href="{{ route('security') }}">cosa vede il nostro server e cosa no</a>.</p>
</x-seo-page>

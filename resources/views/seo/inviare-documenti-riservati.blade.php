<x-seo-page :page="$page" :slug="$slug" :related="$related" :faqs="[
    ['Voi potete leggere i miei documenti?', 'No. Il file viene cifrato nel tuo browser e la chiave resta nel link, che non ci viene mai inviato. Sul server ci sono solo dati cifrati, nome del file compreso.'],
    ['Cosa succede se qualcuno intercetta il link?', 'Chi ha il link completo può scaricare il file. Per questo conviene aggiungere una password, mandata per un altro canale, e un limite di download.'],
    ['Quando viene cancellato il file?', 'Alla scadenza che scegli, da 1 a 30 giorni dopo l\'invio. Se imposti un numero massimo di download, il link smette di funzionare appena viene raggiunto e il file viene eliminato poco dopo. Fanno eccezione i file disattivati dopo una segnalazione di abuso, di cui possiamo conservare la copia cifrata.'],
    ['Posso usarlo per documenti di lavoro?', 'Sì, è adatto a consegne puntuali come contratti, bilanci o documenti per il commercialista. Non è un archivio: i file non restano online.'],
    ['Che cifratura usate?', 'AES-256-GCM, tramite le API crittografiche integrate nel browser (Web Crypto). Il file è diviso in blocchi da 50 MB, ognuno cifrato e autenticato.'],
]">
    <x-slot:lead>Un contratto, una busta paga, la copia di un documento d'identità: file che non vorresti lasciare in giro nelle email o nelle chat. Ecco come inviarli riducendo i rischi.</x-slot:lead>

    <h2>Il problema degli allegati</h2>
    <p>Un allegato email resta nella casella di chi invia, di chi riceve e spesso nei backup dei provider, anche per anni. Se una di queste caselle viene violata, il documento è lì. Lo stesso vale per molte chat e per i servizi di trasferimento che conservano i file in chiaro sui loro server.</p>

    <h2>Tre protezioni che puoi combinare</h2>
    <h3>1. Cifratura end-to-end</h3>
    <p>Il documento viene cifrato nel tuo browser prima di partire. La chiave sta solo nel link che condividi, dopo il simbolo <code>#</code>: è una parte dell'indirizzo che i browser non trasmettono al server. Noi conserviamo un file che non possiamo aprire.</p>
    <h3>2. Password</h3>
    <p>Aggiungi una password e comunicala al destinatario con un mezzo diverso dal link, per esempio a voce o con un SMS. Chi trova il link per caso non riesce a scaricare il file. La password deve avere almeno 8 caratteri, con lettere e numeri, e dopo troppi tentativi sbagliati il download si blocca per un tempo crescente.</p>
    <h3>3. Scadenza e limite di download</h3>
    <p>Imposta la scadenza a 1 giorno e il limite a 1 download: dopo che il destinatario l'ha scaricato, il file non è più disponibile per nessun altro.</p>

    <h2>Come fare, passo per passo</h2>
    <ol>
        <li>Apri la <a href="{{ route('home') }}">pagina di invio</a> e scegli il documento. Se sono più file puoi selezionarli insieme: arrivano in un unico link.</li>
        <li>Imposta scadenza <strong>1 giorno</strong>, download massimi <strong>1</strong> e attiva la <strong>password</strong>.</li>
        <li>Carica il file e copia il link.</li>
        <li>Manda il link per email o chat, e la password per un altro canale.</li>
    </ol>

    <h2>Cosa non può fare nessun servizio</h2>
    <p>Una volta che il destinatario ha scaricato il documento, la copia sul suo dispositivo è sotto la sua responsabilità. E se perdi il link, il file non si può recuperare: la chiave non è conservata da nessuna parte. Sono i limiti onesti di un sistema in cui solo tu e il destinatario avete la chiave.</p>
    <p>Per capire nel dettaglio cosa succede al file, leggi <a href="{{ route('seo.crittografia-end-to-end') }}">come funziona la crittografia end-to-end</a>.</p>
</x-seo-page>

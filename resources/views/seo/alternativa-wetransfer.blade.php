<x-seo-page :page="$page" :slug="$slug" :related="$related" :faqs="[
    ['È davvero gratis?', 'Sì. Non c\'è un piano a pagamento, non serve un account e non ci sono pubblicità. I limiti sono 30 GB per invio e 30 GB al giorno dalla stessa connessione; in totale il servizio accetta fino a '.\App\Services\TrafficCap::label().'.'],
    ['Posso inviare più file insieme come su WeTransfer?', 'Sì. Puoi scegliere più file o intere cartelle: arrivano in un unico link e chi li riceve li scarica uno per uno oppure tutti insieme in uno .zip creato nel suo browser.'],
    ['Il destinatario riceve un\'email?', 'No. Non chiediamo indirizzi email: ricevi un link e lo mandi tu, dove preferisci. Così non serve fidarsi di noi con i contatti di nessuno.'],
    ['Cosa vuol dire che la cifratura è fatta nel browser?', 'Che il file viene cifrato sul tuo computer prima di partire, e la chiave resta solo nel link. Il server conserva dati che non può leggere.'],
    ['Per quanto tempo resta online il file?', 'Da 1 a 30 giorni, a tua scelta. Poi viene cancellato in automatico. Fanno eccezione i file disattivati dopo una segnalazione di abuso, di cui possiamo conservare la copia cifrata.'],
]">
    <x-slot:lead>Se ti serve mandare un file pesante senza registrarti e senza che il servizio possa leggerlo, ecco come funziona questa alternativa e in cosa è diversa.</x-slot:lead>

    <h2>Perché cercare un'alternativa a WeTransfer</h2>
    <p>WeTransfer resta comodo, ma negli ultimi anni il piano gratuito è diventato più stretto: a dicembre 2026 il loro <a href="https://wetransfer.com/help-center/subscriptions/plan-limits" target="_blank" rel="noopener noreferrer">centro assistenza</a> indica al massimo 10 invii o 3 GB in tutto ogni 30 giorni. I limiti cambiano nel tempo, quindi controllali sul loro sito. Molti cercano un'alternativa per due motivi: <strong>mandare file più grandi senza pagare</strong> e <strong>sapere chi può leggere i propri file</strong>.</p>

    <h2>Le differenze, in breve</h2>
    <table>
        <thead><tr><th></th><th>{{ config('filedrop.brand') }}</th></tr></thead>
        <tbody>
            <tr><td>Dimensione massima per invio</td><td>30 GB, gratis</td></tr>
            <tr><td>Account</td><td>Non serve, né per inviare né per ricevere</td></tr>
            <tr><td>Indirizzo email</td><td>Non richiesto: condividi tu il link</td></tr>
            <tr><td>Cifratura</td><td>End-to-end, fatta nel browser prima del caricamento</td></tr>
            <tr><td>Chi può leggere il file</td><td>Solo chi ha il link completo</td></tr>
            <tr><td>Scadenza</td><td>Da 1 a 30 giorni, a tua scelta</td></tr>
            <tr><td>Password e limite di download</td><td>Sì, facoltativi</td></tr>
            <tr><td>Più file in un invio</td><td>Sì, anche cartelle intere</td></tr>
            <tr><td>Anteprima nel browser</td><td>Foto, PDF, video e audio fino a 100 MB</td></tr>
            <tr><td>Ricevuta di download</td><td>Sì: vedi se e quando il file è stato scaricato</td></tr>
        </tbody>
    </table>

    <h2>La differenza che conta: chi ha la chiave</h2>
    <p>Quasi tutti i servizi di trasferimento dicono di essere «sicuri» perché usano HTTPS durante il caricamento e cifrano i dischi dei loro server. Funziona contro chi intercetta la connessione, ma il servizio stesso conserva le chiavi e quindi <strong>può leggere i tuoi file</strong>, o consegnarli se qualcuno lo chiede.</p>
    <p>Qui è diverso: il file viene cifrato nel tuo browser con AES-256-GCM e la chiave viaggia solo dentro il link, dopo il <code>#</code>. Quella parte dell'indirizzo non viene mai inviata al server. Noi conserviamo dati cifrati e non abbiamo modo di aprirli. Lo stesso vale per nomi e tipi dei file.</p>
    <p>Il rovescio della medaglia è onesto da dire: <strong>se perdi il link, il file non si può recuperare</strong>, perché la chiave non ce l'ha nessun altro.</p>

    <h2>Quando WeTransfer resta la scelta migliore</h2>
    <ul>
        <li>Se devi inviare più di 30 GB in un solo invio, con un piano a pagamento.</li>
        <li>Se vuoi che sia il servizio a mandare l'email al destinatario.</li>
        <li>Se il file deve restare online più di 30 giorni, con un piano a pagamento.</li>
    </ul>
    <p>In tutti gli altri casi, soprattutto per file grandi o riservati, puoi <a href="{{ route('home') }}">provare a inviare un file adesso</a>: ci vogliono pochi secondi.</p>
</x-seo-page>

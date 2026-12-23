<x-seo-page :page="$page" :slug="$slug" :related="$related" :request="true" :faqs="[
    ['L\'avvocato deve registrarsi o installare qualcosa?', 'No. Apre il link nel browser e scarica i documenti. Non servono account, email o programmi.'],
    ['Voi potete leggere i documenti?', 'No. Vengono cifrati nel tuo browser e la chiave sta solo nel link, in una parte che i browser non inviano al server. Vediamo solo dati illeggibili, la dimensione e le date.'],
    ['Posso sapere se li ha scaricati?', 'Sì. La ricevuta di download, nella pagina da cui hai inviato, mostra se e quando il file è stato scaricato. Non dice chi lo ha fatto e non ha valore legale di notifica.'],
    ['Un link sostituisce la PEC?', 'No. Serve a consegnare file, non a dimostrare con valore legale invio e ricezione. Se ti serve quella prova, usa la PEC o il canale che ti indica l\'avvocato.'],
    ['L\'invio è anonimo?', 'No. Non chiediamo nome o email, ma l\'indirizzo IP resta nel registro di sicurezza, di norma per 30 giorni.'],
]">
    <x-slot:lead>Contratti, verbali, chat esportate, foto: spesso sono file pesanti, e quasi sempre sono file che nessun altro dovrebbe leggere. Ecco come mandarli con un link cifrato.</x-slot:lead>

    <h2>Perché non un semplice allegato</h2>
    <p>Un allegato resta nella tua posta inviata, nella casella dello studio e nei rispettivi backup, spesso per anni. Se una delle due caselle viene violata, i documenti sono lì. E se devi mandare un video o centinaia di pagine scansionate, l'email di solito li rifiuta perché pesano troppo.</p>
    <p>Con un link cifrato nella posta resta solo un indirizzo che dopo la scadenza che hai scelto non porta più a niente.</p>

    <h2>Come inviare i documenti</h2>
    <ol>
        <li><strong>Metti tutto in una cartella</strong> con nomi chiari, per esempio <code>01 contratto</code>, <code>02 lettera di disdetta</code>. La struttura resta uguale per chi riceve.</li>
        <li><strong>Trascina la cartella</strong> nella <a href="{{ route('home') }}">pagina di invio</a>. Puoi arrivare a 30 GB.</li>
        <li><strong>Attiva la password</strong> e scegli la scadenza. Con 7 giorni lo studio ha il tempo di scaricare anche se è in udienza.</li>
        <li><strong>Manda il link per email</strong> e comunica la password a voce o con un SMS.</li>
        <li><strong>Controlla la ricevuta</strong>: quando vedi che i file sono stati scaricati, puoi eliminarli subito senza aspettare la scadenza.</li>
    </ol>

    <h2>Se sei tu l'avvocato</h2>
    <p>Puoi fare il contrario: <a href="{{ route('requests.create') }}">crea una richiesta</a>, scrivi cosa ti serve e manda il link al cliente. Lui carica i documenti senza registrarsi, e solo la tua casella privata può aprirli. Tre cose da sapere:</p>
    <ul>
        <li>il link accetta file per {{ implode(', ', array_slice(config('filedrop.request_expiry_days'), 0, -1)) }} o {{ last(config('filedrop.request_expiry_days')) }} giorni, a tua scelta;</li>
        <li>ogni invio ricevuto si cancella {{ (int) config('filedrop.default_expiry_days') }} giorni dopo il caricamento, quindi scaricalo in tempo;</li>
        <li>salva il link della casella: contiene la tua chiave, e se lo perdi nessuno può recuperare i file.</li>
    </ul>

    <h2>Conserva sempre gli originali</h2>
    <p>{{ config('filedrop.brand') }} serve a consegnare, non ad archiviare. Tieni gli originali al sicuro, soprattutto se possono servire come prova: la copia online sparisce e non si può recuperare.</p>

    <h2>Cosa resta affidato a te e allo studio</h2>
    <p>Chi ha il link completo può aprire i file, a meno che tu non aggiunga una password. Una volta scaricati, la loro sicurezza dipende dal computer di chi li ha ricevuti. Se lo studio ha già un suo portale per i clienti, chiedi se preferisce quello.</p>
    <p>Per i dettagli tecnici leggi <a href="{{ route('seo.crittografia-end-to-end') }}">come funziona la crittografia end-to-end</a>.</p>
</x-seo-page>

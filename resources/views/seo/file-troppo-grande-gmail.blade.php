<x-seo-page :page="$page" :slug="$slug" :related="$related" :faqs="[
    ['Qual è il limite degli allegati di Gmail?', '25 MB per email. Oltre quel limite Gmail propone di condividere il file tramite Google Drive.'],
    ['Perché non usare semplicemente Google Drive?', 'Puoi farlo, ma il file occupa spazio nel tuo Drive finché non lo cancelli, e devi gestire i permessi di condivisione. Qui il file si cancella da solo dopo 1-30 giorni, a tua scelta, ed è cifrato nel browser.'],
    ['Funziona anche con Outlook, Libero o altre email?', 'Sì. Il link è un normale indirizzo web: puoi incollarlo in qualsiasi email, chat o documento.'],
    ['Il destinatario vede il nome del file nel link?', 'No. Il link contiene solo un codice e la chiave di decifratura. Il nome del file è cifrato e compare solo a chi apre il link.'],
    ['Posso proteggere il file con una password?', 'Sì. Attiva l\'opzione password prima del caricamento e comunicala al destinatario per un altro canale, per esempio al telefono.'],
]">
    <x-slot:lead>Gmail si ferma a 25 MB per allegato. Per tutto il resto, fino a 30 GB, carichi il file qui e nell'email metti solo il link.</x-slot:lead>

    <h2>Perché Gmail rifiuta il tuo allegato</h2>
    <p>Gmail accetta allegati fino a <strong>25 MB</strong> per messaggio. Molti altri provider hanno limiti simili o più bassi. Bastano un PDF scansionato ad alta risoluzione, una presentazione con video o qualche foto per superarli. A quel punto Gmail ti propone di caricare il file su Google Drive.</p>

    <h2>Come inviare il file con un link</h2>
    <ol>
        <li>Vai alla <a href="{{ route('home') }}">pagina di invio</a> e scegli il file, o anche più file e cartelle, fino a 30 GB in totale.</li>
        <li>Scegli per quanto tempo deve restare disponibile: da 1 a 30 giorni.</li>
        <li>Copia il link che ottieni.</li>
        <li>Incollalo nel testo dell'email, come faresti con qualsiasi altro indirizzo web.</li>
    </ol>
    <p>Il destinatario clicca, vede nome e dimensione del file e lo scarica. Non deve registrarsi da nessuna parte.</p>

    <h2>Link o Google Drive: cosa cambia</h2>
    <table>
        <thead><tr><th></th><th>Link con {{ config('filedrop.brand') }}</th><th>Google Drive</th></tr></thead>
        <tbody>
            <tr><td>Account</td><td>Non serve</td><td>Serve un account Google</td></tr>
            <tr><td>Spazio occupato</td><td>Nessuno, il file scade da solo</td><td>Conta nella quota del tuo Drive</td></tr>
            <tr><td>Chi può leggere il file</td><td>Solo chi ha il link (cifratura nel browser)</td><td>Chi ha i permessi, e il servizio</td></tr>
            <tr><td>Durata</td><td>Da 1 a 30 giorni</td><td>Finché non lo cancelli</td></tr>
        </tbody>
    </table>
    <p>Se il file deve restare condiviso a lungo o va modificato in più persone, Drive è la scelta giusta. Se devi solo consegnarlo, un link che si autodistrugge è più semplice e lascia meno tracce.</p>

    <h2>Un consiglio per le email di lavoro</h2>
    <p>Se il file è riservato, attiva la <strong>password</strong> e mandala con un altro mezzo, per esempio un SMS. Così, anche se l'email venisse inoltrata per sbaglio, il file resta protetto. Trovi altri suggerimenti nella guida su <a href="{{ route('seo.inviare-documenti-riservati') }}">come inviare documenti riservati</a>.</p>
</x-seo-page>

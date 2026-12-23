<x-seo-page :page="$page" :slug="$slug" :related="$related" :faqs="[
    ['Qual è il limite di WhatsApp per i file?', 'WhatsApp accetta documenti fino a 2 GB. I video inviati come foto o video vengono compressi e perdono qualità.'],
    ['Il video perde qualità con il link?', 'No. Chi apre il link scarica esattamente il file che hai caricato, con la stessa risoluzione e lo stesso peso.'],
    ['Posso farlo dal telefono?', 'Sì: apri il sito dal browser del telefono, scegli il video dalla galleria e condividi il link nella chat.'],
    ['Chi riceve il link deve installare un\'app?', 'No, basta il browser. Per video di molti GB è più comodo scaricarli da computer con Chrome o Edge.'],
    ['Quanto resta disponibile il video?', 'Da 1 a 30 giorni, a tua scelta, poi viene cancellato. Avvisa chi lo riceve di scaricarlo in tempo. Fanno eccezione i file disattivati dopo una segnalazione di abuso, di cui possiamo conservare la copia cifrata.'],
]">
    <x-slot:lead>WhatsApp comprime i video e rifiuta i file troppo grandi. Con un link invece il video arriva intatto, anche se pesa decine di GB.</x-slot:lead>

    <h2>Il problema: compressione e limite di dimensione</h2>
    <p>Quando invii un video su WhatsApp come contenuto multimediale, l'app lo <strong>comprime</strong> per risparmiare spazio: i dettagli si impastano, i colori peggiorano, l'audio a volte cala. Se lo invii come documento la qualità resta, ma c'è un tetto di <strong>2 GB per file</strong>. Un video in 4K di pochi minuti lo supera facilmente.</p>

    <h2>La soluzione: carica il video e incolla il link</h2>
    <ol>
        <li>Apri la <a href="{{ route('home') }}">pagina di invio</a> dal telefono o dal computer.</li>
        <li>Scegli il video: fino a 30 GB, nessuna compressione.</li>
        <li>Imposta la scadenza (da 1 a 30 giorni) e, se vuoi, una password.</li>
        <li>Copia il link e incollalo nella chat di WhatsApp, anche in un gruppo.</li>
    </ol>
    <p>Chi tocca il link apre una pagina con il nome e la dimensione del file e un pulsante per scaricarlo. Il video viene decifrato direttamente sul suo dispositivo.</p>

    <h2>E la privacy?</h2>
    <p>Il video viene cifrato nel tuo browser prima di essere caricato e la chiave sta solo nel link. Chi non ha il link completo, noi compresi, vede solo dati illeggibili. Se nel gruppo ci sono persone che non dovrebbero vederlo, aggiungi una <strong>password</strong> e comunicala a parte, oppure imposta un <strong>limite di download</strong>.</p>

    <h2>Consigli pratici</h2>
    <ul>
        <li><strong>Più video?</strong> Selezionali tutti insieme: arrivano in un unico link.</li>
        <li><strong>Dal telefono</strong> tieni lo schermo acceso e la pagina aperta finché il caricamento non è finito. Se la rete cade, riprende da solo da dove era arrivato.</li>
        <li><strong>Usa il Wi-Fi</strong> per i video lunghi, sia per caricare sia per scaricare.</li>
    </ul>
</x-seo-page>

<x-seo-page :page="$page" :slug="$slug" :related="$related" :request="true" :faqs="[
    ['Posso mandare tutti i documenti in un solo link?', 'Sì. Puoi scegliere più file o una cartella intera, fino a 30 GB. Il commercialista li scarica uno per uno o tutti insieme in uno .zip.'],
    ['Il commercialista deve avere un account?', 'No, né per ricevere un tuo invio né per crearti una richiesta di documenti.'],
    ['Quanto tempo ha per scaricarli?', 'Da 1 a 30 giorni, a tua scelta. Per un invio di lavoro 7 giorni bastano quasi sempre, anche con un fine settimana di mezzo.'],
    ['Voi potete leggere i documenti?', 'No. Vengono cifrati nel browser e la chiave non arriva mai ai nostri server.'],
    ['Lo studio riceve un avviso quando un cliente carica i file?', 'No, perché non chiediamo indirizzi email. Lo studio apre la sua casella per vedere cosa è arrivato: conviene che il cliente avvisi con un messaggio.'],
]">
    <x-slot:lead>Certificazione Unica, spese mediche, contratto d'affitto, carta d'identità: insieme raccontano quasi tutto di te. Ecco come mandarli senza dieci email piene di allegati.</x-slot:lead>

    <h2>Un link al posto di dieci allegati</h2>
    <p>Con le email i documenti arrivano a pezzi, con nomi come <code>scan_0042.pdf</code>, e restano nelle caselle di entrambi per anni. Con un link mandi una cartella ordinata, cifrata, che si cancella da sola dopo la consegna.</p>

    <h2>Se sei il cliente</h2>
    <ol>
        <li><strong>Prepara una cartella</strong> e dai ai file un nome che si capisca: <code>CU 2026</code>, <code>spese mediche</code>, <code>affitto</code>.</li>
        <li><strong>Trascinala</strong> nella <a href="{{ route('home') }}">pagina di invio</a> e scegli la scadenza, per esempio 7 giorni.</li>
        <li><strong>Attiva la password</strong>, soprattutto se c'è un documento d'identità.</li>
        <li><strong>Manda il link</strong> al commercialista e la password per un altro canale.</li>
        <li><strong>Controlla la ricevuta</strong> per vedere se ha scaricato tutto.</li>
    </ol>

    <h2>Se sei il commercialista</h2>
    <p>Puoi evitare che i clienti ti mandino foto in chat: <a href="{{ route('requests.create') }}">crea una richiesta di file</a>, scrivi l'elenco di quello che ti serve e manda il link al cliente. Lui trascina i documenti e ha finito, senza registrarsi.</p>
    <ul>
        <li>Fai <strong>una richiesta per ogni cliente</strong>, così i documenti non si mescolano.</li>
        <li>Il link accetta file per {{ implode(', ', array_slice(config('filedrop.request_expiry_days'), 0, -1)) }} o {{ last(config('filedrop.request_expiry_days')) }} giorni, fino a {{ (int) config('filedrop.request_max_uploads') }} invii.</li>
        <li>Ogni invio resta disponibile {{ (int) config('filedrop.default_expiry_days') }} giorni: scaricalo nel tuo archivio appena arriva.</li>
        <li>Salva il link della tua casella privata. Contiene la chiave: se lo perdi, i file non si possono più aprire.</li>
    </ul>

    <h2>Email, cloud o link cifrato</h2>
    <table>
        <thead><tr><th></th><th>Va bene per</th><th>Da sapere</th></tr></thead>
        <tbody>
            <tr><td>Allegato email</td><td>Un documento piccolo e poco delicato</td><td>Resta nelle caselle finché qualcuno non lo cancella</td></tr>
            <tr><td>Cartella nel cloud</td><td>Scambi continui durante l'anno</td><td>Bisogna gestire permessi e pulizia</td></tr>
            <tr><td>{{ config('filedrop.brand') }}</td><td>Una consegna singola e riservata</td><td>Non è un archivio: dopo al massimo 30 giorni il file non c'è più</td></tr>
        </tbody>
    </table>

    <h2>Quello che un link non fa</h2>
    <p>Non sostituisce la PEC né gli obblighi dello studio su conservazione e protezione dei dati. E chi ha il link completo può aprire i file: per questo la password è una buona abitudine. Altri consigli nella guida su <a href="{{ route('seo.inviare-documenti-riservati') }}">come inviare documenti riservati</a>.</p>
</x-seo-page>

@php($brand = config('filedrop.brand'))
<x-legal-page title="Termini di servizio">
    <p>
        Questi Termini regolano l'uso di <strong>{{ $brand }}</strong> ({{ $legal['site_url'] }}), un servizio gratuito
        per inviare file tramite un link. Usando il servizio accetti questi Termini. Se non li accetti, non usare il servizio.
    </p>

    <h2>1. Chi gestisce il servizio</h2>
    <p>
        Il servizio è gestito da <strong>{{ $legal['operator_name'] }}</strong>{{ $legal['operator_address'] ? ', '.$legal['operator_address'] : '' }}@if ($legal['operator_vat']), P.IVA {{ $legal['operator_vat'] }}@endif
        (di seguito "il gestore"). Contatto: <a href="mailto:{{ $legal['contact_email'] }}">{{ $legal['contact_email'] }}</a>.
        Segnalazioni di abusi e richieste delle autorità: <a href="mailto:{{ $legal['abuse_email'] }}">{{ $legal['abuse_email'] }}</a>.
    </p>

    <h2>2. Come funziona</h2>
    <ul>
        <li>Il file viene <strong>cifrato nel tuo browser</strong> (AES-256-GCM) prima di essere caricato. La chiave per decifrarlo è solo nella parte del link dopo <code>#key=</code>, che il browser non invia mai al server.</li>
        <li>Il gestore e i suoi fornitori (Cloudflare) conservano solo il file cifrato e alcuni dati tecnici: <strong>non possono vedere il contenuto né il nome del file</strong>.</li>
        <li>Chiunque abbia il link completo può scaricare il file. Sei tu a decidere a chi darlo: trattalo come una chiave.</li>
        <li>Il file viene eliminato in automatico alla scadenza scelta (da 1 a 30 giorni) o, se impostato, dopo il numero massimo di download. Fanno eccezione i file disattivati dopo una segnalazione: possiamo conservarne la copia cifrata per accertare il caso o per le autorità (vedi la <a href="{{ route('legal.privacy') }}">Privacy</a>).</li>
        <li>Si applicano limiti di dimensione e di volume giornaliero e un tetto per tutto il sito ({{ \App\Services\TrafficCap::label() }}), che il gestore può cambiare in qualsiasi momento. Raggiunto il tetto, {{ \App\Services\TrafficCap::countsDownloads() ? 'caricamenti e download possono' : 'i nuovi caricamenti possono' }} essere rifiutati fino all'azzeramento{{ \App\Services\TrafficCap::countsDownloads() ? ', anche se nel frattempo un file scade' : '; i link già creati restano scaricabili fino alla loro scadenza' }}.</li>
        @if (\App\Services\StorageBrake::limit() > 0)
            <li>Se i file conservati superano {{ \App\Services\StorageBrake::label() }} in tutto, per i nuovi invii si possono scegliere solo le scadenze più brevi ({{ implode(' o ', \App\Services\StorageBrake::shortDays()) }} giorni) finché non si libera spazio. I link già creati non cambiano.</li>
        @endif
    </ul>

    <h2>3. Chi può usarlo</h2>
    <p>
        Devi essere maggiorenne, oppure usare il servizio con il consenso di chi esercita la responsabilità genitoriale.
        Il servizio è pensato per uso personale e occasionale: non è un archivio né un backup.
    </p>

    <h2>4. Cosa è vietato</h2>
    <p>Sei l'unico responsabile dei file che carichi e dei link che condividi. È vietato usare il servizio per caricare o diffondere:</p>
    <ul>
        <li>materiale pedopornografico o che sfrutta minori in qualsiasi modo (viene sempre denunciato alle autorità);</li>
        <li>virus, malware, ransomware, spyware o altro software dannoso, anche "a scopo di test";</li>
        <li>pagine o file di phishing, truffe o furto di credenziali;</li>
        <li>contenuti che violano diritti d'autore, marchi o altri diritti di terzi (film, software, musica, libri senza autorizzazione);</li>
        <li>immagini intime o dati personali di altre persone senza il loro consenso;</li>
        <li>contenuti che incitano alla violenza, al terrorismo o all'odio, o che sono comunque illegali in Italia o nell'Unione europea;</li>
        <li>spam o invii massivi non richiesti.</li>
    </ul>
    <p>
        È vietato anche aggirare i limiti del servizio (ad esempio con bot, script o più connessioni), attaccarlo,
        sovraccaricarlo o usarlo come hosting per un altro sito o servizio.
    </p>

    <h2>5. Segnalazioni e rimozione</h2>
    <p>
        Chiunque può segnalare un link illegale con il pulsante <strong>"Segnala"</strong> nella pagina di download
        oppure scrivendo a <a href="mailto:{{ $legal['abuse_email'] }}">{{ $legal['abuse_email'] }}</a> (vedi <a href="{{ route('legal.abuse') }}">Segnalazioni</a>).
        Il gestore esamina le segnalazioni senza ritardo e, se ritiene che il contenuto sia illegale o contrario a questi Termini, può
        <strong>disattivare o cancellare il link ed eliminare il file senza preavviso</strong>, e bloccare nuovi caricamenti dalla stessa connessione.
        Quando un link riceve più segnalazioni da connessioni diverse per contenuti gravi (abusi su minori, malware, phishing)
        @if ((int) config('filedrop.auto_disable_after_reports') > 0)
            (oggi {{ (int) config('filedrop.auto_disable_after_reports') }})
        @endif
         può essere disattivato in automatico in attesa di verifica.
    </p>
    <p>
        Poiché il servizio non richiede registrazione, il gestore non può avvisare chi ha caricato il file: la pagina del link
        mostrerà che il file è stato rimosso. Chi ritiene la rimozione ingiustificata può scrivere a
        <a href="mailto:{{ $legal['contact_email'] }}">{{ $legal['contact_email'] }}</a> indicando il link e i motivi.
    </p>
    <p>
        Il gestore collabora con l'autorità giudiziaria e di polizia e fornisce, su richiesta legittima, i dati tecnici di cui dispone
        (descritti nell'<a href="{{ route('legal.privacy') }}">Informativa privacy</a>). Per la cifratura end-to-end il gestore non possiede le chiavi dei file.
    </p>

    <h2>6. Nessuna garanzia</h2>
    <p>
        Il servizio è offerto gratuitamente, "così com'è" e senza garanzie di disponibilità, velocità o conservazione dei file.
        Tieni sempre una copia dei tuoi file: un file può non essere disponibile prima della scadenza, ad esempio per guasti o manutenzione.
        Il gestore non controlla i file (sono cifrati) e non garantisce che siano sicuri: chi scarica un file lo fa sotto la propria
        responsabilità e deve aprirlo solo se si fida del mittente.
    </p>

    <h2>7. Responsabilità</h2>
    <p>
        Nei limiti consentiti dalla legge, il gestore non risponde di danni derivanti dall'uso o dall'impossibilità di usare il servizio,
        dalla perdita di file o dal contenuto dei file caricati dagli utenti, salvo dolo o colpa grave. Il gestore agisce come prestatore di
        servizi di memorizzazione di informazioni (hosting) ai sensi del Regolamento (UE) 2022/2065 (Digital Services Act) e del D.Lgs. 70/2003.
        Ti impegni a tenere indenne il gestore da pretese di terzi causate da file che hai caricato in violazione di questi Termini.
    </p>

    <h2>8. Modifiche e interruzione</h2>
    <p>
        Il gestore può modificare questi Termini, i limiti del servizio o interrompere il servizio in qualsiasi momento.
        La versione aggiornata è sempre su questa pagina, con la data dell'ultimo aggiornamento.
    </p>

    <h2>9. Legge applicabile</h2>
    <p>
        Questi Termini sono regolati dalla legge italiana. Se usi il servizio come consumatore restano salvi i diritti e il foro
        che la legge ti riconosce.
    </p>
</x-legal-page>

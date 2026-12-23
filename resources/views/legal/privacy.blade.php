@php($brand = config('filedrop.brand'))
<x-legal-page title="Informativa privacy">
    <p>
        Questa informativa spiega quali dati personali tratta <strong>{{ $brand }}</strong> ({{ $legal['site_url'] }}) quando lo usi,
        ai sensi degli articoli 13 e 14 del Regolamento (UE) 2016/679 (GDPR). In breve: <strong>non serve registrarsi, i file sono cifrati
        nel tuo browser e il gestore non può leggerli</strong>; trattiamo solo i dati tecnici necessari a far funzionare il servizio e a prevenire abusi.
    </p>

    <h2>1. Titolare del trattamento</h2>
    <p>
        {{ $legal['operator_name'] }}{{ $legal['operator_address'] ? ', '.$legal['operator_address'] : '' }}@if ($legal['operator_vat']), P.IVA {{ $legal['operator_vat'] }}@endif.<br>
        Email: <a href="mailto:{{ $legal['contact_email'] }}">{{ $legal['contact_email'] }}</a>.
    </p>

    <h2>2. Il contenuto dei file</h2>
    <p>
        Il file e il suo nome vengono cifrati nel tuo browser con AES-256-GCM prima dell'invio. La chiave sta solo nel link
        (dopo <code>#key=</code>) e non viene mai trasmessa al server. Il gestore e Cloudflare conservano quindi solo dati cifrati che
        non sono in grado di leggere. Se il file contiene dati personali di altre persone, sei tu (chi carica) a decidere come e con chi condividerli.
    </p>

    <h2>3. Quali dati trattiamo, perché e per quanto</h2>
    <table>
        <thead>
            <tr><th>Dati</th><th>Finalità</th><th>Base giuridica</th><th>Conservazione</th></tr>
        </thead>
        <tbody>
            <tr>
                <td>File cifrato, nome ed elenco dei file cifrati, dimensione, scadenza, numero di download e data del primo e dell'ultimo download, password (solo come hash bcrypt, se impostata)</td>
                <td>Fornire il servizio di invio file e la ricevuta di download al mittente (la ricevuta mostra quando e quante volte il file è stato scaricato, non chi lo ha scaricato)</td>
                <td>Esecuzione del servizio richiesto (art. 6.1.b)</td>
                <td>Fino alla scadenza scelta (da 1 a 30 giorni) o al limite di download; poi eliminati in automatico. Se il link viene disattivato dopo una segnalazione di abuso, possiamo conservare la copia cifrata finché serve ad accertare il caso o alle autorità (art. 6.1.f e 6.1.c); per il materiale pedopornografico almeno {{ config('filedrop.hold_min_days') }} giorni (art. 14-ter L. 269/1998). Se una segnalazione per abusi su minori è ancora da esaminare, questi dati e la copia cifrata possono restare oltre la scadenza finché non l'abbiamo esaminata, anche se chi ha caricato il file chiede di eliminarlo; il link si spegne comunque</td>
            </tr>
            <tr>
                <td>Richieste di file: titolo e messaggio cifrati, numero di file ricevuti, scadenza, hash del token della casella, hash dell'IP di chi la crea</td>
                <td>Permettere a chi crea la richiesta di ricevere file cifrati da altre persone</td>
                <td>Esecuzione del servizio richiesto (art. 6.1.b) e legittimo interesse alla sicurezza (art. 6.1.f)</td>
                <td>Fino a qualche giorno dopo la scadenza della richiesta; i file ricevuti seguono la loro scadenza</td>
            </tr>
            <tr>
                <td>Feedback facoltativo dopo l'invio (👍/👎 e commento): <strong>senza</strong> IP, browser o legame con il file inviato</td>
                <td>Capire cosa funziona e migliorare il servizio</td>
                <td>Legittimo interesse (art. 6.1.f)</td>
                <td>Al massimo 24 mesi. Non scrivere dati personali nel commento</td>
            </tr>
            <tr>
                <td>Indirizzo IP di chi carica, salvato solo come hash crittografico (HMAC) insieme al transfer</td>
                <td>Bloccare chi carica materiale illegale</td>
                <td>Legittimo interesse alla sicurezza del servizio e obblighi di legge (art. 6.1.f e 6.1.c)</td>
                <td>Come il transfer; se blocchiamo i caricamenti da una connessione per abuso, l'indirizzo o la rete IP resta in chiaro nell'elenco dei blocchi fino alla scadenza del blocco o alla sua rimozione</td>
            </tr>
            <tr>
                <td>Indirizzo IP e contatori di utilizzo</td>
                <td>Limiti anti-abuso (numero di richieste, volume giornaliero di upload). I totali di tutto il sito (byte caricati e scaricati) sono solo somme, senza IP</td>
                <td>Legittimo interesse (art. 6.1.f)</td>
                <td>Al massimo 48 ore</td>
            </tr>
            <tr>
                <td>Conteggio dei visitatori: un codice (HMAC) calcolato dall'indirizzo IP con una chiave casuale diversa ogni giorno. L'IP non viene salvato per questo scopo e non registriamo quali pagine visiti</td>
                <td>Sapere quante connessioni diverse aprono il sito ogni giorno, senza cookie e senza riconoscere chi torna in un altro giorno</td>
                <td>Legittimo interesse (art. 6.1.f)</td>
                <td>Codici e chiave si cancellano in automatico poco dopo la mezzanotte (ora italiana); resta solo il numero di visitatori del giorno</td>
            </tr>
            <tr>
                <td>Storico dei link cancellati: identificativo del transfer, data di caricamento e data di cancellazione. <strong>Senza</strong> IP, nome o contenuto del file</td>
                <td>Gestione del servizio e degli abusi</td>
                <td>Legittimo interesse (art. 6.1.f)</td>
                <td>{{ config('filedrop.deleted_history_days') }} giorni dopo la cancellazione</td>
            </tr>
            <tr>
                <td>Registro di sicurezza: indirizzo IP completo, data e ora, tipo di evento (upload, download, password errata, blocchi, segnalazioni, accessi all'area di gestione) e identificativo del transfer. <strong>Mai</strong> chiavi, nomi o contenuto dei file</td>
                <td>Sicurezza del servizio, prevenzione e accertamento di abusi, richieste delle autorità</td>
                <td>Legittimo interesse alla sicurezza (art. 6.1.f) e obblighi di legge (art. 6.1.c)</td>
                <td>{{ config('admin.security_log_days', 30) }} giorni, poi cancellati in automatico; quelli relativi a un file conservato dopo una segnalazione restano finché dura la conservazione, e con una segnalazione per abusi su minori ancora da esaminare finché non l'abbiamo esaminata. Accessibili solo al gestore e alle persone da lui autorizzate (vedi sotto)</td>
            </tr>
            <tr>
                <td>Registro delle azioni nell'area di gestione: chi ha agito (il gestore o una persona autorizzata), azione, data, esito e identificativo del transfer interessato</td>
                <td>Sicurezza dell'area di gestione e verifica delle decisioni sulle segnalazioni</td>
                <td>Legittimo interesse (art. 6.1.f)</td>
                <td>{{ config('admin.audit_log_days') }} giorni</td>
            </tr>
            <tr>
                <td>Sessione tecnica: indirizzo IP, tipo di browser, token di sicurezza</td>
                <td>Protezione dei moduli (CSRF) e funzionamento del sito</td>
                <td>Legittimo interesse (art. 6.1.f)</td>
                <td>Circa 2 ore dall'ultima visita</td>
            </tr>
            <tr>
                <td>Registri di errore del server (possono contenere l'identificativo di un transfer e, quando scatta il blocco per troppe password errate, l'indirizzo IP)</td>
                <td>Sicurezza e risoluzione di problemi</td>
                <td>Legittimo interesse (art. 6.1.f)</td>
                <td>Al massimo 30 giorni</td>
            </tr>
            <tr>
                <td>Segnalazioni di abuso: motivo, descrizione, email (facoltativa), hash dell'IP di chi segnala</td>
                <td>Gestire le segnalazioni (Digital Services Act) ed evitare segnalazioni ripetute</td>
                <td>Obbligo di legge (art. 6.1.c) e legittimo interesse (art. 6.1.f)</td>
                <td>{{ (int) round(config('filedrop.report_retention_days') / 30) }} mesi; di più solo se il file è conservato dopo una segnalazione, finché dura la conservazione, o se la segnalazione riguarda abusi su minori ed è ancora da esaminare</td>
            </tr>
            <tr>
                <td>Email e messaggi che ci invii</td>
                <td>Risponderti</td>
                <td>Legittimo interesse / tua richiesta (art. 6.1.b e 6.1.f)</td>
                <td>Il tempo necessario a gestire la richiesta</td>
            </tr>
        </tbody>
    </table>
    <p>
        Lo storico dei tuoi invii e delle tue richieste (link, chiavi e token) è salvato solo nel tuo browser (localStorage) e non ci viene inviato:
        puoi cancellarlo dall'elenco nella pagina o svuotando i dati del sito nel browser.
        Lo stesso vale per un invio interrotto: nome, impronta dei file scelti (nomi, dimensioni e date), chiave e token restano nel tuo browser per poterlo riprendere, al massimo {{ (int) config('filedrop.pending_ttl_hours') }} ore,
        e si cancellano quando l'invio finisce o lo elimini. Le parti cifrate già caricate vengono eliminate se annulli o se non riprendi in tempo.
        Quando diciamo che il servizio è anonimo intendiamo che <strong>non serve un account</strong>: come quasi tutti i servizi web,
        conserviamo l'indirizzo IP nel registro di sicurezza per {{ config('admin.security_log_days', 30) }} giorni (di più solo per i file conservati dopo una segnalazione o con una segnalazione per abusi su minori da esaminare).
        Non usiamo i dati per pubblicità o profilazione, non li vendiamo e non installiamo strumenti di statistica di terzi o di tracciamento: contiamo solo totali giornalieri anonimi, come il numero di visitatori.
        Non prendiamo decisioni automatizzate che producono effetti giuridici su di te.
    </p>

    <h2>4. Fornitori (responsabili del trattamento)</h2>
    <ul>
        <li>
            <strong>Cloudflare, Inc.</strong> (USA) e le sue società collegate: conservazione dei file cifrati (Cloudflare R2), rete di distribuzione e
            protezione del sito, verifica anti-bot (Turnstile) nelle pagine per caricare o chiedere un file e nel modulo di segnalazione. Cloudflare tratta l'indirizzo IP e dati tecnici della connessione.
            Il trasferimento verso gli Stati Uniti si basa sull'EU-U.S. Data Privacy Framework, a cui Cloudflare aderisce, e sulle clausole contrattuali standard.
            Informativa: <a href="https://www.cloudflare.com/privacypolicy/" rel="noopener" target="_blank">cloudflare.com/privacypolicy</a>.
        </li>
        <li>
            <strong>OVH SAS</strong> (Francia, OVHcloud): server su cui gira il sito, in un datacenter a Madrid (Spagna, Unione europea).
            Sul server passano l'indirizzo IP e le richieste al sito, e lì restano il database e i registri descritti al punto 3.
            I file non sono sul server: stanno, cifrati, su Cloudflare R2.
        </li>
        <li>
            <strong>Register S.p.A.</strong> (Italia, Register.it): casella email del dominio flashsend.it. Riceve le email che ci scrivi,
            per esempio all'indirizzo per le segnalazioni.
        </li>
    </ul>
    <p>
        Script e caratteri tipografici del sito sono serviti direttamente da {{ $brand }}. Fa eccezione lo script della verifica anti-bot di Cloudflare,
        che gira in un riquadro isolato e non può leggere la chiave dei file.
    </p>
    @if (config('filedrop.donate_url'))
        <p>
            I pulsanti per sostenere il progetto portano a <strong>Ko-fi</strong> e sono semplici link: finché non li apri, Ko-fi non riceve nulla. Se fai una donazione
            vale l'<a href="https://more.ko-fi.com/privacy" rel="noopener noreferrer" target="_blank">informativa di Ko-fi</a>.
        </p>
    @endif
    @if (config('filedrop.source_url'))
        <p>
            I link al codice su <strong>GitHub</strong> sono semplici link: finché non li apri, GitHub non riceve nulla. Se li apri
            vale l'<a href="https://docs.github.com/site-policy/privacy-policies/github-general-privacy-statement" rel="noopener noreferrer" target="_blank">informativa di GitHub</a>.
        </p>
    @endif
    @if (config('filedrop.telegram_url'))
        <p>
            I pulsanti del gruppo <strong>Telegram</strong> sono semplici link: finché non li apri, Telegram non riceve nulla. Se entri nel gruppo
            vale l'<a href="https://telegram.org/privacy" rel="noopener noreferrer" target="_blank">informativa di Telegram</a> e gli altri partecipanti vedono il tuo profilo e i tuoi messaggi.
            Non pubblicare nel gruppo i link dei tuoi file: contengono la chiave per aprirli.
        </p>
    @endif
    <p>
        Quando arriva una segnalazione di abuso il gestore può ricevere un avviso su Telegram. Dice solo il motivo scelto e se il link è ancora attivo:
        non contiene il link, la descrizione, l'email o l'IP di chi segnala.
    </p>
    <p>
        Oltre al gestore, all'area di gestione possono accedere solo le persone che lui autorizza ad aiutarlo
        (art. 29 GDPR e art. 2-quaterdecies del Codice privacy). Sono vincolate alla riservatezza, ognuna ha un account personale
        protetto da password e da un codice sul telefono, e ogni loro azione viene registrata a loro nome. Il gestore può togliere l'accesso in qualsiasi momento.
    </p>
    <p>I dati possono inoltre essere comunicati alle autorità competenti quando la legge lo richiede.</p>

    <h2>5. I tuoi diritti</h2>
    <p>
        Puoi chiedere in qualsiasi momento l'accesso ai tuoi dati, la rettifica, la cancellazione, la limitazione del trattamento,
        la portabilità, e opporti al trattamento basato sul legittimo interesse (articoli 15-22 GDPR), scrivendo a
        <a href="mailto:{{ $legal['contact_email'] }}">{{ $legal['contact_email'] }}</a>.
        Tieni presente che, non essendoci account, potremmo non riuscire a collegare i dati a te:
        in quel caso indicaci il link del transfer.
    </p>
    <p>
        Hai anche diritto di proporre reclamo al <strong>Garante per la protezione dei dati personali</strong>
        (<a href="https://www.garanteprivacy.it" rel="noopener" target="_blank">garanteprivacy.it</a>).
    </p>

    <h2>6. Cookie</h2>
    <p>Usiamo solo cookie tecnici, senza bisogno di consenso. I dettagli sono nella <a href="{{ route('legal.cookies') }}">Cookie policy</a>.</p>

    <h2>7. Modifiche</h2>
    <p>Possiamo aggiornare questa informativa: la versione in vigore è sempre su questa pagina, con la data dell'ultimo aggiornamento.</p>
</x-legal-page>

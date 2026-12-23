<x-legal-page title="Cookie policy">
    <p>
        {{ config('filedrop.brand') }} usa <strong>solo cookie tecnici</strong>, necessari al funzionamento e alla sicurezza del sito.
        Non usiamo cookie di profilazione, pubblicità o statistica, quindi non serve il tuo consenso e non mostriamo banner
        (art. 122 del Codice privacy e Linee guida del Garante del 10 giugno 2021).
    </p>

    <h2>Cookie usati</h2>
    <table>
        <thead>
            <tr><th>Nome</th><th>Fornitore</th><th>Scopo</th><th>Durata</th></tr>
        </thead>
        <tbody>
            <tr>
                <td><code>{{ config('session.cookie') }}</code></td>
                <td>{{ config('filedrop.brand') }}</td>
                <td>Sessione tecnica: collega le richieste dello stesso browser per proteggere i moduli</td>
                <td>{{ (int) config('session.lifetime') }} minuti</td>
            </tr>
            <tr>
                <td><code>XSRF-TOKEN</code></td>
                <td>{{ config('filedrop.brand') }}</td>
                <td>Protezione dagli attacchi CSRF (richieste inviate da altri siti a tua insaputa)</td>
                <td>{{ (int) config('session.lifetime') }} minuti</td>
            </tr>
            <tr>
                <td><code>locale</code></td>
                <td>{{ config('filedrop.brand') }}</td>
                <td>Ricorda la lingua che hai scelto con il selettore (EN | IT)</td>
                <td>1 anno</td>
            </tr>
            <tr>
                <td><code>__cf_bm</code>, <code>cf_clearance</code> e simili</td>
                <td>Cloudflare</td>
                <td>Protezione del sito da bot e attacchi; verifica anti-bot Turnstile</td>
                <td>Da 30 minuti a 1 anno</td>
            </tr>
        </tbody>
    </table>

    <h2>Archiviazione locale</h2>
    <p>
        Non usiamo cookie per le chiavi. Per mostrarti “I tuoi invii recenti”, la ricevuta di download e “Le tue richieste”,
        il sito salva nel <strong>localStorage del tuo browser</strong> i link completi (con la chiave) e i token dei tuoi invii e delle tue richieste.
        Se un invio si interrompe conserva anche il suo nome, la chiave, il token e un'impronta dei file scelti, per farti riprendere entro {{ (int) config('filedrop.pending_ttl_hours') }} ore dall'inizio.
        Restano sul tuo dispositivo, non ci vengono inviati e si cancellano da soli poco dopo la scadenza;
        puoi toglierli prima dall'elenco nella pagina o svuotando i dati del sito. Su un computer condiviso usa una finestra in incognito.
    </p>

    <h2>Come disattivarli</h2>
    <p>
        Puoi cancellare o bloccare i cookie dalle impostazioni del browser. Bloccando i cookie tecnici il caricamento e il download
        dei file potrebbero non funzionare.
    </p>

    <p>Per tutto il resto vedi l'<a href="{{ route('legal.privacy') }}">Informativa privacy</a>.</p>
</x-legal-page>

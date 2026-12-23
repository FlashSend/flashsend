<x-legal-page title="Segnalare un abuso">
    <p>
        Se hai ricevuto un link a {{ config('filedrop.brand') }} che contiene materiale illegale (abusi su minori, malware, phishing,
        violazioni del diritto d'autore, immagini intime senza consenso o altro), segnalalo: lo esamineremo senza ritardo.
    </p>

    <h2>Come segnalare</h2>
    <ol>
        <li><strong>Dalla pagina di download:</strong> apri il link e premi <strong>"Segnala"</strong> sotto il file. È il modo più veloce.</li>
        <li>
            <strong>Per email:</strong> scrivi a <a href="mailto:{{ $legal['abuse_email'] }}">{{ $legal['abuse_email'] }}</a> indicando:
            <ul>
                <li>il link, solo la parte fino a <code>/t/…</code>. <strong>Non inviarci la chiave</strong> dopo <code>#key=</code>: non ci serve per disattivare il link e, se la scrivi nel modulo, viene tolta in automatico. Conserva il link completo: può servire alle autorità;</li>
                <li>perché ritieni che il contenuto sia illegale;</li>
                <li>il tuo nome e la tua email (facoltativi, salvo per le segnalazioni di violazione del diritto d'autore, dove servono per legge);</li>
                <li>una dichiarazione che le informazioni sono, in buona fede, corrette e complete.</li>
            </ul>
        </li>
    </ol>

    <h2>Cosa succede dopo</h2>
    <ul>
        <li>Se il contenuto risulta illegale o contrario ai <a href="{{ route('legal.terms') }}">Termini di servizio</a>, disattiviamo o cancelliamo il link ed eliminiamo il file, salvo quando ne conserviamo la copia cifrata per accertare il caso o per le autorità.</li>
        <li>Ogni connessione può segnalare lo stesso link una sola volta.
        @if ((int) config('filedrop.auto_disable_after_reports') > 0)
            Dopo {{ (int) config('filedrop.auto_disable_after_reports') }} segnalazioni da connessioni diverse per abusi su minori, malware o phishing il link viene disattivato in automatico, in attesa di verifica (il file non è più scaricabile e ne conserviamo la copia cifrata). Per gli altri motivi decidiamo dopo averle esaminate.
        @endif
        </li>
        <li>Se la segnalazione riguarda abusi su minori mettiamo subito al sicuro la copia cifrata del file, che finché non abbiamo deciso non si elimina: né alla scadenza né su richiesta di chi l'ha caricato, che può solo spegnere il link.</li>
        <li>Se ci hai lasciato un'email, ti informiamo della decisione.</li>
        <li>Il materiale pedopornografico viene sempre segnalato alle autorità: il link resta disattivato e conserviamo per loro la copia cifrata del file per almeno {{ config('filedrop.hold_min_days') }} giorni.</li>
    </ul>

    <h2>Autorità</h2>
    <p>
        Punto di contatto unico per le autorità degli Stati membri, la Commissione europea e il Comitato per i servizi digitali
        (artt. 11 e 12 del Regolamento UE 2022/2065): <a href="mailto:{{ $legal['abuse_email'] }}">{{ $legal['abuse_email'] }}</a>.
        Lingue accettate: italiano e inglese.
    </p>

    <p class="text-xs text-slate-500">
        Per materiale pedopornografico puoi segnalare anche direttamente alla Polizia Postale su
        <a href="https://www.commissariatodips.it" rel="noopener" target="_blank">commissariatodips.it</a>.
    </p>
</x-legal-page>

{{--
    Come verificare la cifratura end-to-end: cosa vede il server, dove sta la chiave,
    hash SHA-256 degli script che cifrano (calcolati sui file serviti in questo momento).
--}}
@php
    $brand = config('filedrop.brand');
    $scripts = collect([
        'link-key.js' => 'Toglie la chiave dai testi che scrivi (segnalazioni) prima dell\'invio',
        'filedrop-crypto.js' => 'Cifratura e decifratura (AES-256-GCM, chiavi delle richieste ECDH P-256)',
        'uploader.js' => 'Upload cifrato a blocchi verso Cloudflare R2',
        'downloader.js' => 'Download e decifratura in streaming',
        'bundle.js' => 'Più file in un link, ZIP creato nel browser, anteprima',
        'i18n.js' => 'Traduzioni dell\'interfaccia',
        'vendor/alpine-csp-3.17.6.min.js' => 'Alpine.js 3.17.6, build CSP ufficiale (senza eval)',
        'vendor/qrcode-generator-2.0.4.js' => 'Generatore di QR code (qrcode-generator 2.0.4)',
        'captcha.js' => 'Riquadro isolato con la verifica anti-bot: riceve solo il codice di conferma',
        'history.js' => 'Invii recenti e da riprendere, salvati solo nel tuo browser',
        'picker.js' => 'Scelta di file e cartelle (trascina o sfoglia)',
        'steps.js' => 'Conta in totali anonimi i passaggi dell\'invio (nessun dato sui file)',
    ])->filter(fn ($d, $f) => is_file(public_path("js/{$f}")) && ($f !== 'steps.js' || \App\Services\Funnel::enabled()))
      ->map(fn ($d, $f) => ['file' => $f, 'desc' => $d, 'sha256' => hash_file('sha256', public_path("js/{$f}")), 'url' => asset("js/{$f}").'?v='.filemtime(public_path("js/{$f}"))]);
@endphp

<x-layout title="Sicurezza"
          metaTitle="Come verificare la cifratura end-to-end di {{ $brand }}"
          description="Cosa vede il server e cosa no, dove sta la chiave e come controllare da soli il codice che cifra i file nel browser."
          :canonical="route('security')"
          robots="index, follow">
    <x-slot:nav>
        <a href="{{ route('home') }}" class="rounded-xl border border-white/10 px-3 py-1.5 text-xs font-medium text-slate-300 transition hover:bg-white/5 hover:text-white">Invia un file</a>
    </x-slot:nav>

    <article class="mx-auto w-full max-w-3xl flex-1 px-4 py-12 leading-relaxed text-slate-300 sm:py-16">
        <p class="text-xs font-medium uppercase tracking-wider text-cyan-300">Sicurezza</p>
        <h1 class="mt-2 text-3xl font-extrabold tracking-tight text-white sm:text-4xl">“Non possiamo leggere i tuoi file”: come verificarlo</h1>
        <p class="mt-4 text-slate-400">
            Su {{ $brand }} i file vengono cifrati nel tuo browser prima di partire. Questa pagina spiega cosa vede il nostro server,
            dove sta la chiave e come puoi controllare tutto da solo, senza fidarti delle nostre parole.
        </p>

        <h2 class="mt-10 text-xl font-bold text-white">1. Dove sta la chiave</h2>
        <p class="mt-3">
            Ogni invio ha una chiave AES-256 casuale, generata dal tuo browser con la Web Crypto API. La chiave finisce nel link
            dopo il simbolo <code class="rounded bg-white/5 px-1.5 text-cyan-300">#</code>, per esempio
            <code class="break-all rounded bg-white/5 px-1.5 text-cyan-300">{{ url('/t/…') }}#key=…</code>.
            La parte dopo il <code>#</code> si chiama “frammento” e, per come funzionano i browser, <strong class="text-white">non viene mai inviata al server</strong>
            quando apri il link. Per questo chi riceve il link completo può aprire il file, e noi no.
            Se una chat o un programma di posta taglia il link, la chiave si perde e il file non si apre: basta rimandare il link intero.
        </p>

        <h2 class="mt-10 text-xl font-bold text-white">2. Cosa vede il server e cosa no</h2>
        <div class="mt-4 grid gap-4 sm:grid-cols-2">
            <div class="rounded-xl border border-emerald-500/20 bg-emerald-500/5 p-4">
                <p class="font-semibold text-emerald-300">Non vediamo</p>
                <ul class="mt-2 list-disc space-y-1 pl-5 text-sm">
                    <li>il contenuto dei file</li>
                    <li>i nomi e i tipi dei file, e quanti file ci sono in un invio</li>
                    <li>la chiave, che non lascia mai il tuo browser</li>
                    <li>titolo e messaggio delle richieste di file, nome e nota di chi carica</li>
                </ul>
            </div>
            <div class="rounded-xl border border-white/10 bg-white/[0.02] p-4">
                <p class="font-semibold text-white">Vediamo</p>
                <ul class="mt-2 list-disc space-y-1 pl-5 text-sm">
                    <li>la dimensione totale dell'invio</li>
                    <li>scadenza, numero di download e quando sono avvenuti</li>
                    <li>quando il file è stato caricato e cancellato: queste due date restano per {{ config('filedrop.deleted_history_days') }} giorni dopo la cancellazione</li>
                    <li>se c'è una password e un limite di download. La password arriva al server, protetta da HTTPS, solo per essere controllata: ne salviamo un hash, mai il testo</li>
                    <li>l'indirizzo IP, per i limiti anti abuso e nel registro di sicurezza, cancellato di norma dopo {{ (int) config('admin.security_log_days') }} giorni (vedi la <a href="{{ route('legal.privacy') }}" class="underline">privacy</a>)</li>
                    <li>quanti visitatori diversi arrivano ogni giorno: il codice ricavato dall'IP si cancella a fine giornata e resta solo il numero</li>
                </ul>
            </div>
        </div>

        <h2 class="mt-10 text-xl font-bold text-white">3. Come funziona la cifratura</h2>
        <ul class="mt-3 list-disc space-y-2 pl-5">
            <li><strong class="text-white">AES-256-GCM</strong>, a blocchi da {{ (int) round(config('filedrop.chunk_size_bytes') / 1048576) }} MB. Ogni blocco ha un vettore di inizializzazione casuale e un tag di autenticazione:
                se qualcuno modifica, riordina o tronca il file, la decifratura fallisce invece di restituire dati sbagliati.</li>
            <li>Nome, tipo ed elenco dei file sono cifrati con la stessa chiave, separatamente dal contenuto.</li>
            <li>Più file e cartelle vengono uniti nel browser e ricomposti (anche come ZIP) nel browser di chi riceve.</li>
            <li><strong class="text-white">Richieste di file</strong>: chi chiede genera una coppia di chiavi ECDH P-256. La chiave pubblica sta nel link che
                manda ai clienti, quella privata solo nel link della sua casella. Chi carica cifra il file come sopra e “avvolge” la chiave
                con la chiave pubblica (ECDH + HKDF-SHA256 + AES-GCM). Il server conserva la chiave avvolta, che non può aprire.</li>
            <li>L'anteprima di foto, PDF, video e audio (fino a {{ (int) round(config('filedrop.preview_max_bytes') / 1048576) }} MB) avviene in memoria nel browser del destinatario: nessuna copia in chiaro passa dai nostri server.</li>
        </ul>

        <h2 class="mt-10 text-xl font-bold text-white">4. Verificalo tu</h2>
        <ol class="mt-3 list-decimal space-y-3 pl-5">
            <li>
                <strong class="text-white">Guarda cosa parte dal browser.</strong> Apri gli strumenti per sviluppatori (F12), scheda <em>Rete</em>, e invia un file.
                Vedrai richieste verso <code>{{ parse_url(url('/'), PHP_URL_HOST) }}/api/…</code> che contengono la dimensione, i dati cifrati
                (<code>encrypted_meta</code>), le opzioni che hai scelto (scadenza, limite di download e password, se l'hai impostata), il token della
                verifica anti-bot e un codice di download (<code>download_token</code>) ricavato dalla chiave con un HMAC, da cui non si può risalire alla chiave.
                Poi vedrai i caricamenti verso <code>r2.cloudflarestorage.com</code> con contenuto illeggibile. La chiave non compare mai.
            </li>
            <li>
                <strong class="text-white">Leggi il codice.</strong> Gli script che cifrano non sono minificati né offuscati, puoi aprirli e leggerli:
                ogni file inizia con una spiegazione in italiano di cosa fa.
                @if (config('filedrop.source_url'))
                    Tutto il codice del sito, compresa la parte che gira sul server, è open source (licenza AGPL-3.0) e si trova
                    <a href="{{ config('filedrop.source_url') }}" class="underline underline-offset-2 hover:text-white" target="_blank" rel="noopener noreferrer">su GitHub</a>.
                @endif
            </li>
            <li>
                <strong class="text-white">Controlla che non cambino.</strong> Qui sotto c'è l'impronta SHA-256 di ogni file JavaScript delle pagine pubbliche, calcolata in questo momento
                sul file che il server distribuisce. Non è compreso il codice JavaScript scritto direttamente dentro le pagine:
                fa funzionare i pulsanti e l'avanzamento, e in alcune pagine legge o compone il link con la chiave e la passa agli script elencati qui sotto. Non ha un'impronta, ma puoi leggerlo
                nel sorgente della pagina (tasto destro, "Visualizza sorgente pagina")@if (config('filedrop.source_url')) e su GitHub, nella cartella <code>resources/views</code>@endif. Non è compreso nemmeno lo script della verifica anti-bot Cloudflare Turnstile, che non gira in queste pagine ma in un riquadro isolato (vedi il punto 5). Puoi ricalcolare le impronte da te, ad esempio con
                <code class="break-all rounded bg-white/5 px-1.5 text-cyan-300">curl -s "{{ $scripts['filedrop-crypto.js']['url'] }}" | sha256sum</code>
                (su Windows: <code class="rounded bg-white/5 px-1.5 text-cyan-300">certutil -hashfile filedrop-crypto.js SHA256</code>), e annotarle:
                se un giorno cambiassero senza un motivo dichiarato, te ne accorgeresti.
                @if (config('filedrop.source_url'))
                    Puoi anche confrontarle con quelle degli stessi file su GitHub, nella cartella <code>public/js</code>.
                @endif
            </li>
        </ol>

        <div class="mt-6 overflow-x-auto rounded-xl border border-white/10">
            <table class="w-full text-left text-sm">
                <thead class="bg-white/[0.03] text-xs uppercase tracking-wider text-slate-500">
                    <tr><th class="px-4 py-3">Script</th><th class="px-4 py-3">Cosa fa</th><th class="px-4 py-3">SHA-256</th></tr>
                </thead>
                <tbody class="divide-y divide-white/5">
                    @foreach ($scripts as $s)
                        <tr>
                            <td class="px-4 py-3"><a href="{{ $s['url'] }}" class="font-mono text-cyan-300 underline underline-offset-2" target="_blank" rel="noopener">{{ $s['file'] }}</a></td>
                            <td class="px-4 py-3 text-slate-400">{{ $s['desc'] }}</td>
                            <td class="px-4 py-3 font-mono text-[11px] break-all text-slate-300">{{ $s['sha256'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <h2 class="mt-10 text-xl font-bold text-white">5. I limiti, detti chiaramente</h2>
        <ul class="mt-3 list-disc space-y-2 pl-5">
            <li>Come per ogni servizio web cifrato, il codice arriva dal nostro server a ogni visita. Gli hash qui sopra servono proprio a
                notare se cambiano i file elencati; non coprono il codice scritto dentro le pagine. @if (config('filedrop.source_url')) Il codice pubblicato si può leggere, ma dall'esterno nessuno può verificare che sul server giri proprio quello. @endif Anche le librerie (Alpine.js nella build compatibile con la CSP, generatore di QR) e i caratteri tipografici sono serviti dal nostro dominio.
                La Content-Security-Policy fa partire solo gli script che il nostro server ha contrassegnato per quella pagina, e vieta il codice eseguito con eval.</li>
            <li>Nelle pagine che hanno la chiave non gira nessuno script di altre società. L'unico che usiamo, la verifica anti-bot Cloudflare Turnstile,
                sta in un riquadro servito da un altro indirizzo (<code>{{ \App\Support\CaptchaFrame::host() }}</code>): il browser gli impedisce di leggere
                l'indirizzo della pagina, dove sta la chiave, il suo contenuto e i dati salvati dal sito. Nella pagina di download si carica solo se apri il modulo di segnalazione.</li>
            <li>Il sito passa dalla rete di Cloudflare, che lo consegna al tuo browser. Come ogni servizio di questo tipo potrebbe in teoria modificare le pagine lungo il percorso:
                il riquadro isolato e la Content-Security-Policy non proteggono da questo, il confronto degli hash aiuta ad accorgersene, ma solo per i file elencati.</li>
            <li>Chi ha il link completo può aprire il file: mandalo solo al destinatario e, per i documenti delicati, aggiungi una password
                o il limite di un download.</li>
            <li>La sicurezza dipende anche dal dispositivo: un computer infetto può leggere i file prima della cifratura o dopo la decifratura.</li>
        </ul>

        <h2 class="mt-10 text-xl font-bold text-white">6. Le altre protezioni</h2>
        <ul class="mt-3 list-disc space-y-2 pl-5">
            <li><strong class="text-white">Password facoltativa</strong>: almeno 8 caratteri, con lettere e numeri. Dopo 5 tentativi sbagliati il download si blocca
                per 1 minuto, poi per 5 e 30 minuti e infine per 24 ore; chi sbaglia troppe password su più link viene bloccato per un'ora.</li>
            <li><strong class="text-white">Area di gestione protetta</strong>: chi gestisce il sito entra con password e codice dal telefono, e ogni azione viene registrata.
                Nemmeno da lì si possono aprire i file o leggerne il nome.</li>
            <li><strong class="text-white">Verifica anti-bot</strong> Cloudflare Turnstile prima di ogni caricamento, richiesta di file e segnalazione, in un riquadro isolato che non può leggere la chiave.</li>
            <li><strong class="text-white">Nessun indirizzo pubblico</strong> per i file sullo storage: l'accesso pubblico di R2 (<code>r2.dev</code>) è disattivato
                e i file cifrati si scaricano solo con link firmati che valgono {{ (int) config('filedrop.download_url_ttl_minutes') }} minuti, rilasciati dopo i controlli
                su scadenza, password e limite di download.</li>
            <li><strong class="text-white">Pausa e ripresa</strong>: chi mette in pausa un download riceve un permesso cifrato che vale solo per quel file e al massimo {{ (int) config('filedrop.download_resume_hours') }} ore, per continuare senza ripetere la password
                e senza che conti un altro download. Per riprendere un invio dopo aver chiuso la pagina, chiave e codice dell'invio restano nel tuo browser finché non è finito,
                per {{ (int) config('filedrop.pending_ttl_hours') }} ore al massimo; a noi la chiave non arriva mai. Su un computer condiviso usa una finestra in incognito.</li>
            <li><strong class="text-white">Avviso sui file eseguibili</strong>: se un invio contiene file che possono eseguire codice (programmi e script come .exe, .msi, .bat, .apk e .js, documenti Office con macro, pagine web…),
                la pagina di download mostra un avviso rosso prima dell'apertura.</li>
            <li><strong class="text-white">Limiti contro gli abusi</strong>: {{ (int) round(config('filedrop.max_size_bytes') / 1073741824) }} GB per invio, {{ (int) round(config('filedrop.daily_upload_limit_per_ip_bytes') / 1073741824) }} GB al giorno per indirizzo IP e {{ \App\Services\TrafficCap::label() }}
                in tutto il sito, {{ \App\Services\TrafficCap::countsDownloads() ? 'download compresi' : 'mentre i download non hanno un tetto' }}. Quando il tetto è vicino la pagina di invio lo dice prima di iniziare; una volta raggiunto, dice da quando si può riprovare. Ogni connessione può segnalare un link una sola volta.
                @if ((int) config('filedrop.auto_disable_after_reports') > 0)
                    Dopo {{ (int) config('filedrop.auto_disable_after_reports') }} segnalazioni da connessioni diverse per abusi su minori, malware o phishing il link si disattiva da solo, in attesa di verifica. Per gli altri motivi decide il gestore.
                @endif</li>
            <li><strong class="text-white">Chiavi incollate per sbaglio</strong>: se scrivi il link completo in una segnalazione o in un commento, la chiave viene tolta
                nel browser e controllata di nuovo dal server prima di salvare il testo.</li>
            <li><strong class="text-white">File segnalati</strong>: quando un link viene disattivato dopo una segnalazione nessuno può più scaricare il file, ma possiamo
                conservarne la copia cifrata anche oltre la scadenza, per accertare il caso o per le autorità. Resta illeggibile anche per noi: la chiave è solo nel link.
                Il gestore può anche cancellare subito un link e il suo file.</li>
        </ul>

        <p class="mt-10 text-sm text-slate-500">
            Hai trovato un problema di sicurezza? Scrivici a
            <a href="mailto:{{ config('filedrop.legal.contact_email') ?: config('filedrop.legal.abuse_email') }}" class="underline">{{ config('filedrop.legal.contact_email') ?: config('filedrop.legal.abuse_email') }}</a>.
        </p>
    </article>
</x-layout>

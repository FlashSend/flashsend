<?php

/*
|--------------------------------------------------------------------------
| FlashSend — impostazioni applicative
|--------------------------------------------------------------------------
|
| Tutti i limiti di business sono centralizzati qui, così controller,
| validazione e UI leggono sempre gli stessi valori.
|
*/

return [

    // Nome mostrato nell'header dell'interfaccia.
    'brand' => env('FILEDROP_BRAND', 'FlashSend'),

    // Disco Flysystem su cui vivono i file (vedi config/filesystems.php).
    'disk' => env('FILEDROP_DISK', 'r2'),

    // Dimensione massima di un file (in chiaro), default 30 GB esatti (30 × 1024³).
    'max_size_bytes' => (int) env('FILEDROP_MAX_SIZE_BYTES', 32212254720),

    // Dimensione di un chunk in chiaro, default 50 MiB. Ogni chunk diventa una parte
    // del multipart upload. R2 vuole parti da almeno 5 MiB (tranne l'ultima),
    // tutte della stessa dimensione, e al massimo 10.000 parti.
    'chunk_size_bytes' => max(5 * 1024 * 1024, (int) env('FILEDROP_CHUNK_SIZE_BYTES', 52428800)),

    // Byte aggiunti dalla cifratura a ogni chunk: IV (12) + tag GCM (16).
    'chunk_overhead_bytes' => 28,

    // Tetto ai caricamenti di tutto il sito: 1 TB (1024 GB), 0 = nessun tetto. Vedi App\Services\TrafficCap.
    // FILEDROP_DAILY_UPLOAD_LIMIT_BYTES è il nome usato in passato.
    'traffic_limit_bytes' => (int) env('FILEDROP_TRAFFIC_LIMIT_BYTES', env('FILEDROP_DAILY_UPLOAD_LIMIT_BYTES', 1099511627776)),
    // Quando riparte: "daily" (mezzanotte) o "monthly" (primo del mese), nel fuso quota_timezone.
    'traffic_period' => env('FILEDROP_TRAFFIC_PERIOD', 'daily'),
    // Cosa conta: "upload" (i download non si bloccano mai) o "both" (caricati + scaricati: chiunque
    // può esaurire il tetto riscaricando un file grande).
    'traffic_count' => env('FILEDROP_TRAFFIC_COUNT', 'upload'),
    // Quando sotto il tetto resta meno di così (100 GB) le pagine di invio dicono quanto ne resta. 0 = mai.
    'traffic_low_bytes' => (int) env('FILEDROP_TRAFFIC_LOW_BYTES', 107374182400),
    // Limite di upload per singolo IP: 30 GB al giorno (deve essere almeno max_size_bytes), 0 = nessun limite.
    'daily_upload_limit_per_ip_bytes' => (int) env('FILEDROP_DAILY_UPLOAD_LIMIT_PER_IP_BYTES', 32212254720),
    'quota_timezone' => env('FILEDROP_QUOTA_TIMEZONE', 'Europe/Rome'),

    // Firma la dimensione esatta di ogni parte negli URL presigned: R2 rifiuta parti
    // più grandi di quanto dichiarato. Metti false solo se gli upload falliscono con 403.
    'sign_part_length' => (bool) env('FILEDROP_SIGN_PART_LENGTH', true),

    // Validità dell'URL firmato di ogni singola parte.
    // Breve: l'URL si chiede subito prima di caricare la parte e si può riusare finché non scade.
    'part_url_ttl_minutes' => (int) env('FILEDROP_PART_URL_TTL', 5),

    // Giorni di scadenza ammessi e valore predefinito.
    // Ogni valore deve avere una Object Lifecycle Rule su R2 col prefisso transfers/{giorni}d/.
    // I testi pubblici (IT + EN) dicono "da 1 a 30 giorni": se cambi il minimo o il massimo, aggiornali.
    'expiry_days' => [1, 3, 7, 15, 30],
    'default_expiry_days' => 3,
    // Freno ai costi (App\Services\StorageBrake): oltre questi byte occupati su R2, default 2 TB, si
    // possono scegliere solo le scadenze fino a short_expiry_max_days. 0 = nessun freno.
    'long_expiry_max_stored_bytes' => (int) env('FILEDROP_LONG_EXPIRY_MAX_STORED_BYTES', 2199023255552),
    'short_expiry_max_days' => 3,

    // Limiti di download selezionabili (null = illimitati). Raggiunto il limite il link
    // smette di funzionare e il file viene eliminato da R2 ("autodistruzione").
    'download_limits' => [1, 2, 3, 5, 10, 50],

    // Ore di attesa dopo l'ultimo download consentito prima di eliminare l'oggetto da R2:
    // un download da 30 GB su una connessione lenta può durare a lungo.
    'self_destruct_grace_hours' => (int) env('FILEDROP_SELF_DESTRUCT_GRACE_HOURS', 6),

    // Ore dall'inizio di un download entro cui si può riprendere dopo una pausa o una rete caduta (App\Services\DownloadTicket).
    // Mai oltre la scadenza del link; con un limite di download vale anche self_destruct_grace_hours.
    'download_resume_hours' => (int) env('FILEDROP_DOWNLOAD_RESUME_HOURS', 24),

    // Sotto questa dimensione il destinatario può vedere l'anteprima (il file viene
    // decifrato in RAM). Sopra si scarica soltanto, in streaming: decifrare file enormi in
    // memoria fa chiudere la scheda su telefoni e PC con poca RAM. Default 100 MB.
    // Accetta anche il nome PREVIEW_MAX_SIZE_BYTES.
    'preview_max_bytes' => (int) env('FILEDROP_PREVIEW_MAX_BYTES', env('PREVIEW_MAX_SIZE_BYTES', 104857600)),

    // Pacchetti di più file: lo ZIP si crea in streaming. Sui browser che non possono
    // scrivere direttamente su disco (Firefox, Safari, telefoni) finisce però in RAM:
    // oltre questa soglia si mostra un avviso prima di procedere. Default 1 GB.
    'zip_memory_max_bytes' => (int) env('FILEDROP_ZIP_MEMORY_MAX_BYTES', 1073741824),

    // Pacchetti di più file: elenco cifrato nei metadati (fino a ~2000 file).
    'max_meta_length' => 400000,

    /*
    |--------------------------------------------------------------------------
    | Richieste di file ("chiedimi un file")
    |--------------------------------------------------------------------------
    */
    // Giorni in cui il link di richiesta accetta file. Ogni file caricato vive poi
    // quanto default_expiry_days, dal momento del caricamento.
    'request_expiry_days' => [1, 3, 7],
    'default_request_expiry_days' => 7,
    // File accettati al massimo da una singola richiesta.
    'request_max_uploads' => (int) env('FILEDROP_REQUEST_MAX_UPLOADS', 50),

    /*
    |--------------------------------------------------------------------------
    | Dopo l'upload
    |--------------------------------------------------------------------------
    */
    // Link alla pagina di donazione Ko-fi (es. https://ko-fi.com/tuonome). Vuoto = pulsante nascosto.
    // KOFI_URL ha la precedenza; FILEDROP_DONATE_URL (e il vecchio BUY_ME_A_COFFEE_URL) restano validi.
    // Gruppo Telegram: icona nella navbar e link nel footer. TELEGRAM_URL= (vuoto) nel .env li nasconde.
    'telegram_url' => env('TELEGRAM_URL', 'https://t.me/FlashSendCommunity'),

    // Codice sorgente pubblico (AGPL-3.0): link in Sicurezza e "Il progetto". Chi pubblica una versione modificata
    // deve indicare qui il proprio codice (art. 13 della licenza). SOURCE_URL= (vuoto) nasconde i link.
    'source_url' => env('SOURCE_URL', 'https://github.com/FlashSend/flashsend'),

    'donate_url' => env('KOFI_URL') ?: env('FILEDROP_DONATE_URL') ?: env('BUY_ME_A_COFFEE_URL'),

    /*
    |--------------------------------------------------------------------------
    | Lingue, HTTPS, Search Console
    |--------------------------------------------------------------------------
    */
    // Lingue disponibili (codice => nome nel selettore). Per aggiungerne una:
    // crea lang/xx.json (copia lang/it.json e traduci i valori) e aggiungila qui.
    'locales' => [
        'en' => 'EN',
        'it' => 'IT',
    ],
    // Lingua per chi non ha scelto e il cui browser non chiede una lingua disponibile.
    'default_locale' => env('FILEDROP_DEFAULT_LOCALE', 'en'),

    // Redirect 301 da HTTP a HTTPS in produzione (App\Http\Middleware\ForceHttps).
    'force_https' => (bool) env('FILEDROP_FORCE_HTTPS', true),

    // Meta tag di verifica di Google Search Console (solo il valore di content="…").
    'google_site_verification' => env('GOOGLE_SITE_VERIFICATION'),

    // Validità degli URL presigned di download.
    // Breve: il browser inizia a scaricare subito (un download lungo continua anche dopo la
    // scadenza, la firma si controlla all'inizio) e un URL condiviso smette presto di funzionare.
    'download_url_ttl_minutes' => (int) env('FILEDROP_DOWNLOAD_URL_TTL', 5),

    // Dopo quante ore dall'inizio un upload mai completato viene considerato abbandonato
    // (record eliminato e multipart annullato su R2). Fino ad allora si può mettere in pausa e
    // riprendere. Non oltre la lifecycle rule "abort incomplete multipart" di R2 (1 giorno).
    'pending_ttl_hours' => 24,

    // Prefisso delle chiavi oggetto nel bucket.
    'key_prefix' => 'transfers',

    /*
    |--------------------------------------------------------------------------
    | Content-Security-Policy (App\Http\Middleware\SecurityHeaders)
    |--------------------------------------------------------------------------
    |
    | Host esterni ammessi oltre al sito stesso. Se una nuova funzione carica
    | script, stili, immagini, fetch o iframe da un altro dominio, aggiungilo qui.
    | mode: enforce (blocca), report (solo avvisi in console), off.
    |
    */
    'csp' => [
        'mode' => env('FILEDROP_CSP', 'enforce'),
        // Nessuno: Alpine (build CSP) e qrcode-generator sono in public/js/vendor, Turnstile gira nel
        // riquadro isolato (App\Support\CaptchaFrame). Uno script esterno qui potrebbe leggere la chiave.
        'script' => [],
        // I font sono in public/fonts (public/css/fonts.css): nessuna risorsa da altri siti.
        'style' => [],
        'font' => [],
        'img' => [],
        // FILEDROP_CSP_EXTRA_CONNECT: un host in più, solo per prove con uno storage locale.
        'connect' => array_values(array_filter(['https://*.r2.cloudflarestorage.com', env('FILEDROP_CSP_EXTRA_CONNECT')])),
        // L'origine del riquadro anti-bot si aggiunge da sola quando Turnstile è attivo.
        'frame' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Gestione abusi
    |--------------------------------------------------------------------------
    */

    // Dopo quante segnalazioni (da IP diversi) il link si disattiva da solo, in attesa
    // della tua decisione. Il file NON viene eliminato. 0 = mai in automatico.
    // Contano le connessioni diverse (IPv4 /24, IPv6 /48) e solo i motivi gravi qui sotto:
    // per gli altri motivi decide il gestore dall'area admin.
    'auto_disable_after_reports' => (int) env('FILEDROP_AUTO_DISABLE_AFTER_REPORTS', 3),
    'auto_disable_reasons' => ['csam', 'malware', 'phishing'],

    // Giorni per cui si conserva il record di un transfer disattivato per abuso (anche se scaduto).
    'disabled_retention_days' => (int) env('FILEDROP_DISABLED_RETENTION_DAYS', 90),

    // File conservati per le autorità: copia cifrata sotto questo prefisso, che non deve avere
    // nessuna Object Lifecycle Rule su R2. Resta finché il gestore non termina la conservazione.
    'hold_prefix' => 'quarantine',
    // Minimo di legge per la pedopornografia, dopo la segnalazione alla polizia: 45 giorni (art. 14-ter, c. 2, L. 269/1998).
    // Allo scadere non si cancella nulla da solo: l'admin mostra che il minimo è trascorso.
    'hold_min_days' => max(45, (int) env('FILEDROP_HOLD_MIN_DAYS', 45)),
    // Motivi per cui vale il minimo di legge. Gli altri file si conservano allo stesso modo, senza un termine fisso.
    'hold_min_days_reasons' => ['csam'],

    // Nome del computer principale, l'unico che può cancellare da R2 quando più copie del sito usano
    // lo stesso bucket. Si imposta con: php artisan app:set-primary
    'primary_host' => env('FILEDROP_PRIMARY_HOST', ''),

    // Storico dei link cancellati nell'admin (identificativo e date, nessun IP): giorni di conservazione.
    'deleted_history_days' => (int) env('FILEDROP_DELETED_HISTORY_DAYS', 30),

    // Token per vedere il dettaglio di /health (header Authorization: Bearer …). Vuoto = solo ok/error.
    'health_token' => env('HEALTH_TOKEN', ''),

    // Upload fermi: se un multipart non riceve byte nuovi per questi minuti la quota non usata torna
    // disponibile (app:release-stale-uploads, ogni 10 minuti). Se non è mai arrivato nulla viene
    // annullato, altrimenti si può riprendere entro pending_ttl_hours.
    'stale_upload_minutes' => (int) env('FILEDROP_STALE_UPLOAD_MINUTES', 30),

    // Per quanti giorni si conservano le segnalazioni (poi app:prune-transfers le elimina).
    'report_retention_days' => (int) env('FILEDROP_REPORT_RETENTION_DAYS', 365),

    /*
    |--------------------------------------------------------------------------
    | Dati del gestore (pagine Termini, Privacy, Cookie)
    |--------------------------------------------------------------------------
    |
    | Obbligatori per legge (D.Lgs. 70/2003 art. 7, GDPR art. 13, DSA art. 11-12).
    | I campi vuoti vengono omessi dalle pagine (senza nome compare il nome del sito).
    |
    */
    'legal' => [
        'operator_name' => env('FILEDROP_OPERATOR_NAME'),        // nome e cognome o ragione sociale
        'operator_address' => env('FILEDROP_OPERATOR_ADDRESS'),  // indirizzo completo
        'operator_vat' => env('FILEDROP_OPERATOR_VAT'),          // P.IVA, se ce l'hai (facoltativa)
        'contact_email' => env('FILEDROP_CONTACT_EMAIL'),        // contatto generale e privacy
        'abuse_email' => env('FILEDROP_ABUSE_EMAIL') ?: 'abuse@flashsend.it', // abusi e autorità
        'site_url' => env('APP_URL', 'https://flashsend.it'),
        'updated_on' => '2026-12-23',                            // data dell'ultima modifica dei testi (AAAA-MM-GG)
    ],
];

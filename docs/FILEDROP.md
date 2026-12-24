# FlashSend — guida tecnica

File sharing temporaneo **cifrato end-to-end** fino a 30 GB.
Il browser cifra il file (AES-256-GCM) e lo carica a pezzi **direttamente su Cloudflare R2**;
il destinatario lo scarica da R2 e lo decifra nel proprio browser.
Laravel gestisce solo metadati e firme degli URL: non vede mai i byte, la chiave, né il nome del file.

## 1. Installazione

Nessun build step: Alpine.js (build CSP), qrcode-generator, font e CSS sono file statici in `public/`, serviti dal sito.
Il codice dell'app è in `public/js/`:

| File | Cosa fa |
|------|---------|
| `public/js/filedrop-crypto.js` | AES-256-GCM a chunk, chiave, metadati cifrati, stream di decifratura |
| `public/js/uploader.js` | multipart: 3 parti in parallelo, retry ×3, velocità/ETA, pausa/ripresa, annulla |
| `public/js/downloader.js` | download in streaming + decifratura, pausa/ripresa, salvataggio su disco |

(Sono in `public/` e non in `resources/js/` perché senza Vite il browser deve poterli scaricare così come sono.)

```bash
composer install
php artisan migrate          # aggiunge le colonne multipart/cifratura alla tabella transfers
php artisan serve
```

Nel `.env`: credenziali `CLOUDFLARE_R2_*`, poi
`FILEDROP_MAX_SIZE_BYTES=32212254720` (30 GB, cioè 30 × 1024³) e `FILEDROP_CHUNK_SIZE_BYTES=52428800` (50 MB).

## 2. Configurazione del bucket R2

1. **Bucket privato** (niente dominio pubblico / r2.dev). API token "Object Read & Write" solo su quel bucket.
2. **CORS** (Settings → CORS Policy): incolla `docs/r2-cors.json` con le origini reali (`APP_URL`).
   - `PUT` serve all'upload delle parti, `GET` al download.
   - **`ETag` in `ExposeHeaders` è obbligatorio**: senza, il browser non può leggere l'ETag di ogni parte
     e `CompleteMultipartUpload` è impossibile (l'app mostra un errore esplicito).
   - `Range` in `AllowedHeaders` e `Content-Range` in `ExposeHeaders` servono a riprendere i download anche nei browser che per
     `Range` fanno prima una richiesta di controllo (preflight).
   - Metti solo le tue origini, mai `*`: gli URL firmati sono già un segreto, la CORS evita che altri
     siti li usino dal browser di un utente.
3. **Object Lifecycle Rules** (scadenze ammesse: 1, 3, 7, 15 o 30 giorni, default 3):

   | Prefisso | Azione |
   |----------|--------|
   | `transfers/1d/` | Elimina oggetti dopo 1 giorno |
   | `transfers/3d/` | Elimina oggetti dopo 3 giorni |
   | `transfers/7d/` | Elimina oggetti dopo 7 giorni |
   | `transfers/15d/` | Elimina oggetti dopo 15 giorni |
   | `transfers/30d/` | Elimina oggetti dopo 30 giorni |
   | (tutto il bucket) | **Abort incomplete multipart uploads dopo 1 giorno** |

   Freno ai costi (`App\Services\StorageBrake`): oltre `FILEDROP_LONG_EXPIRY_MAX_STORED_BYTES` occupati (default 2 TB, 0 = spento), upload in corso compresi, si possono scegliere solo 1 o 3 giorni. Le scadenze lunghe tornano da sole quando si libera spazio.

## 3. Scheduler

`app:prune-transfers` gira ogni ora: elimina i record scaduti e, per gli upload fermi in `uploading`
da più di 24 ore, chiama `AbortMultipartUpload` (le parti caricate su R2 altrimenti si pagano).

```
* * * * * cd /percorso/flashsend && php artisan schedule:run >> /dev/null 2>&1
```

## Limiti anti-abuso

- **Quote giornaliere** (si azzerano a mezzanotte, ora italiana), sui byte dichiarati all'avvio dell'upload:
  1 TB totale di caricamenti sul sito (`FILEDROP_TRAFFIC_LIMIT_BYTES`) e 30 GB per IP
  (`FILEDROP_DAILY_UPLOAD_LIMIT_PER_IP_BYTES`); `0` disattiva un limite. Se un upload viene annullato si restituiscono i byte mai caricati.
- **Dimensione firmata**: ogni URL di upload di una parte firma il `Content-Length` esatto
  (`FILEDROP_SIGN_PART_LENGTH=true`), quindi R2 rifiuta con 403 parti più grandi del dichiarato.
- Al massimo 10 upload al minuto e 50 al giorno per IP.

## 4. Come funziona

**Upload** (`uploader.js`)
1. Il browser genera una chiave AES-256 casuale e cifra `{nome, tipo}` → `encrypted_meta`.
2. `POST /api/transfers/multipart/init` (dimensione, encrypted_meta, scadenza, password) → R2 `CreateMultipartUpload`.
   Risposta: `uuid`, `upload_id`, `upload_token`, `chunk_size`, `parts_count`.
3. Per ogni chunk da 50 MB (`File.slice`): cifra → `POST …/multipart/presign-part` → `PUT` diretto su R2 → legge l'`ETag`.
   3 parti in parallelo, fino a 3 tentativi per parte (backoff 1 s, 2 s, URL nuovo a ogni tentativo).
4. `POST …/multipart/complete` con `[{PartNumber, ETag}]` → R2 `CompleteMultipartUpload`, poi una HEAD
   verifica che la dimensione sia quella attesa. Stato `ready`.
5. **Pausa, rete caduta, pagina chiusa** → `POST …/multipart/resume` dice quali parti sono già su R2 (`ListParts`) e il
   browser carica solo le altre. Finché l'invio non è finito chiave, token e impronta dei file stanno in localStorage
   (`flashsend.pending.v1`): riaperta la pagina si sceglie di nuovo lo stesso file. Limite: `pending_ttl_hours` (24) dall'inizio.
   Dopo `FILEDROP_STALE_UPLOAD_MINUTES` senza byte nuovi la quota non usata viene restituita e l'upload resta "parcheggiato":
   presign e complete rispondono 409 `upload_parked` finché resume non prenota di nuovo i byte che mancano. Se non è mai arrivata
   una parte viene annullato.
6. "Annulla" o errore definitivo → `POST …/multipart/abort` → `AbortMultipartUpload` + record eliminato.

Link finale: `https://…/t/{uuid}#key=<chiave base64url>`.

**Download** (`downloader.js`)
1. La pagina legge `#key=` (il frammento non viene mai inviato al server) e decifra nome e tipo.
2. "Scarica" → `POST /t/{uuid}/download` (CSRF, password, scadenza, limite, +1 download) → URL GET firmato (5 min).
3. `fetch` in streaming → decifratura chunk per chunk → file su disco con `showSaveFilePicker()` (Chrome/Edge,
   file oltre 1 GB) oppure Blob per i file più piccoli e gli altri browser.
4. **Pausa o rete caduta**: si riapre la connessione con `Range: bytes=N-` (per quasi tutti i browser è un header semplice, senza preflight; per gli altri la CORS del bucket ammette `Range`).
   Se l'URL è scaduto, `POST /api/transfers/{uuid}/download/resume` con il `resume_ticket` ricevuto al punto 2 ne dà uno nuovo senza
   contare un altro download. Il biglietto (`App\Services\DownloadTicket`) è cifrato con `APP_KEY` e vale `FILEDROP_DOWNLOAD_RESUME_HOURS` ore (24), mai oltre la
   scadenza, e non più di `FILEDROP_SELF_DESTRUCT_GRACE_HOURS` se c'è un limite di download. Con `FILEDROP_TRAFFIC_COUNT=both` e il tetto
   raggiunto risponde 429: il download si mette in pausa e mostra quando il conteggio riparte. Chiusa la pagina, il download ricomincia da capo.

## 5. Note di sicurezza

- **Formato cifrato**: ogni chunk è `IV (12 byte casuali) ‖ ciphertext ‖ tag GCM (16 byte)`.
  Come dati autenticati (AAD) ogni chunk include il proprio indice e un flag "ultimo blocco":
  chi controlla lo storage non può riordinare, duplicare o troncare il file senza che la decifratura fallisca.
- **Chiave solo nel link**: chi ha il link completo può decifrare. La password aggiunge un controllo lato
  server (l'URL di download non viene rilasciato senza `Hash::check`), quindi un link intercettato
  senza password non basta.
- **Cosa vede il server**: dimensione del file, scadenza, contatori, hash della password. Non nome, tipo o contenuto.
- **Token di upload**: solo chi ha avviato l'upload può firmare parti, completare o annullare (nel DB c'è solo l'hash).
- **Verifica dopo il complete**: la dimensione su R2 deve coincidere con quella dichiarata + 28 byte per parte.
- **HTTPS obbligatorio** in produzione: la Web Crypto API funziona solo in contesti sicuri (o su localhost).
- **Checksum SDK** disattivati nel disco `r2` (`request_checksum_calculation = when_required`): altrimenti
  gli URL firmati richiederebbero un checksum CRC32 che il browser non invia.
- **Script esterni**: nelle pagine del sito non ne gira nessuno. Cloudflare Turnstile sta in un iframe di un'altra origine,
  `https://verifica.flashsend.it/captcha` (`App\Support\CaptchaFrame`, `public/js/captcha.js`), che non può leggere né `#key=` né il
  localStorage del sito e manda alla pagina solo il token. L'host deve puntare allo stesso server (tunnel Cloudflare + DNS) e serve solo
  quella pagina (`CaptchaHost`): mai usare il dominio principale o `www`. `script-src` contiene solo il nonce, senza `'self'`, quindi si
  bloccano gli script che un proxy aggiunge senza nonce. Cloudflare però nel suo Web Analytics il nonce lo copia: per questo l'HTML esce con
  `Cache-Control: no-transform` (SecurityHeaders), che gli vieta di modificarlo; la compressione gzip delle pagine la fa il middleware.
  I commenti `<!--email_off-->` nei layout gli dicono di non riscrivere le email.
- **Rate limiting**: init 10/min e 50/giorno per IP; presign/complete/abort 600/min per IP e transfer
  (30 GB = ~615 parti); tentativi di download 10/min per IP e transfer.
- **Memoria**: in upload al massimo 3 chunk alla volta (~300 MB). In download con `showSaveFilePicker`
  c'è circa un chunk in memoria; con il fallback Blob il file intero passa dal browser, quindi per file
  enormi conviene Chrome o Edge su computer.

## 6. Test

```bash
php artisan test --filter=TransferFlowTest
```

I test usano un R2 finto in memoria: nessuna credenziale necessaria.

Gli script del browser (`public/js`) hanno i loro test in `tests/js`: cifratura, pacchetti, upload, download, pausa e ripresa.
Serve solo Node 22 o successivo, senza installare pacchetti:

```bash
node --test tests/js/*.test.mjs
```

`tests/js/formato.test.mjs` contiene dati cifrati con il formato attuale: se fallisce, i link già inviati non si aprirebbero più.
`tests/js/pagine.test.mjs` esegue anche il codice scritto dentro le pagine (`resources/views`): download, home, richieste di file,
casella e ricevuta. Prova la logica, non l'aspetto né un browser vero.

A ogni push e pull request GitHub esegue tutti questi test (`.github/workflows/tests.yml`).

## 7. Hardening e multilingua (dicembre 2026)

### HTTPS
- `ForceHttps` (middleware) fa redirect 301 a https in produzione; `TrustProxies` accetta X-Forwarded-* da 127.0.0.1 (Cloudflare Tunnel). Disattivabile con `FILEDROP_FORCE_HTTPS=false`.
- Se un giorno usi Nginx davanti all'app:

```nginx
server {
    listen 80;
    listen [::]:80;
    server_name flashsend.it www.flashsend.it;
    return 301 https://$host$request_uri;
}
```

### Font
- Inter variabile in `public/fonts/` (latin e latin-ext, licenza OFL), dichiarato in `public/css/fonts.css`. Nessuna richiesta a bunny.net o Google Fonts:
  la CSP (`style-src`, `font-src`) ammette solo il nostro dominio.

### CSS statico (Tailwind Standalone CLI, senza Node/Vite)
Windows, nella cartella del progetto:

```bat
curl -L -o tailwindcss.exe https://github.com/tailwindlabs/tailwindcss/releases/download/v4.3.5/tailwindcss-windows-x64.exe
tailwindcss.exe -i resources/css/flashsend.css -o public/css/app.css --minify
```

Rilancia il secondo comando ogni volta che aggiungi classi nuove nelle viste o in `public/js`. Se `public/css/app.css` manca, il layout torna al CDN di Tailwind (e la CSP si allarga da sola).

### Alpine CSP
Alpine è la build `@alpinejs/csp` servita da `public/js/vendor/`. Niente `unsafe-eval`: nelle viste solo espressioni semplici (niente `?.`, template string, arrow function, più istruzioni, `window`/`Math`); la logica va nei metodi di `Alpine.data(...)`.

### Lingue
- Testi in `lang/en.json` e `lang/it.json` (chiave = frase italiana). Nuova lingua: copia `en.json` in `lang/es.json`, traduci i valori e aggiungi `'es' => 'ES'` in `config/filedrop.php` → `locales`.
- Scelta lingua: `?lang=xx` (salvata nel cookie `locale`) → cookie → `Accept-Language` → `FILEDROP_DEFAULT_LOCALE` (en).
- Guide SEO: ogni guida ha due voci in `config/seo.php`, `pages` (italiano) e `pages_en` (inglese, con `it` = slug italiano), e due viste: `resources/views/seo/{slug}` e `resources/views/en/seo/{slug}`. Rotte, sitemap, footer, hreflang e selettore EN/IT si aggiornano da soli (`App\Support\SeoGuides`). La lingua dipende dall'indirizzo, non dal browser. I dati sui concorrenti (SwissTransfer, WeTransfer) vanno ricontrollati ogni tanto sulle loro pagine.
- Pagine legali e /sicurezza inglesi in `resources/views/en/`.
- Nel JavaScript: `FlashSendI18n.t('Frase italiana', {n: 1})`; nelle viste Alpine: `$t('...')`.
- `/request` è l'alias inglese di `/richiedi`.

### Abusi
- `php artisan transfers:nuke <uuid|link> [--reason=...] [--block]`: cancella il file da R2 (o annulla il multipart), il link risponde 410, evento `admin_nuke` nel log di sicurezza. Se il file è conservato per le autorità o ha una segnalazione per abusi su minori aperta, si rifiuta; lo stesso fa `app:disable-transfer`, che con `--keep-file` disattiva il link e lascia aperta la segnalazione.
- **Quarantena**: i link disattivati in automatico, o messi in quarantena dall'admin, vengono spostati da `app:preserve-held-transfers` (ogni minuto) in `quarantine/{uuid}/payload.enc`. Non creare mai una lifecycle rule su `quarantine/`. Finisce solo dall'admin ("Falso positivo" o "Elimina definitivamente"; per gli abusi su minori non prima di 45 giorni).
- **Segnalazioni per abusi su minori**: anche una sola scrive nel log una riga `CRITICAL` ("SEGNALAZIONE CSAM") e fa spostare il file in `quarantine/` entro un minuto, fuori dalle lifecycle rule. Il link resta attivo fino alla soglia automatica o alla decisione dell'admin; finché la segnalazione è aperta nulla cancella il file. Se il mittente chiede di eliminarlo il link si spegne e il file va in quarantena: con "Falso positivo" viene poi cancellato.
- **Avvisi**: a ogni segnalazione `App\Services\Admin\ReportAlerts` mette in coda un messaggio Telegram per il titolare (admin → Avvisi, dove si collega il bot). Solo motivo e stato del link, nessun dato personale. Un avviso all'ora per link, al massimo 30 all'ora per gli abusi su minori e 10 per gli altri motivi. Il server deve poter raggiungere `api.telegram.org`. Token e chat sono in `admin_alerts`, cifrati con `APP_KEY`.
- **Ban**: IP o reti con scadenza (admin → IP bloccati, `App\Services\BanList`).

### Area admin
- Secondo fattore obbligatorio: si attiva dal sito al primo accesso (QR e 8 codici di recupero). Telefono e codici persi: `php artisan app:admin-totp --off`. Finché è spento il login mostra il campo del codice, non obbligatorio, solo se c'è almeno un altro amministratore attivo.
- Facoltativi nel `.env`: `ADMIN_ALLOWED_IPS` (IP o reti separati da virgola), `ADMIN_ACCESS_TEAM_DOMAIN` + `ADMIN_ACCESS_AUD` (Cloudflare Access), `ADMIN_IDLE_MINUTES` (15), `ADMIN_AUDIT_LOG_DAYS` (365).
- Le regole delle azioni stanno in `App\Services\Admin\Moderation`, non nei controller.

### Tetto dei caricamenti
- `FILEDROP_TRAFFIC_LIMIT_BYTES` (1 TB, 0 = nessuno), `FILEDROP_TRAFFIC_PERIOD` (`daily` o `monthly`), `FILEDROP_TRAFFIC_COUNT` (`upload`, predefinito: i download non si bloccano mai; `both` conta anche i download). Vedi `App\Services\TrafficCap`.

### Visitatori
- `App\Services\VisitorCounter`: IP diversi al giorno (ora italiana, IPv6 a /64), pagine pubbliche soltanto, bot esclusi. HMAC con sale giornaliero in `visitor_hashes`, eliminato ogni ora da `admin-prune` per i giorni finiti; in `visitor_days` restano solo i totali. Chi torna in un altro giorno conta di nuovo.

### Più copie del sito sullo stesso bucket R2
- `php artisan app:set-primary` sul server principale scrive `FILEDROP_PRIMARY_HOST` nel `.env`. Le copie con lo stesso valore non possono cancellare nulla da R2. Dopo uno spostamento si rilancia sul server nuovo.
- Senza questo valore la pulizia degli orfani è rifiutata.

- Una segnalazione per IP per trasferimento (doppione → 409). Dopo 3 segnalazioni da reti diverse per abusi su minori, malware o phishing il link si disattiva subito (evento `auto_disabled`): il server non firma più URL, quelli già emessi scadono entro 5 minuti.

### Scheduler su Linux (crontab)

```
* * * * * cd /percorso/flashsend && php artisan schedule:run >> /dev/null 2>&1
```

Su Windows: `php artisan schedule:work`.

### Variabili .env nuove (tutte facoltative)
`KOFI_URL` (o `FILEDROP_DONATE_URL`; link nella navbar, dopo l'upload e al tetto del sito, vuoto = nascosto), `GOOGLE_SITE_VERIFICATION`, `FILEDROP_PREVIEW_MAX_BYTES` (100 MB), `FILEDROP_ZIP_MEMORY_MAX_BYTES` (1 GB), `FILEDROP_DEFAULT_LOCALE` (en), `FILEDROP_FORCE_HTTPS`, `DB_JOURNAL_MODE`/`DB_SYNCHRONOUS`/`DB_BUSY_TIMEOUT`.

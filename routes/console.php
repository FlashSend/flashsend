<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
| Pulizie automatiche. Servono lo scheduler sempre acceso:
|  - Windows : "php artisan schedule:work" accanto al server.
|  - Linux/VPS: una riga in crontab -e dell'utente che esegue il sito:
|      * * * * * cd /percorso/flashsend && php artisan schedule:run >> /dev/null 2>&1
| Verifica con: php artisan schedule:list
|
| app:prune-transfers (ogni ora):
|   - transfer scaduti o arrivati al limite di download → record eliminati, file tolti da R2
|   - upload multipart mai completati da oltre 24 h (filedrop.pending_ttl_hours) → abort su R2
|   - segnalazioni più vecchie di filedrop.report_retention_days
| app:release-stale-uploads (ogni 10 minuti):
|   - upload multipart che non ricevono byte da filedrop.stale_upload_minutes → quota giornaliera
|     non usata restituita; annullati solo se non è mai arrivato nulla, altrimenti si possono riprendere
| app:preserve-held-transfers (ogni minuto):
|   - file conservati per le autorità, o con una segnalazione per abusi su minori da esaminare →
|     spostati in quarantine/, che R2 non cancella da solo
| security-log-prune (ogni ora, registrato in App\Providers\AdminServiceProvider):
|   - righe del registro di sicurezza (IP) più vecchie di 30 giorni (SECURITY_LOG_DAYS)
| I log di Laravel (LOG_STACK=daily) si cancellano da soli dopo LOG_DAILY_DAYS=30 giorni.
*/
Schedule::command('app:prune-transfers')->hourly()->withoutOverlapping();

// File conservati per le autorità: copia fuori dalle lifecycle rule di R2, appena possibile.
// Il blocco dura 60 minuti: se il PC si spegne a metà copia si riprova entro un'ora.
Schedule::command('app:preserve-held-transfers')->everyMinute()->withoutOverlapping(60);

// Upload fermi (nessun byte nuovo da 30 minuti): quota non usata restituita, chi è in pausa può riprendere.
Schedule::command('app:release-stale-uploads')->everyTenMinutes()->withoutOverlapping();

// Segnale di vita per /health e per l'admin.
Schedule::call(fn () => \Illuminate\Support\Facades\Cache::put(\App\Services\HealthCheck::HEARTBEAT, time(), now()->addDay()))
    ->everyMinute()->name('heartbeat');

// Coda: un worker al minuto che si ferma quando non c'è più lavoro (nessun processo in più da avviare).
Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=5')->everyMinute()->withoutOverlapping(60);
Schedule::command('queue:prune-failed --hours=720')->daily();

// Una volta al giorno: file orfani e upload abbandonati su R2. Solo elenco, si elimina dall'admin.
Schedule::job(new \App\Jobs\ReconcileStorageJob)->dailyAt('04:10');

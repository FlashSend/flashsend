<?php

/*
|--------------------------------------------------------------------------
| Area admin (statistiche e gestione segnalazioni)
|--------------------------------------------------------------------------
|
| Il titolare è definito nel file .env; altri amministratori si aggiungono dalla
| pagina "Amministratori" (tabella admin_users, ognuno con password e 2FA propri). La password non è mai salvata in
| chiaro: ADMIN_PASSWORD_HASH contiene l'hash bcrypt. Per cambiarla:
|
|   php artisan app:admin-password
|
| Se ADMIN_PASSWORD_HASH è vuoto l'area admin è spenta (tutte le URL danno 404).
|
*/

return [

    // Percorso dell'area admin, es. "nome-a-caso-lungo" → https://tuosito.it/nome-a-caso-lungo
    // Non è linkato da nessuna parte: usa un nome difficile da indovinare.
    'path' => trim((string) env('ADMIN_PATH', 'admin'), '/') ?: 'admin',

    'username' => (string) env('ADMIN_USERNAME', 'admin'),

    // Hash bcrypt della password (mai la password in chiaro).
    'password_hash' => (string) env('ADMIN_PASSWORD_HASH', ''),

    // Segreto del secondo fattore, se lo vuoi nel .env. Di solito è vuoto: si attiva dall'area admin e sta cifrato nel database.
    // Telefono perso e codici di recupero finiti: php artisan app:admin-totp --off
    'totp_secret' => (string) env('ADMIN_TOTP_SECRET', ''),

    // Secondo fattore obbligatorio: chi entra senza averlo attivato deve farlo subito.
    'require_totp' => (bool) env('ADMIN_REQUIRE_TOTP', true),

    // Facoltativo: IP o reti da cui si può aprire l'area admin, separati da virgola. Vuoto = tutti.
    'allowed_ips' => array_values(array_filter(array_map('trim', explode(',', (string) env('ADMIN_ALLOWED_IPS', ''))))),

    // Facoltativo: Cloudflare Access davanti all'area admin. Servono entrambi i valori:
    // il dominio del team (es. nome.cloudflareaccess.com) e l'Application Audience (AUD).
    'access_team_domain' => (string) env('ADMIN_ACCESS_TEAM_DOMAIN', ''),
    'access_audience' => (string) env('ADMIN_ACCESS_AUD', ''),

    // Livelli di accesso per gli altri amministratori (pagina "Amministratori"). Il titolare del .env ha sempre "full".
    // full: tutto come il titolare, tranne gestire gli altri account. readonly: solo consultazione.
    'roles' => ['full' => 'Completo', 'readonly' => 'Solo consultazione'],

    // Validità del link monouso con cui un nuovo amministratore sceglie password e secondo fattore.
    'invite_hours' => (int) env('ADMIN_INVITE_HOURS', 48),

    // Dopo quanti minuti di inattività la sessione admin scade.
    'idle_minutes' => (int) env('ADMIN_IDLE_MINUTES', 15),

    // Durata massima di una sessione admin, anche se attiva.
    'max_session_hours' => 12,

    // Log di sicurezza (IP in chiaro): giorni di conservazione. Deve coincidere con la Privacy.
    'security_log_days' => (int) env('SECURITY_LOG_DAYS', 30),

    // Registro delle azioni dell'admin: giorni di conservazione (l'IP si toglie dopo security_log_days).
    'audit_log_days' => (int) env('ADMIN_AUDIT_LOG_DAYS', 365),

    // Spazio occupato su R2: soglia per la barra e percentuale da cui avvisare. Non blocca nulla.
    'storage_alert_bytes' => (int) env('ADMIN_STORAGE_ALERT_BYTES', 1099511627776),
    'storage_alert_percent' => 80,

    // Prezzi Cloudflare R2 (Standard), per la stima dei costi.
    // https://developers.cloudflare.com/r2/pricing/
    'r2_pricing' => [
        'storage_gb_month' => (float) env('ADMIN_R2_PRICE_GB_MONTH', 0.0185),
        'free_storage_gb' => 10,
        'class_a_per_million' => 4.50,
        'free_class_a' => 1_000_000,
        'class_b_per_million' => 0.36,
        'free_class_b' => 10_000_000,
    ],

    // Contatori anonimi dei passaggi sulla home (temporanei, vedi App\Services\Funnel).
    // false = spenti del tutto: la home non li manda, l'indirizzo risponde 404, l'admin non li mostra.
    'funnel' => (bool) env('ADMIN_FUNNEL', true),
];

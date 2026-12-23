<?php

namespace App\Services\Admin;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Registro delle azioni dell'admin: chi, cosa, quando, su cosa e con quale esito. Solo aggiunte. */
class AuditLog
{
    public const ACTIONS = [
        'login' => 'Accesso',
        'funnel_purge' => 'Contatori dei passaggi cancellati',
        'login_recovery' => 'Accesso con codice di recupero',
        'logout' => 'Uscita',
        'two_factor_enabled' => '2FA attivata',
        'recovery_codes' => 'Nuovi codici di recupero',
        'disable' => 'Link disattivato',
        'enable' => 'Link riattivato',
        'delete' => 'Link e file cancellati',
        'hold' => 'Messo in quarantena',
        'release' => 'Quarantena terminata, file eliminato',
        'false_positive' => 'Falso positivo',
        'resolve' => 'Segnalazione chiusa',
        'ban' => 'Ban aggiunto',
        'unban' => 'Ban rimosso',
        'unban_all' => 'Tutti i ban rimossi',
        'export' => 'Pacchetto per le autorità scaricato',
        'download_copy' => 'Copia cifrata scaricata',
        'storage_check' => 'Controllo di R2 avviato',
        'storage_cleanup' => 'Pulizia degli orfani avviata',
        'prune_expired' => 'Pulizia dei file scaduti avviata',
        'traffic_reset' => 'Contatore del tetto azzerato',
        'traffic_limit' => 'Tetto del sito modificato',
        'retry_jobs' => 'Job falliti rimessi in coda',
        'feedback' => 'Feedback aggiornato',
        'alerts_token' => 'Bot Telegram inserito',
        'alerts_on' => 'Avvisi su Telegram attivati',
        'alerts_off' => 'Avvisi su Telegram spenti',
        'admin_invite' => 'Amministratore aggiunto',
        'admin_reset' => 'Nuovo link di accesso creato',
        'admin_disable' => 'Accesso tolto',
        'admin_enable' => 'Accesso ridato',
        'admin_role' => 'Permessi cambiati',
        'admin_delete' => 'Amministratore eliminato',
        'admin_setup' => 'Password e 2FA impostati dal link',
    ];

    public function record(string $action, ?string $target = null, array $details = [], string $outcome = 'ok', ?string $actor = null): void
    {
        try {
            DB::table('admin_audit_log')->insert([
                'actor' => $actor ?? AdminAccounts::currentName(),
                'ip' => (string) request()->ip(),
                'action' => $action,
                'target' => $target,
                'outcome' => $outcome,
                'details' => $details === [] ? null : json_encode($details, JSON_UNESCAPED_UNICODE),
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::error('Registro admin non scritto', ['action' => $action, 'target' => $target, 'error' => $e->getMessage()]);
        }
    }

    public function prune(): int
    {
        DB::table('admin_audit_log')->whereNotNull('ip')
            ->where('created_at', '<', now()->subDays(\App\Services\SecurityLog::days()))->update(['ip' => null]);

        return DB::table('admin_audit_log')->where('created_at', '<', now()->subDays((int) config('admin.audit_log_days')))->delete();
    }
}

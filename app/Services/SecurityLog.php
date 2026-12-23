<?php

namespace App\Services;

use App\Models\Transfer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Registro di sicurezza (vedi Privacy): IP, data/ora, tipo di evento, eventuale UUID del transfer.
 * Mai chiavi, nomi di file o contenuti (il server non li conosce comunque).
 * Si cancella da solo dopo admin.security_log_days giorni (prune(), lanciato ogni ora).
 */
class SecurityLog
{
    public const EVENTS = [
        'upload_started' => 'Upload iniziato',
        'upload_completed' => 'Upload completato',
        'upload_stalled' => 'Upload fermo annullato (quota restituita)',
        'upload_parked' => 'Upload fermo in pausa (quota restituita)',
        'upload_blocked' => 'Upload bloccato (IP bloccato)',
        'upload_rejected' => 'Upload rifiutato (limiti o captcha)',
        'download' => 'Download',
        'wrong_password' => 'Password errata',
        'password_locked' => 'Blocco per troppe password errate',
        'traffic_limit' => 'Rifiutato: tetto del sito raggiunto',
        'rate_limited' => 'Troppe richieste',
        'report' => 'Segnalazione di abuso',
        'deleted_by_sender' => 'Eliminato dal mittente',
        'request_created' => 'Richiesta di file creata',
        'admin_login' => 'Accesso admin',
        'admin_login_failed' => 'Accesso admin fallito',
        'admin_disable' => 'Admin: link disattivato',
        'admin_block_ip' => 'Admin: IP bloccato',
        'admin_delete' => 'Admin: link e file cancellati',
        'admin_hold' => 'Admin: file conservato per le autorità',
        'admin_release_hold' => 'Admin: conservazione terminata, copia eliminata',
        'auto_hold' => 'Conservato in automatico (link disattivato dalle segnalazioni)',
        'admin_nuke' => 'Rimosso per abuso (transfers:nuke, file eliminato da R2)',
        'auto_disabled' => 'Disattivato in automatico (segnalazioni da più IP)',
    ];

    /** Gruppi per il filtro dell'admin. */
    public const GROUPS = [
        'caricamenti' => ['Caricamenti', ['upload_started', 'upload_completed', 'request_created', 'deleted_by_sender']],
        'download' => ['Download', ['download']],
        'errori' => ['Errori e blocchi', ['upload_stalled', 'upload_parked', 'upload_blocked', 'upload_rejected', 'wrong_password', 'password_locked', 'rate_limited', 'traffic_limit', 'admin_login_failed']],
        'abusi' => ['Segnalazioni', ['report', 'auto_disabled', 'auto_hold', 'admin_nuke']],
        'admin' => ['Admin', ['admin_login', 'admin_disable', 'admin_block_ip', 'admin_delete', 'admin_hold', 'admin_release_hold']],
    ];

    private static bool $tableReady = false;

    public static function days(): int
    {
        return max(1, (int) config('admin.security_log_days', 30));
    }

    /** Non lancia mai eccezioni: il log non deve rompere il sito. */
    public function record(string $event, ?string $ip, ?string $transferUuid = null, ?int $status = null): void
    {
        try {
            $this->ensureTable();
            DB::table('security_log')->insert([
                'event' => mb_substr($event, 0, 32),
                'ip' => mb_substr((string) $ip, 0, 45),
                'transfer_uuid' => $transferUuid && preg_match('/^[0-9a-f-]{36}$/i', $transferUuid) ? strtolower($transferUuid) : null,
                'status' => $status,
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Log di sicurezza non scritto', ['error' => $e->getMessage()]);
        }
    }

    public function prune(): int
    {
        $this->ensureTable();

        // Le righe dei transfer conservati per le autorità, o con una segnalazione per abusi su minori ancora da
        // esaminare, restano finché dura la conservazione o l'esame.
        return DB::table('security_log')
            ->where('created_at', '<', now()->subDays(self::days()))
            ->where(fn ($q) => $q->whereNull('transfer_uuid')
                ->orWhereNotIn('transfer_uuid', Transfer::query()->toPreserve()->select('uuid')))
            ->delete();
    }

    /** 198.51.100.7 → 198.51.x.x · 2a01:4f8:1:2::5 → 2a01:4f8:x:x:… · ::1 → 0:0:x:x:… */
    public static function mask(string $ip): string
    {
        $packed = @inet_pton(explode('/', $ip, 2)[0]); // anche una rete, es. 203.0.113.0/24 (ban)
        if ($packed === false) {
            return $ip === '' ? '' : '…'; // non è un indirizzo: meglio non mostrarlo
        }

        // IPv4 scritto come IPv6 (::ffff:198.51.100.7): si maschera come IPv4.
        if (strlen($packed) === 16 && str_starts_with($packed, str_repeat("\0", 10)."\xff\xff")) {
            $packed = substr($packed, 12);
        }
        if (strlen($packed) === 4) {
            return ord($packed[0]).'.'.ord($packed[1]).'.x.x';
        }

        // I primi due gruppi veri, anche quando l'indirizzo è abbreviato con "::".
        [, $first, $second] = unpack('n2', $packed);

        return dechex($first).':'.dechex($second).':x:x:…';
    }

    /** Crea la tabella se manca (così non serve lanciare migrate sul PC). */
    public function ensureTable(): void
    {
        if (self::$tableReady) {
            return;
        }

        if (! Cache::get('security_log:table') && ! Schema::hasTable('security_log')) {
            Schema::create('security_log', function (Blueprint $table) {
                $table->id();
                $table->string('event', 32)->index();
                $table->string('ip', 45)->index();
                $table->uuid('transfer_uuid')->nullable()->index();
                $table->unsignedSmallInteger('status')->nullable();
                $table->timestamp('created_at')->index();
            });
        }

        Cache::forever('security_log:table', true);
        self::$tableReady = true;
    }
}

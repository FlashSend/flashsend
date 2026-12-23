<?php

namespace App\Models;

use App\Services\AbuseGuard;
use App\Support\Size;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;

/**
 * Un "transfer" è un singolo file caricato direttamente su R2.
 *
 * Il database contiene solo metadati: i byte vivono esclusivamente nel bucket.
 *
 * @property string $uuid
 * @property string|null $original_name  null per i transfer cifrati (il nome è in encrypted_meta)
 * @property string $object_key
 * @property int $size_bytes
 * @property string|null $mime_type
 * @property string|null $r2_upload_id
 * @property bool $is_encrypted
 * @property int|null $chunk_size_bytes
 * @property int|null $parts_count
 * @property string|null $encrypted_meta
 * @property string|null $password_hash
 * @property string $upload_token_hash
 * @property string $status
 * @property \Illuminate\Support\Carbon|null $completed_at
 * @property \Illuminate\Support\Carbon $expires_at
 * @property int $download_count
 * @property int|null $max_downloads
 * @property \Illuminate\Support\Carbon|null $disabled_at  link disattivato per abuso
 * @property string|null $disabled_reason
 * @property \Illuminate\Support\Carbon|null $held_at  file conservato per le autorità da questa data
 * @property string|null $held_object_key  copia su R2 fuori dalle lifecycle rule (null = copia non ancora fatta)
 * @property string|null $held_error  perché la copia non è riuscita
 * @property string|null $uploader_ip_hash
 * @property string|null $request_uuid   caricato verso una richiesta di file
 * @property string|null $wrapped_key    chiave del file avvolta per il richiedente
 * @property \Illuminate\Support\Carbon|null $first_downloaded_at
 * @property \Illuminate\Support\Carbon|null $last_downloaded_at
 * @property string|null $download_token_hash  SHA-256 del token derivato dalla chiave
 */
class Transfer extends Model
{
    use HasUuids;

    public const STATUS_PENDING = 'pending';     // upload singolo (legacy) non ancora confermato
    public const STATUS_UPLOADING = 'uploading'; // multipart in corso
    public const STATUS_READY = 'ready';

    protected $primaryKey = 'uuid';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'original_name',
        'object_key',
        'size_bytes',
        'mime_type',
        'r2_upload_id',
        'is_encrypted',
        'chunk_size_bytes',
        'parts_count',
        'encrypted_meta',
        'password_hash',
        'upload_token_hash',
        'status',
        'completed_at',
        'expires_at',
        'max_downloads',
        'uploader_ip_hash',
        'request_uuid',
        'wrapped_key',
        'download_token_hash',
    ];

    /** Segreti che non devono mai finire in una risposta JSON. */
    protected $hidden = [
        'password_hash',
        'upload_token_hash',
        'object_key',
        'r2_upload_id',
        'uploader_ip_hash',
        'disabled_reason',
        'held_at',
        'held_object_key',
        'held_error',
        'download_token_hash',
    ];

    protected $attributes = [
        'status' => self::STATUS_PENDING,
        'download_count' => 0,
    ];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'download_count' => 'integer',
            'max_downloads' => 'integer',
            'is_encrypted' => 'boolean',
            'chunk_size_bytes' => 'integer',
            'parts_count' => 'integer',
            'expires_at' => 'datetime',
            'completed_at' => 'datetime',
            'disabled_at' => 'datetime',
            'held_at' => 'datetime',
            'first_downloaded_at' => 'datetime',
            'last_downloaded_at' => 'datetime',
        ];
    }

    public function reports(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(AbuseReport::class, 'transfer_uuid', 'uuid');
    }

    /** Stato per l'area admin: [etichetta, colore]. */
    public function adminState(): array
    {
        return match (true) {
            $this->isHeld() => ['In quarantena', 'amber'],
            $this->isDisabled() => ['Disattivato', 'rose'],
            ! $this->isReady() => ['Upload in corso', 'slate'],
            $this->isExpired() => ['Scaduto', 'slate'],
            $this->hasReachedDownloadLimit() => ['Download esauriti', 'slate'],
            default => ['Attivo', 'emerald'],
        };
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /* ------------------------------------------------------------------ */
    /*  Stato                                                              */
    /* ------------------------------------------------------------------ */

    public function isProtected(): bool
    {
        return $this->password_hash !== null;
    }

    public function isReady(): bool
    {
        return $this->status === self::STATUS_READY;
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    public function hasReachedDownloadLimit(): bool
    {
        return $this->max_downloads !== null && $this->download_count >= $this->max_downloads;
    }

    /** Disattivato dal gestore (segnalazione di abuso o violazione dei Termini). */
    public function isDisabled(): bool
    {
        return $this->disabled_at !== null;
    }

    /** Conservato per le autorità: niente lo elimina finché il gestore non termina la conservazione. */
    public function isHeld(): bool
    {
        return $this->held_at !== null;
    }

    /** Il file è sotto quarantine/, dove R2 non cancella nulla da solo. Può esserlo anche con il link attivo. */
    public function inQuarantine(): bool
    {
        return str_starts_with($this->object_key, config('filedrop.hold_prefix').'/');
    }

    /** Ha una segnalazione per abusi su minori ancora da esaminare. */
    public function hasOpenMinorsReport(): bool
    {
        return $this->newQuery()->whereKey($this->uuid)->whereHas('reports', self::openMinorsReport(...))->exists();
    }

    /** Il mittente voleva eliminarlo, ma c'era una segnalazione da esaminare: se è infondata si cancella tutto. */
    public function senderAskedDeletion(): bool
    {
        return $this->disabled_reason === AbuseGuard::DELETE_REQUESTED;
    }

    /** Il file può essere scaricato adesso? */
    public function isAvailable(): bool
    {
        return $this->isReady() && ! $this->isDisabled() && ! $this->isExpired() && ! $this->hasReachedDownloadLimit();
    }

    /**
     * Upload completato: passa a "ready" solo se è ancora in corso, con un solo UPDATE. Le chiamate a R2 prima di
     * questo punto durano, e nel frattempo l'upload può essere stato annullato (save() non se ne accorgerebbe).
     *
     * @return bool false se il record non c'è più o non è più in corso
     */
    public function markReady(): bool
    {
        $now = now();
        $done = static::whereKey($this->uuid)
            ->where('status', self::STATUS_UPLOADING)
            ->where('r2_upload_id', $this->r2_upload_id)
            ->update(['status' => self::STATUS_READY, 'r2_upload_id' => null, 'completed_at' => $now, 'updated_at' => $now]) === 1;

        if ($done) {
            // Una query diretta non fa scattare gli eventi: qui si aggiorna il model e si avvisa chi ascolta
            // Transfer::updated (contatori in AdminServiceProvider), una volta sola.
            $this->forceFill(['status' => self::STATUS_READY, 'r2_upload_id' => null, 'completed_at' => $now, 'updated_at' => $now]);
            $this->syncChanges();
            $this->syncOriginal();
            $this->fireModelEvent('updated', false);
        }

        return $done;
    }

    public function checkPassword(?string $password): bool
    {
        if (! $this->isProtected()) {
            return true;
        }

        return is_string($password) && $password !== '' && Hash::check($password, $this->password_hash);
    }

    /**
     * Token di download derivato dalla chiave (HMAC nel browser): prova che chi chiede il
     * download ha il link completo. I transfer creati prima di questa verifica non lo hanno.
     */
    public function checkDownloadToken(mixed $token): bool
    {
        if ($this->download_token_hash === null) {
            return true;
        }

        return is_string($token) && hash_equals($this->download_token_hash, hash('sha256', $token));
    }

    public function checkUploadToken(?string $token): bool
    {
        return is_string($token) && hash_equals($this->upload_token_hash, hash('sha256', $token));
    }

    /**
     * Dimensione attesa dell'oggetto su R2: ogni chunk cifrato porta con sé
     * IV (12 byte) e tag di autenticazione GCM (16 byte).
     */
    public function encryptedSizeBytes(): int
    {
        if (! $this->is_encrypted) {
            return $this->size_bytes;
        }

        return $this->size_bytes + $this->parts_count * config('filedrop.chunk_overhead_bytes');
    }

    /**
     * Dimensione esatta su R2 della parte $partNumber (1-based): tutte le parti
     * sono lunghe un chunk tranne l'ultima, più IV + tag se cifrate.
     */
    public function encryptedPartSize(int $partNumber): int
    {
        $chunk = (int) $this->chunk_size_bytes;
        $plain = $partNumber < $this->parts_count
            ? $chunk
            : $this->size_bytes - ($this->parts_count - 1) * $chunk;

        return $plain + ($this->is_encrypted ? (int) config('filedrop.chunk_overhead_bytes') : 0);
    }

    /* ------------------------------------------------------------------ */
    /*  Presentazione                                                      */
    /* ------------------------------------------------------------------ */

    public function humanSize(): string
    {
        return Size::human($this->size_bytes);
    }

    public function downloadsLeft(): ?int
    {
        return $this->max_downloads === null ? null : max(0, $this->max_downloads - $this->download_count);
    }

    /* ------------------------------------------------------------------ */
    /*  Scope                                                              */
    /* ------------------------------------------------------------------ */

    /** Segnalazione aperta per un motivo con l'obbligo di conservazione (abusi su minori). */
    private static function openMinorsReport(Builder $query): void
    {
        $query->where('status', AbuseReport::STATUS_OPEN)->whereIn('reason', (array) config('filedrop.hold_min_days_reasons'));
    }

    /**
     * File da tenere al sicuro in quarantine/: conservati per le autorità, oppure con una segnalazione per abusi su
     * minori ancora da esaminare (in questo caso il link resta attivo).
     */
    public function scopeToPreserve(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_READY)->where(fn (Builder $q) => $q
            ->whereNotNull('held_at')
            ->orWhereHas('reports', self::openMinorsReport(...)));
    }

    /**
     * Transfer da rimuovere: scaduti, upload mai completati, oppure "autodistrutti"
     * (limite di download raggiunto da qualche ora: il tempo di finire l'ultimo download).
     */
    public function scopePrunable(Builder $query): Builder
    {
        // I file conservati per le autorità non si toccano mai in automatico. Nemmeno quelli con una segnalazione per
        // abusi su minori ancora aperta: basta una segnalazione, che da sola non disattiva il link (sotto la soglia di
        // filedrop.auto_disable_after_reports chiunque potrebbe far sparire file altrui). Aspettano che l'admin decida:
        // finché è aperta nemmeno la segnalazione si elimina (app:prune-transfers), qualunque sia la sua età.
        //
        // Qui si ferma solo la pulizia dell'app: sotto transfers/{giorni}d/ la Object Lifecycle Rule di R2 cancella il file
        // comunque intorno alla scadenza. Per questo app:preserve-held-transfers lo sposta entro un minuto in
        // quarantine/, che non ha regole. LIMITE: se lo spostamento non riesce prima della scadenza il file si perde
        // (la riga "critical" di AbuseGuard::report serve anche a questo).
        return $query->whereNull('held_at')->whereDoesntHave('reports', self::openMinorsReport(...))->where(function (Builder $q) {
            // I transfer disattivati per abuso restano (record e segnalazioni) per filedrop.disabled_retention_days
            // dopo la disattivazione, anche se scaduti: servono al gestore e alle autorità.
            $q->where(fn (Builder $q) => $q->where('expires_at', '<', now())->where(fn (Builder $q) => $q
                    ->whereNull('disabled_at')
                    ->orWhere('disabled_at', '<', now()->subDays((int) config('filedrop.disabled_retention_days', 90)))))
                ->orWhere(function (Builder $q) {
                    $q->where('status', self::STATUS_READY)
                        ->whereNull('disabled_at') // disattivato per abuso: vale la regola sopra
                        ->whereNotNull('max_downloads')
                        ->whereColumn('download_count', '>=', 'max_downloads')
                        ->where('last_downloaded_at', '<', now()->subHours((int) config('filedrop.self_destruct_grace_hours')));
                })
                ->orWhere(function (Builder $q) {
                    $q->whereIn('status', [self::STATUS_PENDING, self::STATUS_UPLOADING])
                        ->where('created_at', '<', now()->subHours(config('filedrop.pending_ttl_hours')));
                });
        });
    }
}

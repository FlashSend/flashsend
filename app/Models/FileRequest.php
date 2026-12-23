<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Richiesta di file ("chiedimi un file"): chi la crea riceve un link da mandare
 * ai clienti, che caricano file cifrati verso di lui senza account.
 *
 * Il server non conosce né il titolo (cifrato con la chiave nel link) né la chiave
 * privata del richiedente (solo nel link della sua casella).
 *
 * @property string $uuid
 * @property string $encrypted_meta
 * @property string $owner_token_hash
 * @property int $uploads_count
 * @property int $max_uploads
 * @property string|null $creator_ip_hash
 * @property \Illuminate\Support\Carbon $expires_at
 * @property \Illuminate\Support\Carbon|null $closed_at
 */
class FileRequest extends Model
{
    protected $primaryKey = 'uuid';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['encrypted_meta', 'owner_token_hash', 'max_uploads', 'creator_ip_hash', 'expires_at'];

    protected $hidden = ['owner_token_hash', 'creator_ip_hash'];

    protected $attributes = ['uploads_count' => 0];

    protected function casts(): array
    {
        return [
            'uploads_count' => 'integer',
            'max_uploads' => 'integer',
            'expires_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function transfers(): HasMany
    {
        return $this->hasMany(Transfer::class, 'request_uuid', 'uuid');
    }

    public function isOpen(): bool
    {
        return $this->closed_at === null && $this->expires_at->isFuture() && $this->uploads_count < $this->max_uploads;
    }

    public function checkOwnerToken(?string $token): bool
    {
        return is_string($token) && hash_equals($this->owner_token_hash, hash('sha256', $token));
    }

    /** Richieste scadute da più giorni di quanti ne vive un file: non hanno più nulla da mostrare. */
    public function scopePrunable(Builder $query): Builder
    {
        // I file ricevuti da una richiesta vivono sempre default_expiry_days.
        $grace = (int) config('filedrop.default_expiry_days') + 1;

        return $query->where('expires_at', '<', now()->subDays($grace));
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * IP o rete a cui il gestore ha vietato di caricare file. "network" è in chiaro fino alla
 * scadenza del ban; i blocchi più vecchi hanno solo l'hash (HMAC).
 */
class BlockedUploader extends Model
{
    protected $fillable = ['ip_hash', 'network', 'reason', 'expires_at'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }
}

<?php

namespace App\Services;

use App\Models\Transfer;
use App\Support\Size;

/**
 * Freno ai costi di R2: lo spazio si paga per quanto tempo resta occupato. Quando i file conservati
 * superano filedrop.long_expiry_max_stored_bytes si possono scegliere solo le scadenze fino a
 * filedrop.short_expiry_max_days. I caricamenti non si fermano mai e i link già creati non cambiano;
 * le scadenze lunghe tornano da sole appena si libera spazio.
 */
class StorageBrake
{
    /** 0 = freno spento. */
    public static function limit(): int
    {
        return max(0, (int) config('filedrop.long_expiry_max_stored_bytes'));
    }

    /** Byte su R2, quarantena compresa: dimensione cifrata (ogni parte porta IV + tag). */
    public function storedBytes(): int
    {
        return (int) Transfer::query()
            ->where('status', Transfer::STATUS_READY)
            ->where(fn ($q) => $q->where('expires_at', '>', now())->orWhereNotNull('held_at')
                // con una segnalazione da esaminare il file resta anche dopo la scadenza
                ->orWhere('object_key', 'like', config('filedrop.hold_prefix').'/%'))
            ->selectRaw('COALESCE(SUM(size_bytes + CASE WHEN is_encrypted THEN COALESCE(parts_count, 0) * ? ELSE 0 END), 0) AS b', [(int) config('filedrop.chunk_overhead_bytes')])
            ->value('b');
    }

    /**
     * Il freno è attivo? $adding: byte del file che si vuole caricare. Contano anche gli upload in corso.
     * $storedBytes e $uploadingBytes: i due totali, se chi chiama li ha già calcolati.
     */
    public function active(int $adding = 0, ?int $storedBytes = null, ?int $uploadingBytes = null): bool
    {
        if (self::limit() === 0) {
            return false;
        }

        $uploadingBytes ??= (int) Transfer::query()->where('status', Transfer::STATUS_UPLOADING)->sum('size_bytes');

        return ($storedBytes ?? $this->storedBytes()) + $uploadingBytes + $adding > self::limit();
    }

    /** @return list<int> scadenze sempre disponibili */
    public static function shortDays(): array
    {
        return array_values(array_filter(config('filedrop.expiry_days'), fn (int $d) => $d <= (int) config('filedrop.short_expiry_max_days')));
    }

    /** "2 TB" per le pagine pubbliche. */
    public static function label(): string
    {
        return Size::label(self::limit());
    }

    public static function message(): string
    {
        $days = self::shortDays();
        $last = array_pop($days);

        return __('Lo spazio del sito è quasi pieno: per ora si può scegliere una scadenza di :days giorni.', [
            'days' => $days ? implode(', ', $days).' '.__('o').' '.$last : $last,
        ]);
    }
}

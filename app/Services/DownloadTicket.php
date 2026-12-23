<?php

namespace App\Services;

use App\Models\Transfer;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * Biglietto per continuare un download già contato (pausa, rete caduta, URL scaduto). È cifrato con APP_KEY,
 * vale solo per quel file e non lascia nulla nel database.
 */
class DownloadTicket
{
    /**
     * Vale filedrop.download_resume_hours, mai oltre la scadenza del link. Con un limite di download anche
     * non più di quanto il file resta su R2 dopo l'ultimo download.
     */
    public static function issue(Transfer $transfer): string
    {
        $until = $transfer->expires_at->min(now()->addHours(self::hours($transfer)));

        return Crypt::encryptString(json_encode(['download' => $transfer->uuid, 'until' => $until->getTimestamp()]));
    }

    public static function isValid(mixed $ticket, Transfer $transfer): bool
    {
        try {
            $data = is_string($ticket) ? json_decode(Crypt::decryptString($ticket), true) : null;
        } catch (DecryptException) {
            return false;
        }

        return is_array($data)
            && ($data['download'] ?? null) === $transfer->uuid
            && (int) ($data['until'] ?? 0) > now()->getTimestamp()
            && ! $transfer->isExpired();
    }

    /** Ore per riprendere, dette anche nella pagina di download. */
    public static function hours(Transfer $transfer): int
    {
        $hours = max(1, (int) config('filedrop.download_resume_hours', 24));

        return $transfer->max_downloads === null ? $hours : min($hours, (int) config('filedrop.self_destruct_grace_hours'));
    }
}

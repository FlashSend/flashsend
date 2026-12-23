<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Segnalazione di abuso inviata dalla pagina di download.
 *
 * @property int $id
 * @property string $transfer_uuid
 * @property string $reason
 * @property string|null $details
 * @property string|null $reporter_email
 * @property string $reporter_ip_hash
 * @property string $status
 */
class AbuseReport extends Model
{
    public const STATUS_OPEN = 'open';
    public const STATUS_RESOLVED = 'resolved';

    /** Motivi selezionabili nel modulo (chiave => etichetta). */
    public const REASONS = [
        'malware' => 'Virus o malware',
        'phishing' => 'Phishing o truffa',
        'csam' => 'Abuso sessuale su minori',
        'copyright' => 'Violazione del diritto d\'autore',
        'illegal' => 'Altro contenuto illegale',
        'privacy' => 'Dati personali o immagini intime senza consenso',
        'other' => 'Altro',
    ];

    protected $fillable = ['transfer_uuid', 'reason', 'details', 'reporter_email', 'reporter_ip_hash', 'status', 'resolved_at'];

    protected $hidden = ['reporter_ip_hash'];

    protected $attributes = ['status' => self::STATUS_OPEN];

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }

    public function transfer()
    {
        return $this->belongsTo(Transfer::class, 'transfer_uuid', 'uuid');
    }

    public function reasonLabel(): string
    {
        return self::REASONS[$this->reason] ?? $this->reason;
    }

    /** Motivi tradotti nella lingua corrente (modulo "Segnala"). */
    public static function localizedReasons(): array
    {
        return array_map(fn (string $label) => __($label), self::REASONS);
    }
}

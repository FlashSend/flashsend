<?php

namespace App\Services\Admin;

use App\Models\AbuseReport;
use App\Models\Transfer;
use Illuminate\Support\Facades\DB;

/**
 * Pacchetto ZIP di un caso per le autorità: metadati, segnalazioni, log con gli IP e impronte
 * SHA-256. Non contiene il file cifrato (fino a 30 GB), che si scarica a parte, né la chiave,
 * che il server non ha.
 */
class EvidencePackage
{
    public function build(string $uuid, ?Transfer $t): string
    {
        $reports = AbuseReport::where('transfer_uuid', $uuid)->orderBy('id')->get();
        $log = DB::table('security_log')->where('transfer_uuid', $uuid)->orderBy('id')->get();

        $case = [
            'servizio' => (string) config('filedrop.legal.site_url'),
            'identificativo' => $uuid,
            'pacchetto_creato' => now()->toIso8601String(),
            'fuso_orario' => 'UTC',
            'transfer' => $t ? [
                'caricato' => ($t->completed_at ?? $t->created_at)->toIso8601String(),
                'scadenza' => $t->expires_at->toIso8601String(),
                'dimensione_byte' => $t->size_bytes,
                'dimensione_cifrata_byte' => $t->encryptedSizeBytes(),
                'parti' => $t->parts_count,
                'protetto_da_password' => $t->isProtected(),
                'download' => $t->download_count,
                'primo_download' => $t->first_downloaded_at?->toIso8601String(),
                'ultimo_download' => $t->last_downloaded_at?->toIso8601String(),
                'disattivato' => $t->disabled_at?->toIso8601String(),
                'motivo' => $t->disabled_reason,
                'conservato_dal' => $t->held_at?->toIso8601String(),
                'percorso_copia_cifrata' => $t->held_object_key,
            ] : null,
        ];

        $files = [
            'caso.json' => json_encode($case, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n",
            'segnalazioni.csv' => self::csv(['id', 'data_utc', 'motivo', 'dettagli', 'email', 'stato', 'esito'],
                $reports->map(fn ($r) => [$r->id, $r->created_at, $r->reasonLabel(), $r->details, $r->reporter_email, $r->status, $r->resolution])),
            'log.csv' => self::csv(['data_utc', 'evento', 'ip', 'stato_http'],
                $log->map(fn ($l) => [$l->created_at, \App\Services\SecurityLog::EVENTS[$l->event] ?? $l->event, $l->ip, $l->status])),
            'LEGGIMI.txt' => "Dati tecnici del transfer {$uuid}. Tutte le date sono in UTC.\n\n"
                ."Il file e il suo nome sono cifrati nel browser di chi carica (AES-256-GCM). La chiave e' nel link,\n"
                ."dopo il carattere #, e non arriva mai al server: il gestore non puo' aprire il contenuto.\n"
                ."Puo' averla chi ha ricevuto il link completo o chi ha caricato il file.\n\n"
                ."SHA256SUMS.txt contiene le impronte degli altri documenti di questo pacchetto.\n",
        ];
        $files['SHA256SUMS.txt'] = implode('', array_map(fn ($name, $data) => hash('sha256', $data)."  {$name}\n", array_keys($files), $files));

        return self::zip($files);
    }

    private static function csv(array $header, iterable $rows): string
    {
        $out = fopen('php://temp', 'r+');
        fputcsv($out, $header, ',', '"', '');
        foreach ($rows as $row) {
            // Un testo che inizia con = + - @ verrebbe eseguito come formula dai fogli di calcolo.
            fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : (string) $v, $row), ',', '"', '');
        }
        rewind($out);

        return "\xEF\xBB\xBF".stream_get_contents($out);
    }

    /** ZIP senza compressione: pochi KB di testo, e così non serve l'estensione zip di PHP. */
    private static function zip(array $files): string
    {
        $body = $directory = '';
        [$time, $date] = [(int) date('H') << 11 | (int) date('i') << 5 | intdiv((int) date('s'), 2), ((int) date('Y') - 1980) << 9 | (int) date('n') << 5 | (int) date('j')];

        foreach ($files as $name => $data) {
            $meta = pack('vvvvvVVVvv', 20, 0x0800, 0, $time, $date, crc32($data), strlen($data), strlen($data), strlen($name), 0);
            $directory .= "PK\x01\x02".pack('v', 20).$meta.pack('vvvVV', 0, 0, 0, 0, strlen($body)).$name;
            $body .= "PK\x03\x04".$meta.$name.$data;
        }

        return $body.$directory."PK\x05\x06".pack('vvvvVVv', 0, 0, count($files), count($files), strlen($directory), strlen($body), 0);
    }
}

<?php

namespace App\Services;

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Tetto ai byte caricati in tutto il sito (più, se configurato, quelli scaricati) per
 * giorno o per mese di calendario, nel fuso di filedrop.quota_timezone.
 *
 * Il contatore è una riga di traffic_counters per periodo. Controllo del tetto e aumento sono
 * un solo UPDATE, quindi richieste simultanee non possono superarlo insieme: non serve un lock
 * a parte. Si conta la dimensione intera del file quando si concede l'upload o il link di
 * download, prima di firmare qualsiasi URL.
 */
class TrafficCap
{
    public const UPLOAD = 'upload_bytes';

    public const DOWNLOAD = 'download_bytes';

    /** Percentuali da cui l'admin mostra un avviso. */
    public const ALERTS = [80, 95, 100];

    public static function monthly(): bool
    {
        return config('filedrop.traffic_period') === 'monthly';
    }

    public static function countsDownloads(): bool
    {
        return config('filedrop.traffic_count') === 'both';
    }

    public static function period(): string
    {
        return now(config('filedrop.quota_timezone'))->format(self::monthly() ? 'Y-m' : 'Y-m-d');
    }

    public static function resetsAt(): Carbon
    {
        $now = Carbon::now(config('filedrop.quota_timezone'));

        return self::monthly() ? $now->startOfMonth()->addMonth() : $now->startOfDay()->addDay();
    }

    /**
     * Conta $bytes se ci stanno sotto il tetto.
     *
     * @return string|null ricevuta da passare a release() se poi l'operazione non parte, null se non ci stanno
     */
    public function take(string $kind, int $bytes): ?string
    {
        $period = self::period();
        DB::table('traffic_counters')->insertOrIgnore(['period' => $period, 'created_at' => now()]);

        $query = DB::table('traffic_counters')->where('period', $period);
        // I download si contano sempre, ma il tetto vale per loro solo se fanno parte del totale.
        if ($kind === self::UPLOAD || self::countsDownloads()) {
            $limit = (int) config('filedrop.traffic_limit_bytes');
            $used = self::countsDownloads() ? 'upload_bytes + download_bytes' : 'upload_bytes';
            if ($limit > 0) { // 0 = nessun tetto
                $query->whereRaw("{$used} + ? <= COALESCE(limit_override, ?)", [$bytes, $limit]);
            }
        }

        if ($query->increment($kind, $bytes) === 0) {
            DB::table('traffic_counters')->where('period', $period)->whereNull('refused_at')->update(['refused_at' => now()]);
            request()->attributes->set('traffic_refused', true); // per il log di sicurezza

            return null;
        }

        return implode('|', ['traffic', $period, $kind, (int) DB::table('traffic_counters')->where('period', $period)->value('resets')]);
    }

    /** I download contano e il tetto del periodo è già raggiunto. Non conta nulla: serve a chi riprende un download. */
    public function blocksDownloads(): bool
    {
        if (! self::countsDownloads()) {
            return false;
        }

        $status = $this->status();
        $reached = $status['limit'] > 0 && $status['used'] >= $status['limit'];
        if ($reached) {
            request()->attributes->set('traffic_refused', true); // per il log di sicurezza
        }

        return $reached;
    }

    /** Restituisce byte non usati. Se nel frattempo il contatore è stato azzerato non fa nulla. */
    public function release(string $receipt, int $bytes): void
    {
        [, $period, $kind, $resets] = explode('|', $receipt);
        if (! in_array($kind, [self::UPLOAD, self::DOWNLOAD], true)) {
            return;
        }

        DB::table('traffic_counters')->where('period', $period)->where('resets', (int) $resets)
            ->update([$kind => DB::raw("CASE WHEN {$kind} > {$bytes} THEN {$kind} - {$bytes} ELSE 0 END")]);
    }

    /** @return array{upload:int, download:int, used:int, limit:int, base_limit:int, percent:float, alert:int, refused_at:?Carbon, resets_at:Carbon} */
    public function status(): array
    {
        $row = DB::table('traffic_counters')->where('period', self::period())->first();
        $upload = (int) ($row->upload_bytes ?? 0);
        $download = (int) ($row->download_bytes ?? 0);
        $used = $upload + (self::countsDownloads() ? $download : 0);
        $base = (int) config('filedrop.traffic_limit_bytes');
        $limit = $base > 0 ? (int) ($row->limit_override ?? $base) : 0;
        $percent = $limit > 0 ? $used / $limit * 100 : 0.0;
        $refused = isset($row->refused_at) ? Carbon::parse($row->refused_at) : null;

        return [
            'upload' => $upload, 'download' => $download, 'used' => $used,
            'limit' => $limit, 'base_limit' => $base, 'percent' => $percent,
            // Il contatore può fermarsi poco sotto il 100% se il file successivo non ci sta.
            'alert' => $refused ? 100 : max([0, ...array_filter(self::ALERTS, fn ($a) => $percent >= $a)]),
            'refused_at' => $refused,
            'resets_at' => self::resetsAt(),
        ];
    }

    /**
     * Byte ancora caricabili sotto il tetto, solo quando sono pochi (filedrop.traffic_low_bytes), per avvisare
     * prima dell'invio (public/js/picker.js). È una fotografia: decide sempre take().
     *
     * @return array{left:int, until:string, resets:string}|null
     */
    public function lowSpace(): ?array
    {
        // È solo un avviso: se il contatore non risponde la pagina si apre lo stesso.
        $status = rescue(fn () => $this->status());
        if (! $status) {
            return null;
        }
        $left = max(0, $status['limit'] - $status['used']);
        if ($status['limit'] <= 0 || $left >= (int) config('filedrop.traffic_low_bytes')) {
            return null;
        }
        $it = app()->getLocale() === 'it';
        $at = $status['resets_at']->locale(app()->getLocale());

        return [
            'left' => $left,
            'until' => $at->toIso8601String(),
            'resets' => __(':date alle :time, ora italiana', ['date' => $at->isoFormat($it ? 'D MMMM' : 'MMMM D'), 'time' => $at->format('H:i')]),
        ];
    }

    /** Azzera il contatore del periodo in corso. Restituisce i byte che c'erano. */
    public function reset(): int
    {
        $used = $this->status()['used'];
        DB::table('traffic_counters')->where('period', self::period())
            ->update(['upload_bytes' => 0, 'download_bytes' => 0, 'refused_at' => null, 'resets' => DB::raw('resets + 1')]);

        return $used;
    }

    /** Tetto diverso fino al prossimo azzeramento automatico; null = torna quello normale. */
    public function overrideLimit(?int $bytes): void
    {
        DB::table('traffic_counters')->insertOrIgnore(['period' => self::period(), 'created_at' => now()]);
        DB::table('traffic_counters')->where('period', self::period())->update(['limit_override' => $bytes, 'refused_at' => null]);
    }

    public function prune(): int
    {
        return DB::table('traffic_counters')->where('created_at', '<', now()->subDays(400))->delete();
    }

    /** Messaggio per gli utenti, con la data in cui il limite riparte. */
    public function message(): string
    {
        $at = self::resetsAt()->locale(app()->getLocale());

        $text = self::countsDownloads()
            ? 'Con questo file il servizio supererebbe il limite di traffico (:limit). Potrai riprovare dal :date alle :time, ora italiana.'
            : 'Con questo file il servizio supererebbe il limite di caricamenti (:limit). Potrai riprovare dal :date alle :time, ora italiana. I link già creati restano scaricabili.';

        return __($text, [
            'limit' => \App\Support\Size::label($this->status()['limit']),
            'date' => $at->isoFormat(app()->getLocale() === 'it' ? 'D MMMM' : 'MMMM D'),
            'time' => $at->format('H:i'),
        ]);
    }

    public function refuseUpload(): never
    {
        $message = $this->message();

        // Un codice, così la pagina mostra una spiegazione (e il link per sostenere il servizio).
        throw new HttpResponseException(response()->json([
            'message' => $message,
            'errors' => ['size_bytes' => [$message]],
            'code' => 'traffic_limit',
            'resets_at' => self::resetsAt()->toIso8601String(),
        ], 429));
    }

    /** "1 TB di caricamenti al giorno" per le pagine pubbliche. */
    public static function label(): string
    {
        $size = \App\Support\Size::label((int) config('filedrop.traffic_limit_bytes'));

        return __(match (true) {
            self::countsDownloads() && self::monthly() => ':size di traffico al mese',
            self::countsDownloads() => ':size di traffico al giorno',
            self::monthly() => ':size di caricamenti al mese',
            default => ':size di caricamenti al giorno',
        }, ['size' => $size]);
    }
}

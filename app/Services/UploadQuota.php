<?php

namespace App\Services;

use App\Support\Size;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\ValidationException;

/**
 * Quota giornaliera di upload per IP (in byte dichiarati), più la parte di upload del tetto al
 * traffico di tutto il sito (App\Services\TrafficCap).
 *
 * I contatori vivono in upload_quotas con una chiave per giorno di calendario (fuso orario
 * di filedrop.quota_timezone), quindi si azzerano a mezzanotte. Controllo del tetto e
 * prenotazione sono un solo UPDATE: due upload in parallelo non possono superarlo insieme.
 *
 * La prenotazione copre i byte dichiarati, ma resta solo finché l'upload va avanti:
 * se viene annullato o resta fermo (app:release-stale-uploads, ogni 10 minuti) si restituisce
 * la parte NON caricata (releaseUnused). I byte caricati davvero restano contati, quindi
 * "carica e annulla" consuma comunque la quota, mentre dichiarare 30 GB senza caricarli
 * non blocca più il tetto del sito per tutto il giorno.
 *
 * Un upload in pausa da troppo tempo viene "parcheggiato" (park): la quota non usata torna
 * disponibile, ma le parti caricate restano su R2. Quando l'utente riprende si prenota di nuovo
 * solo quello che manca (unpark).
 */
class UploadQuota
{
    public function __construct(private readonly TrafficCap $traffic) {}

    /**
     * Prenota $bytes per l'IP e per il traffico del sito.
     *
     * @return array<int, string> chiavi prenotate, da passare a release() se l'upload non parte
     *
     * @throws ValidationException se il limite per IP verrebbe superato
     * @throws HttpResponseException (429, code "traffic_limit") se verrebbe superato il tetto del sito
     */
    public function reserve(string $ip, int $bytes): array
    {
        $reserved = [];
        $limit = (int) config('filedrop.daily_upload_limit_per_ip_bytes');

        if ($limit > 0) { // 0 = limite disattivato
            $key = now(config('filedrop.quota_timezone'))->format('Y-m-d').':ip:'.hash('sha256', $ip);
            DB::table('upload_quotas')->insertOrIgnore(['key' => $key, 'bytes' => 0, 'created_at' => now()]);
            $taken = DB::table('upload_quotas')->where('key', $key)->whereRaw('bytes + ? <= ?', [$bytes, $limit])->increment('bytes', $bytes);

            if ($taken === 0) {
                throw ValidationException::withMessages(['size_bytes' => __('Hai raggiunto il limite di upload giornaliero (:limit). Riprova domani.', ['limit' => Size::label($limit)])]);
            }
            $reserved[] = $key;
        }

        $receipt = $this->traffic->take(TrafficCap::UPLOAD, $bytes);
        if ($receipt === null) {
            $this->release($reserved, $bytes);
            $this->traffic->refuseUpload();
        }

        return [...$reserved, $receipt];
    }

    /** Ricorda la prenotazione di un transfer, per poterne restituire la parte non usata. */
    public function remember(string $uuid, array $keys, int $bytes, int $alreadyUploaded = 0): void
    {
        if ($keys !== []) {
            Cache::put(self::reservationKey($uuid), ['keys' => $keys, 'bytes' => $bytes, 'base' => $alreadyUploaded], now()->addDays(4));
        }
    }

    /** Upload fermo ma con parti già caricate: restituisce la quota non usata senza annullarlo. */
    public function park(string $uuid, int $uploadedBytes): int
    {
        Cache::put(self::parkedKey($uuid), 1, now()->addDays(4));

        return $this->releaseUnused($uuid, $uploadedBytes);
    }

    public function isParked(string $uuid): bool
    {
        return Cache::has(self::parkedKey($uuid));
    }

    /**
     * L'upload parcheggiato riparte: prenota i byte che mancano, con gli stessi limiti di un upload nuovo.
     *
     * @return bool true se era parcheggiato
     *
     * @throws ValidationException|HttpResponseException se i byte mancanti superano un limite (resta parcheggiato)
     */
    public function unpark(string $uuid, string $ip, int $size, int $uploadedBytes): bool
    {
        // Il lock evita che due "Riprendi" insieme prenotino due volte.
        return Cache::lock('upload-quota:unpark:'.$uuid, 30)->block(10, function () use ($uuid, $ip, $size, $uploadedBytes) {
            if (! $this->isParked($uuid)) {
                return false;
            }

            $missing = max(0, $size - $uploadedBytes);
            $keys = $missing > 0 ? $this->reserve($ip, $missing) : [];
            Cache::forget(self::reservationKey($uuid).':released');
            $this->remember($uuid, $keys, $missing, $uploadedBytes);
            Cache::forget(self::parkedKey($uuid));

            return true;
        });
    }

    /** Upload completato: la prenotazione è stata usata tutta. */
    public function settle(string $uuid): void
    {
        Cache::forget(self::reservationKey($uuid));
        Cache::forget(self::parkedKey($uuid));
    }

    /**
     * Upload annullato o fermo: restituisce i byte prenotati e mai caricati.
     * Una sola volta per transfer (la prenotazione viene cancellata subito).
     */
    public function releaseUnused(string $uuid, int $uploadedBytes): int
    {
        // add() è atomico: due annullamenti insieme non restituiscono la quota due volte.
        if (! Cache::add(self::reservationKey($uuid).':released', 1, now()->addDays(4))) {
            return 0;
        }

        $res = Cache::pull(self::reservationKey($uuid));
        if (! is_array($res) || empty($res['keys'])) {
            return 0;
        }

        $unused = max(0, (int) $res['bytes'] - max(0, $uploadedBytes - (int) ($res['base'] ?? 0)));
        if ($unused > 0) {
            $this->release($res['keys'], $unused);
        }

        return $unused;
    }

    private static function parkedKey(string $uuid): string
    {
        return 'upload-quota:parked:'.$uuid;
    }

    private static function reservationKey(string $uuid): string
    {
        return 'upload-quota:res:'.$uuid;
    }

    /** Restituisce una prenotazione (es. R2 non ha creato il multipart). */
    public function release(array $keys, int $bytes): void
    {
        foreach ($keys as $key) {
            if (str_starts_with($key, 'traffic|')) {
                $this->traffic->release($key, $bytes);

                continue;
            }
            DB::table('upload_quotas')->where('key', $key)
                ->update(['bytes' => DB::raw('CASE WHEN bytes > '.$bytes.' THEN bytes - '.$bytes.' ELSE 0 END')]);
        }
    }

    /** Contatori dei giorni passati (contengono l'hash dell'IP): via dopo 48 ore, come dice la Privacy. */
    public function prune(): int
    {
        return DB::table('upload_quotas')->where('created_at', '<', now()->subHours(47))->delete();
    }
}

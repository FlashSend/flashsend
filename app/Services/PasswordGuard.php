<?php

namespace App\Services;

use App\Models\Transfer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Blocco progressivo dei tentativi di password sui transfer protetti.
 *
 * Si somma ai rate limit per IP delle rotte (AppServiceProvider). Gli "IP" sono quelli di
 * App\Support\ClientIp (IPv6 per /64). Tre livelli:
 *   - per transfer E connessione: ogni 5 password sbagliate quella connessione si blocca su quel
 *     transfer per un tempo crescente (1 min, 5 min, 30 min, poi 24 ore a ogni nuovo errore).
 *     Chi sbaglia blocca solo se stesso, non il destinatario vero;
 *   - per transfer, da qualunque connessione: ogni 50 errori in 24 ore il transfer si blocca per
 *     30 minuti (ferma chi prova password da tanti IP, senza poter bloccare il link per giorni);
 *   - per connessione, su tutti i transfer: oltre 20 errori in un'ora la connessione è bloccata per un'ora.
 *
 * Con un blocco attivo la password non viene neppure verificata.
 * Una password giusta azzera il contatore di quella connessione su quel transfer.
 * I contatori vivono nella cache (CACHE_STORE=database), quindi sopravvivono ai riavvii.
 */
class PasswordGuard
{
    /** errori della stessa connessione sul transfer => minuti di blocco */
    private const PAIR_STEPS = [5 => 1, 10 => 5, 15 => 30, 20 => 1440];

    /** ogni quanti errori sul transfer (da tutte le connessioni, in 24 ore) scatta il blocco globale */
    private const TRANSFER_EVERY = 50;

    private const TRANSFER_LOCK_MINUTES = 30;

    private const IP_MAX_FAILURES = 20;

    private const IP_WINDOW_MINUTES = 60;

    /** Secondi di blocco rimasti, null se si può tentare. $ip = App\Support\ClientIp::bucket(). */
    public function lockedFor(Transfer $transfer, string $ip): ?int
    {
        $t = (string) $transfer->getKey();
        $until = max(
            (int) Cache::get($this->lockKey('t:'.$t), 0),
            (int) Cache::get($this->lockKey('tp:'.$t.':'.$this->ipHash($ip)), 0),
            (int) Cache::get($this->lockKey('ip:'.$this->ipHash($ip)), 0),
        );

        $left = $until - now()->getTimestamp();

        return $left > 0 ? $left : null;
    }

    /** Registra una password sbagliata e, se serve, fa scattare il blocco. */
    public function recordFailure(Transfer $transfer, string $ip): void
    {
        $uuid = (string) $transfer->getKey();
        $ipHash = $this->ipHash($ip);

        // Stessa connessione, stesso transfer: il contatore riparte da zero 4 giorni dopo il primo errore.
        $pair = $this->bump('pw-fail:tp:'.$uuid.':'.$ipHash, now()->addDays(4));
        $minutes = self::PAIR_STEPS[$pair] ?? ($pair > 20 ? 1440 : null);
        if ($minutes !== null) {
            $this->lock('tp:'.$uuid.':'.$ipHash, $minutes);
        }

        // Tutte le connessioni sullo stesso transfer, finestra di 24 ore.
        $all = $this->bump('pw-fail:t:'.$uuid, now()->addDay());
        if ($all % self::TRANSFER_EVERY === 0) {
            $this->lock('t:'.$uuid, self::TRANSFER_LOCK_MINUTES);
            Log::warning('Transfer bloccato per troppe password errate da più connessioni', ['uuid' => $uuid, 'failures' => $all]);
        }

        // Per connessione, su tutti i transfer, finestra di un'ora.
        $ipFailures = $this->bump('pw-fail:ip:'.$ipHash, now()->addMinutes(self::IP_WINDOW_MINUTES));

        if ($ipFailures >= self::IP_MAX_FAILURES) {
            $this->lock('ip:'.$ipHash, self::IP_WINDOW_MINUTES);
            if ($ipFailures === self::IP_MAX_FAILURES) {
                Log::warning('IP bloccato per troppe password errate', ['ip' => $ip, 'failures' => $ipFailures]);
            }
        }
    }

    public function recordSuccess(Transfer $transfer, string $ip = ''): void
    {
        Cache::forget('pw-fail:tp:'.$transfer->getKey().':'.$this->ipHash($ip));
    }

    public static function message(int $seconds): string
    {
        $minutes = (int) ceil($seconds / 60);

        $wait = $minutes >= 120
            ? __('tra :n ore', ['n' => (int) ceil($minutes / 60)])
            : ($minutes <= 1 ? __('tra un minuto') : __('tra :n minuti', ['n' => $minutes]));

        return __('Troppi tentativi con la password sbagliata. Per sicurezza il download è bloccato: riprova :wait.', ['wait' => $wait]);
    }

    private function bump(string $key, \DateTimeInterface $ttl): int
    {
        Cache::add($key, 0, $ttl);

        return (int) Cache::increment($key);
    }

    private function lock(string $what, int $minutes): void
    {
        Cache::put($this->lockKey($what), now()->addMinutes($minutes)->getTimestamp(), now()->addMinutes($minutes));
    }

    private function lockKey(string $what): string
    {
        return 'pw-lock:'.$what;
    }

    private function ipHash(string $ip): string
    {
        return hash('sha256', $ip);
    }
}

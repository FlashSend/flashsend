<?php

namespace App\Services;

use App\Models\BlockedUploader;
use App\Support\ClientIp;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\IpUtils;

/** Ban dal caricamento, per IP o rete, con scadenza facoltativa. */
class BanList
{
    /** Durate proposte dall'admin: giorni => etichetta (0 = senza scadenza). */
    public const DURATIONS = [1 => '1 giorno', 7 => '7 giorni', 30 => '30 giorni', 365 => '1 anno', 0 => 'Senza scadenza'];

    public function isBanned(?string $ip): bool
    {
        // I blocchi nati prima delle reti hanno solo l'hash dell'IP (o della /64).
        $hashes = array_unique([AbuseGuard::hashIp($ip), AbuseGuard::hashIp(ClientIp::bucket($ip))]);
        if (BlockedUploader::active()->whereIn('ip_hash', $hashes)->exists()) {
            return true;
        }

        $networks = BlockedUploader::active()->whereNotNull('network')->pluck('network')->all();

        return $ip !== null && $networks !== [] && IpUtils::checkIp($ip, $networks);
    }

    /** $network: IP o CIDR già validati. Un ban esistente viene aggiornato. */
    public function add(string $network, string $reason, int $days): BlockedUploader
    {
        $network = self::normalize($network);

        return BlockedUploader::updateOrCreate(
            ['ip_hash' => AbuseGuard::hashIp($network)],
            ['network' => $network, 'reason' => mb_substr($reason, 0, 255), 'expires_at' => $days > 0 ? now()->addDays($days) : null],
        );
    }

    /**
     * Ban di chi ha caricato un transfer. L'IP in chiaro è solo nel log di sicurezza; se non
     * c'è più (oltre 30 giorni) si usa l'hash salvato con il transfer.
     */
    public function addUploaderOf(string $uuid, ?string $ipHash, string $reason, int $days): ?BlockedUploader
    {
        $ip = DB::table('security_log')->where('transfer_uuid', $uuid)->where('event', 'upload_started')->value('ip');
        if ($ip) {
            return $this->add($ip, $reason, $days);
        }

        return $ipHash === null ? null : BlockedUploader::updateOrCreate(
            ['ip_hash' => $ipHash],
            ['reason' => mb_substr($reason, 0, 255), 'expires_at' => $days > 0 ? now()->addDays($days) : null],
        );
    }

    public function prune(): int
    {
        return BlockedUploader::where('expires_at', '<=', now())->delete();
    }

    /** IPv6 singolo → la sua /64, come per tutti gli altri limiti; reti → indirizzo di rete. */
    public static function normalize(string $network): string
    {
        if (! str_contains($network, '/')) {
            return ClientIp::bucket($network);
        }

        [$ip, $bits] = explode('/', $network, 2);

        return ClientIp::network($ip, (int) $bits);
    }
}

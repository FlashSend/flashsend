<?php

namespace App\Services\Admin;

use App\Services\Totp;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Secondo fattore dell'admin. Il segreto sta nel database cifrato con APP_KEY; se nel .env c'è
 * ADMIN_TOTP_SECRET vale quello. I codici di recupero si usano una volta sola.
 */
class TwoFactor
{
    public const RECOVERY_CODES = 8;

    public static function required(): bool
    {
        return (bool) config('admin.require_totp', true);
    }

    public static function enabled(): bool
    {
        return self::secret() !== '';
    }

    public static function secret(): string
    {
        $env = trim((string) config('admin.totp_secret'));
        if ($env !== '') {
            return $env;
        }

        $row = DB::table('admin_two_factor')->first();

        // Se APP_KEY è cambiata deve fallire, non aprire l'admin senza secondo fattore.
        return $row ? Crypt::decryptString($row->secret) : '';
    }

    /** @return array<int, string> codici di recupero in chiaro, da mostrare una volta sola */
    public function enable(string $secret): array
    {
        $codes = array_map(fn () => Str::lower(Str::random(5).'-'.Str::random(5)), range(1, self::RECOVERY_CODES));

        DB::transaction(function () use ($secret, $codes) {
            DB::table('admin_two_factor')->delete();
            DB::table('admin_two_factor')->insert([
                'secret' => Crypt::encryptString($secret),
                'recovery_codes' => json_encode(array_map(self::hash(...), $codes)),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        return $codes;
    }

    public function disable(): void
    {
        DB::table('admin_two_factor')->delete();
    }

    /** @return string|null "totp", "recovery" oppure null se il codice non vale */
    public function verify(mixed $code): ?string
    {
        if (! is_string($code) || $code === '') {
            return null;
        }

        if (Totp::verify(self::secret(), $code)) {
            return 'totp';
        }

        return $this->useRecoveryCode($code) ? 'recovery' : null;
    }

    public function recoveryCodesLeft(): int
    {
        return count(json_decode((string) DB::table('admin_two_factor')->value('recovery_codes'), true) ?: []);
    }

    private function useRecoveryCode(string $code): bool
    {
        $row = DB::table('admin_two_factor')->first();
        $codes = $row ? (json_decode($row->recovery_codes, true) ?: []) : [];
        $hash = self::hash(Str::lower(trim($code)));

        if (! in_array($hash, $codes, true)) {
            return false;
        }

        // Il confronto con il valore letto evita che lo stesso codice valga in due accessi simultanei.
        return DB::table('admin_two_factor')->where('id', $row->id)->where('recovery_codes', $row->recovery_codes)
            ->update(['recovery_codes' => json_encode(array_values(array_diff($codes, [$hash]))), 'updated_at' => now()]) === 1;
    }

    private static function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}

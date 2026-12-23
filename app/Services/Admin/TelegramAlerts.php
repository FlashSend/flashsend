<?php

namespace App\Services\Admin;

use App\Exceptions\TelegramException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Bot Telegram che scrive al titolare. Si collega dall'area admin, pagina "Avvisi": il titolare crea il bot,
 * incolla il token e apre la chat con un codice monouso, così nessun altro può farsi mandare gli avvisi.
 * Token e chat stanno nel database cifrati con APP_KEY.
 */
class TelegramAlerts
{
    public const TOKEN_PATTERN = '/^\d{5,20}:[A-Za-z0-9_-]{30,100}$/D';

    private const PAIR_MINUTES = 60;

    /** @return array{state:string, bot:?string, pair_url:?string, last_sent_at:?string, last_error:?string} state: off | pairing | on */
    public function status(): array
    {
        $row = DB::table('admin_alerts')->first();
        $s = $this->settings();
        $pairing = $s && ! isset($s['chat']) && ($s['code_until'] ?? 0) > time();

        return [
            'state' => match (true) {
                isset($s['chat']) => 'on',
                $pairing => 'pairing',
                default => 'off',
            },
            'bot' => $s['bot'] ?? null,
            'pair_url' => $pairing ? "https://t.me/{$s['bot']}?start={$s['code']}" : null,
            'last_sent_at' => $row->last_sent_at ?? null,
            'last_error' => $row && ! $s ? 'impostazioni non leggibili (APP_KEY cambiata?): collega di nuovo il bot.' : ($row->last_error ?? null),
        ];
    }

    /** Frase per la pagina delle segnalazioni, null se gli avvisi funzionano. */
    public function problem(): ?string
    {
        $status = $this->status();

        return match (true) {
            $status['last_error'] !== null => 'L\'ultimo avviso su Telegram non è partito.',
            $status['state'] !== 'on' => 'Avvisi su Telegram spenti: le nuove segnalazioni si vedono solo qui.',
            default => null,
        };
    }

    public function enabled(): bool
    {
        return isset($this->settings()['chat']);
    }

    /** Controlla il token e prepara il codice per collegare la chat. */
    public function connect(#[\SensitiveParameter] string $token): void
    {
        $bot = $this->call($token, 'getMe');
        $this->save(['token' => $token, 'bot' => (string) ($bot['username'] ?? ''), 'code' => Str::random(32), 'code_until' => time() + self::PAIR_MINUTES * 60]);
    }

    /** @return bool false se il titolare non ha ancora aperto la chat con il codice */
    public function pair(): bool
    {
        $s = $this->settings();
        if (! $s || isset($s['chat']) || ($s['code_until'] ?? 0) <= time()) {
            return false;
        }

        // Solo gli ultimi messaggi: chiunque può scrivere a un bot.
        foreach ($this->call($s['token'], 'getUpdates', ['offset' => -100, 'limit' => 100, 'allowed_updates' => ['message']]) as $update) {
            $message = $update['message'] ?? [];
            if (($message['chat']['type'] ?? null) === 'private' && hash_equals('/start '.$s['code'], (string) ($message['text'] ?? ''))) {
                $this->save(['token' => $s['token'], 'bot' => $s['bot'], 'chat' => $message['chat']['id']]);

                return true;
            }
        }

        return false;
    }

    public function disconnect(): void
    {
        DB::table('admin_alerts')->delete();
    }

    /** @throws TelegramException */
    public function send(string $text): void
    {
        $s = $this->settings();
        if (! isset($s['chat'])) {
            return;
        }

        $this->call($s['token'], 'sendMessage', ['chat_id' => $s['chat'], 'text' => $text]);
        DB::table('admin_alerts')->update(['last_sent_at' => now(), 'last_error' => null]);
    }

    public function failed(string $error): void
    {
        DB::table('admin_alerts')->update(['last_error' => mb_substr($error, 0, 255)]);
    }

    private function save(array $settings): void
    {
        DB::transaction(function () use ($settings) {
            DB::table('admin_alerts')->delete();
            DB::table('admin_alerts')->insert(['settings' => Crypt::encryptString(json_encode($settings)), 'created_at' => now(), 'updated_at' => now()]);
        });
    }

    private function settings(): ?array
    {
        $value = DB::table('admin_alerts')->value('settings');

        return $value === null ? null : rescue(fn () => json_decode(Crypt::decryptString($value), true), null, false);
    }

    /** L'indirizzo contiene il token, quindi le eccezioni di Http non escono da qui (finirebbero nei log). */
    private function call(#[\SensitiveParameter] string $token, string $method, array $data = []): array
    {
        try {
            $response = Http::timeout(10)->asJson()->post("https://api.telegram.org/bot{$token}/{$method}", $data);
        } catch (ConnectionException) {
            throw new TelegramException('Telegram non risponde: riprova tra poco.');
        }

        if ($response->json('ok') !== true) {
            throw new TelegramException(match ($response->status()) {
                401, 404 => 'Telegram non riconosce il token del bot.',
                403 => 'Il bot non può più scriverti: forse l\'hai bloccato.',
                default => 'Telegram ha rifiutato la richiesta (errore '.$response->status().').',
            }, $response->status(), (int) $response->json('parameters.retry_after'));
        }

        return (array) $response->json('result');
    }
}

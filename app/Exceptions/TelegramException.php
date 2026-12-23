<?php

namespace App\Exceptions;

/** Telegram ha rifiutato la richiesta o non risponde. Il messaggio non contiene mai il token del bot. */
class TelegramException extends \RuntimeException
{
    /** @param  int  $status  codice HTTP, 0 se Telegram non risponde */
    public function __construct(string $message, public readonly int $status = 0, public readonly int $retryAfter = 0)
    {
        parent::__construct($message);
    }

    /** Token revocato, bot bloccato o chat eliminata: riprovare non serve, va ricollegato. */
    public function isPermanent(): bool
    {
        return in_array($this->status, [400, 401, 403, 404], true);
    }
}

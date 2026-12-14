<?php

namespace App\Telegram;

use RuntimeException;

class TelegramException extends RuntimeException
{
    /** @param  array{code?:int,description?:string}  $details */
    public function __construct(string $message, public readonly array $details = [])
    {
        parent::__construct($message);
    }

    /** 403: la persona bloqueó el bot (o borró su cuenta). */
    public function isBlocked(): bool
    {
        return ($this->details['code'] ?? null) === 403;
    }

    public function isFormatError(): bool
    {
        return ($this->details['code'] ?? null) === 400 && str_contains($this->details['description'] ?? '', "can't parse entities");
    }
}

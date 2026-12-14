<?php

namespace App\Telegram;

interface TelegramClient
{
    /**
     * Llama a un método de la Bot API y devuelve su "result".
     *
     * @throws TelegramException
     */
    public function call(string $method, array $params = []): mixed;
}

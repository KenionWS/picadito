<?php

namespace Tests\Support;

use App\Telegram\TelegramClient;
use App\Telegram\TelegramException;

/** Reemplaza la Bot API en los tests: guarda los llamados en vez de mandarlos. */
class FakeTelegramClient implements TelegramClient
{
    /** @var array<int,array> parámetros de cada llamado, con el método en 'method' */
    public array $calls = [];

    public ?TelegramException $fail = null;

    public function call(string $method, array $params = []): mixed
    {
        if ($this->fail) {
            throw $this->fail;
        }
        $this->calls[] = ['method' => $method] + $params;

        return $method === 'getMe' ? ['id' => 1, 'username' => 'bocho_test_bot'] : ['message_id' => count($this->calls)];
    }

    /** Textos mandados, en orden. */
    public function texts(): array
    {
        return array_values(array_filter(array_column($this->calls, 'text')));
    }

    public function last(): array
    {
        return $this->calls[array_key_last($this->calls)];
    }
}

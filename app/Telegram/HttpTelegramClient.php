<?php

namespace App\Telegram;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** Cliente de la Bot API de Telegram. El token va en la URL: nunca puede salir en un error ni en un log. */
class HttpTelegramClient implements TelegramClient
{
    public function call(string $method, array $params = []): mixed
    {
        $token = (string) config('telegram.token');
        if ($token === '') {
            throw new TelegramException('Falta TELEGRAM_BOT_TOKEN en el .env.');
        }

        try {
            $response = Http::acceptJson()->asJson()->timeout(15)
                ->post(rtrim(config('telegram.api_url'), '/').'/bot'.$token.'/'.$method, $params);
        } catch (ConnectionException $e) {
            throw new TelegramException('No se pudo conectar con Telegram: '.str_replace($token, '***', $e->getMessage()));
        }

        if (! $response->json('ok')) {
            $description = (string) ($response->json('description') ?? 'sin detalle');

            throw new TelegramException('Telegram respondió '.$response->status().': '.$description, [
                'code' => (int) ($response->json('error_code') ?? $response->status()),
                'description' => $description,
            ]);
        }

        return $response->json('result');
    }
}

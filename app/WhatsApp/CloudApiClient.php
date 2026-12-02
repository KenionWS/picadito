<?php

namespace App\WhatsApp;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** Cliente de la WhatsApp Cloud API de Meta. Credenciales siempre desde .env (config/whatsapp.php). */
class CloudApiClient implements WhatsAppClient
{
    public function send(array $payload): string
    {
        $cfg = config('whatsapp');
        $url = sprintf('%s/%s/%s/messages', rtrim($cfg['graph_url'], '/'), $cfg['graph_version'], $cfg['phone_number_id']);

        try {
            $response = Http::withToken($cfg['token'])->acceptJson()->timeout(15)->post($url, $payload);
        } catch (ConnectionException $e) {
            throw new WhatsAppException('No se pudo conectar con la Cloud API: '.$e->getMessage());
        }

        if ($response->failed()) {
            throw new WhatsAppException('La Cloud API respondió '.$response->status(), $response->json('error') ?? ['body' => $response->body()]);
        }

        $id = $response->json('messages.0.id');
        if (! $id) {
            throw new WhatsAppException('La Cloud API no devolvió el id del mensaje.', $response->json() ?? []);
        }

        return $id;
    }
}

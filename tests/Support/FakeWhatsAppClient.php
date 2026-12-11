<?php

namespace Tests\Support;

use App\WhatsApp\WhatsAppClient;
use App\WhatsApp\WhatsAppException;

/** Reemplaza la Cloud API en los tests: guarda los payloads en vez de mandarlos. */
class FakeWhatsAppClient implements WhatsAppClient
{
    public array $sent = [];

    public bool $fail = false;

    /** Falla solo los mensajes de ese tipo de la Cloud API (sticker, interactive...). */
    public ?string $failType = null;

    public function send(array $payload): string
    {
        if ($this->fail || ($this->failType !== null && ($payload['type'] ?? null) === $this->failType)) {
            throw new WhatsAppException('La Cloud API respondió 500', ['code' => 131000]);
        }
        $this->sent[] = $payload;

        return 'wamid.out.'.count($this->sent);
    }

    /** Textos (cuerpos) mandados a un número, en orden. */
    public function bodies(?string $to = null): array
    {
        return array_values(array_map(
            fn ($p) => $p['text']['body'] ?? $p['interactive']['body']['text'] ?? $p['image']['caption'] ?? '',
            array_filter($this->sent, fn ($p) => $to === null || $p['to'] === $to),
        ));
    }
}

<?php

namespace App\Bot;

use App\Models\Message;

/** Mensaje entrante ya interpretado: qué tipo es y qué texto va al Router. */
final class Inbound
{
    /**
     * @param  'text'|'button_reply'|'list_reply'|'unsupported'  $type
     * @param  string  $input  texto que procesa el bot (en botones y listas, el id)
     */
    public function __construct(
        public readonly string $type,
        public readonly string $input,
    ) {}

    public static function fromMessage(Message $message): self
    {
        $payload = $message->payload ?? [];

        return match ($message->type) {
            'button_reply' => new self('button_reply', (string) ($payload['interactive']['button_reply']['id']
                ?? $payload['button']['payload'] ?? $message->body)),
            'list_reply' => new self('list_reply', (string) ($payload['interactive']['list_reply']['id'] ?? $message->body)),
            'text' => new self('text', (string) $message->body),
            default => new self('unsupported', ''),
        };
    }

    public function isSupported(): bool
    {
        return $this->type !== 'unsupported';
    }
}

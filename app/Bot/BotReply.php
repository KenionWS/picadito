<?php

namespace App\Bot;

use Closure;

/** Lo que resolvió el bot para un mensaje entrante. */
final class BotReply
{
    /** @param  OutboundMessage[]  $messages */
    public function __construct(
        public readonly array $messages,
        public readonly string $intent,
        public readonly bool $understood = true,
        public readonly ?int $playId = null,
        public readonly ?Closure $afterSend = null, // recibe los Message ya mandados
    ) {}

    /** No se responde nada (bloqueado, pausado, spam...). */
    public static function none(string $intent): self
    {
        return new self([], $intent);
    }

    public static function text(string $body, string $intent, bool $understood = true): self
    {
        return new self([OutboundMessage::text($body)], $intent, $understood);
    }

    public function append(OutboundMessage ...$messages): self
    {
        return new self([...$this->messages, ...$messages], $this->intent, $this->understood, $this->playId, $this->afterSend);
    }

    /** Algo más para hacer después de mandarlo. */
    public function after(Closure $then): self
    {
        $first = $this->afterSend;

        return new self($this->messages, $this->intent, $this->understood, $this->playId, function (array $sent) use ($first, $then) {
            $first && $first($sent);
            $then($sent);
        });
    }

    public function prepend(OutboundMessage ...$messages): self
    {
        return new self([...$messages, ...$this->messages], $this->intent, $this->understood, $this->playId, $this->afterSend);
    }
}

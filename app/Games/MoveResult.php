<?php

namespace App\Games;

use App\Bot\OutboundMessage;

final class MoveResult
{
    /**
     * @param  OutboundMessage[]  $messages
     * @param  bool  $valid  false = input con formato inválido: no gasta intento
     * @param  'won'|'lost'|null  $outcome
     * @param  array  $detail  se guarda en play_moves.result (correct, fuzzy, feedback...)
     */
    public function __construct(
        public readonly array $state,
        public readonly array $messages,
        public readonly bool $valid,
        public readonly bool $finished = false,
        public readonly ?string $outcome = null,
        public readonly int $attempts = 0,
        public readonly int $hintsUsed = 0,
        public readonly array $detail = [],
    ) {}
}

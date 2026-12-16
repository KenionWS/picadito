<?php

namespace App\Telegram;

use App\Bot\BotReply;
use App\Bot\OutboundMessage;
use App\Models\PuzzlePlay;
use App\Support\TextNormalizer;

/**
 * Foto de cerca: se ve un detalle muy ampliado y hay que escribir qué es. Errar o pedirlo la aleja; con la foto entera
 * queda un solo intento. El state es {level: cuánto se alejó}.
 */
class CloseUp extends PuzzleFlow
{
    public const CODE = 'zoom';

    /** Qué parte de la foto se ve en cada paso. */
    public const LEVELS = [0.12, 0.22, 0.38, 0.62, 1];

    private const POINTS = [100, 80, 60, 40, 20];

    public static function matches(string $input): bool
    {
        return (bool) preg_match('/^(zoom( \d|$)|foto de cerca$)/', TextNormalizer::normalize($input));
    }

    protected function start(): array
    {
        return ['level' => 0];
    }

    protected function show(PuzzlePlay $play, string $before = ''): BotReply
    {
        $this->waitForAnswer($play);
        $level = $play->state['level'];
        $last = $level === count(self::LEVELS) - 1;
        $body = trim($before."\n\n".$this->texts->get($last ? 'zoom_photo_last' : 'zoom_photo', [
            'question' => $play->game->payload['question'] ?? '¿Qué es?', 'points' => self::POINTS[$level],
        ]));

        return new BotReply([OutboundMessage::flashPhoto($play->game->cropUrl($level), $body,
            $last ? [] : ["ZOOM {$play->puzzle_game_id} $level" => $this->texts->get('btn_zoom_out')])], 'zoom_photo');
    }

    protected function tap(PuzzlePlay $play, array $args): BotReply
    {
        $level = $play->state['level'];
        if ((int) ($args[0] ?? -1) !== $level || $level === count(self::LEVELS) - 1) {
            return BotReply::none('zoom_old_button');
        }
        $this->setState($play, ['level' => $level + 1]);

        return $this->show($play);
    }

    protected function answer(PuzzlePlay $play, string $input): BotReply
    {
        $level = $play->state['level'];
        $last = $level === count(self::LEVELS) - 1;
        $payload = $play->game->payload;
        $right = LooseAnswer::matches($input, [$payload['answer'], ...$payload['aliases'] ?? []]);
        if (! $right && ! $last) {
            $this->setState($play, ['level' => $level + 1]);

            return $this->show($play, $this->texts->get('zoom_miss'));
        }

        $score = $right ? self::POINTS[$level] : 0;
        $whole = $last ? [] : [OutboundMessage::flashPhoto($play->game->imageUrl(), $this->texts->get('zoom_whole'), [])];

        return $this->finish($play, $score, $this->texts->get($right ? 'zoom_won' : 'zoom_lost', ['answer' => $payload['answer'], 'score' => $score]), $right, ...$whole);
    }
}

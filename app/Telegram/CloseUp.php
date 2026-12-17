<?php

namespace App\Telegram;

use App\Bot\BotReply;
use App\Bot\OutboundMessage;
use App\Models\PuzzlePlay;
use App\Support\TextNormalizer;

/**
 * Foto de cerca: se ve un detalle muy ampliado y hay que escribir qué es. Errar o pedirlo la aleja; en el último paso
 * queda un solo intento. Cuánto se ve en cada paso se elige por foto. El state es {level: cuánto se alejó}.
 */
class CloseUp extends PuzzleFlow
{
    public const CODE = 'zoom';

    /** Los puntos de cada paso, del más cerca al más lejos. */
    public const POINTS = [100, 80, 60, 40, 20];

    /** Qué porcentaje de la foto se ve en cada paso, para elegir de una en el admin. */
    public const PRESETS = [
        'Fácil' => [12, 22, 38, 62, 100],
        'Normal' => [6, 11, 20, 35, 60],
        'Difícil' => [4, 7, 12, 20, 35],
        'Muy difícil' => [2, 4, 7, 12, 20],
    ];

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
        $last = $this->isLast($level);
        $body = trim($before."\n\n".$this->texts->get($last ? 'zoom_photo_last' : 'zoom_photo', [
            'question' => $play->game->payload['question'] ?? '¿Qué es?', 'points' => self::POINTS[$level],
        ]));

        return new BotReply([OutboundMessage::flashPhoto($play->game->cropUrl($level), $body,
            $last ? [] : ["ZOOM {$play->puzzle_game_id} $level" => $this->texts->get('btn_zoom_out')])], 'zoom_photo');
    }

    protected function tap(PuzzlePlay $play, array $args): BotReply
    {
        $level = $play->state['level'];
        if ((int) ($args[0] ?? -1) !== $level || $this->isLast($level)) {
            return BotReply::none('zoom_old_button');
        }
        $this->setState($play, ['level' => $level + 1]);

        return $this->show($play);
    }

    protected function answer(PuzzlePlay $play, string $input): BotReply
    {
        $level = $play->state['level'];
        $last = $this->isLast($level);
        $payload = $play->game->payload;
        $right = LooseAnswer::matches($input, [$payload['answer'], ...$payload['aliases'] ?? []]);
        if (! $right && ! $last) {
            $this->setState($play, ['level' => $level + 1]);

            return $this->show($play, $this->texts->get('zoom_miss'));
        }

        $score = $right ? self::POINTS[$level] : 0;
        // Las cargadas antes de poder elegir los pasos terminaban siempre en la foto entera.
        $sawItWhole = $last && ($payload['levels'][$level] ?? 100) === 100;
        $whole = $sawItWhole ? [] : [OutboundMessage::flashPhoto($play->game->imageUrl(), $this->texts->get('zoom_whole'), [])];

        return $this->finish($play, $score, $this->texts->get($right ? 'zoom_won' : 'zoom_lost', ['answer' => $payload['answer'], 'score' => $score]), $right, ...$whole);
    }

    private function isLast(int $level): bool
    {
        return $level === count(self::POINTS) - 1;
    }
}

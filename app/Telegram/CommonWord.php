<?php

namespace App\Telegram;

use App\Bot\BotReply;
use App\Bot\OutboundMessage;
use App\Models\PuzzlePlay;
use App\Support\TextNormalizer;

/**
 * Palabra en común: tres palabras y hay que escribir la que va con todas. 5 rondas con 2 intentos; errar o pedir la
 * pista gasta el primero. El state es {round, hint, points: los de cada ronda jugada}.
 */
class CommonWord extends PuzzleFlow
{
    public const CODE = 'common';

    public const ROUNDS = 5;

    private const POINTS = 20;

    private const POINTS_WITH_HINT = 10;

    public static function matches(string $input): bool
    {
        return (bool) preg_match('/^(comun( \d|$)|palabra en comun$)/', TextNormalizer::normalize($input));
    }

    protected function start(): array
    {
        return ['round' => 0, 'hint' => false, 'points' => []];
    }

    protected function show(PuzzlePlay $play, string $before = ''): BotReply
    {
        $this->waitForAnswer($play);
        $state = $play->state;
        $round = $play->game->payload['rounds'][$state['round']];
        $body = $this->texts->get('common_round', [
            'n' => $state['round'] + 1, 'total' => count($play->game->payload['rounds']),
            'words' => mb_strtoupper(implode(' · ', $round['words'])),
        ]);
        if ($state['hint']) {
            $body .= "\n\n".$this->texts->get('common_hint', [
                'letter' => mb_strtoupper(mb_substr($round['answer'], 0, 1)), 'letters' => mb_strlen($round['answer']), 'points' => self::POINTS_WITH_HINT,
            ]);
        }
        $body = trim($before."\n\n".$body);

        return new BotReply([$state['hint']
            ? OutboundMessage::text($body)
            : OutboundMessage::buttons($body, ["COMUN {$play->puzzle_game_id} {$state['round']}" => $this->texts->get('btn_common_hint')])], 'common_round');
    }

    protected function tap(PuzzlePlay $play, array $args): BotReply
    {
        if ((int) ($args[0] ?? -1) !== $play->state['round'] || $play->state['hint']) {
            return BotReply::none('common_old_button');
        }
        $this->setState($play, ['hint' => true]);

        return $this->show($play);
    }

    protected function answer(PuzzlePlay $play, string $input): BotReply
    {
        $state = $play->state;
        $rounds = $play->game->payload['rounds'];
        $round = $rounds[$state['round']];
        if (TextNormalizer::normalize($input) === 'pista') {
            $this->setState($play, ['hint' => true]);

            return $this->show($play);
        }

        $right = LooseAnswer::matches($input, [$round['answer'], ...$round['aliases'] ?? []]);
        if (! $right && ! $state['hint']) {
            $this->setState($play, ['hint' => true]);

            return $this->show($play, $this->texts->get('common_miss'));
        }

        $points = $right ? ($state['hint'] ? self::POINTS_WITH_HINT : self::POINTS) : 0;
        $feedback = $this->texts->get($right ? 'common_right' : 'common_wrong', [
            'answer' => mb_strtoupper($round['answer']), 'points' => $points, 'explanation' => $round['explanation'] ?? '',
        ]);
        $this->setState($play, ['round' => $state['round'] + 1, 'hint' => false, 'points' => [...$state['points'], $points]]);
        if (count($rounds) > $state['round'] + 1) {
            return $this->show($play, $feedback);
        }

        $all = $play->state['points'];

        return $this->finish($play, array_sum($all), $feedback."\n\n".$this->texts->get('common_finished', [
            'hits' => count(array_filter($all)), 'total' => count($rounds), 'score' => array_sum($all),
        ]));
    }
}

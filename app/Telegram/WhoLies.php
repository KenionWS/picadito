<?php

namespace App\Telegram;

use App\Bot\BotReply;
use App\Bot\OutboundMessage;
use App\Models\PuzzlePlay;
use App\Support\TextNormalizer;

/**
 * ¿Quién miente?: tres casos que se arman solos (LiarCases). Cada sospechoso dice algo, se sabe cuántos mienten y hay
 * que deducir quién fue, con un intento por caso. El state es {answers: el sospechoso elegido en cada caso}.
 */
class WhoLies extends PuzzleFlow
{
    public const CODE = 'liar';

    /** Lo que vale cada caso, del más fácil al más difícil. */
    private const POINTS = [30, 30, 40];

    public static function matches(string $input): bool
    {
        return (bool) preg_match('/^(miente( \d|$)|quien miente$)/', TextNormalizer::normalize($input));
    }

    protected function start(): array
    {
        return ['answers' => []];
    }

    protected function show(PuzzlePlay $play, string $before = ''): BotReply
    {
        $n = count($play->state['answers']);
        $cases = $play->game->payload['cases'];
        $case = $cases[$n];
        $people = count($case['names']);
        $body = $this->texts->get('liar_case', [
            'n' => $n + 1, 'total' => count($cases), 'points' => self::POINTS[$n], 'story' => $case['story'],
            'statements' => implode("\n", array_map(fn ($i) => '🗣️ *'.$case['names'][$i].':* '.LiarCases::say($case, $i), array_keys($case['names']))),
            'liars' => match ($case['liars']) {
                1 => $this->texts->get('liar_one'),
                $people - 1 => $this->texts->get('liar_one_honest'),
                default => $this->texts->get('liar_many', ['liars' => $case['liars'], 'honest' => $people - $case['liars']]),
            },
        ]);
        $rows = array_map(fn ($name, $i) => ['id' => "MIENTE {$play->puzzle_game_id} $n $i", 'title' => $name], $case['names'], array_keys($case['names']));

        return new BotReply([OutboundMessage::list(trim($before."\n\n".$body), 'Sospechosos', $rows)], 'liar_case');
    }

    protected function tap(PuzzlePlay $play, array $args): BotReply
    {
        $n = count($play->state['answers']);
        $cases = $play->game->payload['cases'];
        $chosen = (int) ($args[1] ?? -1);
        if ((int) ($args[0] ?? -1) !== $n || ! isset($cases[$n]['names'][$chosen])) {
            return BotReply::none('liar_old_button');
        }

        $case = $cases[$n];
        $answers = [...$play->state['answers'], $chosen];
        $this->setState($play, ['answers' => $answers]);
        $feedback = $this->texts->get($chosen === $case['guilty'] ? 'liar_right' : 'liar_wrong', [
            'guilty' => $case['names'][$case['guilty']], 'points' => self::POINTS[$n],
            'statements' => implode("\n", array_map(fn ($i) => (LiarCases::isTrue($case, $i) ? '✅' : '🤥').' '.$case['names'][$i].': '.LiarCases::say($case, $i), array_keys($case['names']))),
        ]);
        if ($n + 1 < count($cases)) {
            return $this->show($play, $feedback);
        }

        $hits = array_filter($cases, fn ($case, $i) => $answers[$i] === $case['guilty'], ARRAY_FILTER_USE_BOTH);
        $score = array_sum(array_intersect_key(self::POINTS, $hits));

        return $this->finish($play, $score, $feedback."\n\n".$this->texts->get('liar_finished', [
            'hits' => count($hits), 'total' => count($cases), 'score' => $score,
        ]));
    }
}

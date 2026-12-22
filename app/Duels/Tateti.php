<?php

namespace App\Duels;

/**
 * Tateti de tres fichas: cada uno tiene tres, y al poner la cuarta se borra la más vieja. Así casi nunca hay empate.
 *
 * El estado: marks (las casillas de cada uno, de la más vieja a la más nueva), turn, count, winner y line.
 */
class Tateti implements DuelGame
{
    public const CODE = 'tateti';

    public const NAME = 'Tateti';

    public const COMMAND = 'TATETI';

    public const TEXTS = 'duel_';

    public const SIZE = 3;

    public const CELLS = 9;

    private const MARKS = 3;

    /** Si nadie gana en tantas jugadas, es empate. */
    public const MAX_MOVES = 60;

    private const LINES = [[0, 1, 2], [3, 4, 5], [6, 7, 8], [0, 3, 6], [1, 4, 7], [2, 5, 8], [0, 4, 8], [2, 4, 6]];

    public static function start(int $turn): array
    {
        return ['marks' => [[], []], 'turn' => $turn, 'count' => 0, 'winner' => null, 'line' => null];
    }

    public static function play(array $state, int $seat, int $cell): ?array
    {
        if (self::isOver($state) || $state['turn'] !== $seat || $cell < 0 || $cell >= self::CELLS
            || in_array($cell, array_merge(...$state['marks']), true)) {
            return null;
        }

        $mine = array_slice([...$state['marks'][$seat], $cell], -self::MARKS);
        $state['marks'][$seat] = $mine;
        $state['count']++;
        foreach (self::LINES as $line) {
            if (! array_diff($line, $mine)) {
                return ['winner' => $seat, 'line' => $line] + $state;
            }
        }
        $state['turn'] = 1 - $seat;

        return $state;
    }

    public static function isOver(array $state): bool
    {
        return $state['winner'] !== null || $state['count'] >= self::MAX_MOVES;
    }

    public static function view(array $state, int $seat): array
    {
        return ['marks' => $state['marks'], 'fading' => self::fading($state), 'line' => $state['line'] ?? []];
    }

    /** La ficha que se va a borrar cuando juegue quien tiene el turno. */
    public static function fading(array $state): ?int
    {
        $mine = $state['marks'][$state['turn']];

        return ! self::isOver($state) && count($mine) === self::MARKS ? $mine[0] : null;
    }
}

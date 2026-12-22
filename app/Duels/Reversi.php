<?php

namespace App\Duels;

/**
 * Reversi de 6×6: cada jugada tiene que encerrar fichas del otro entre dos propias, y esas pasan a ser tuyas. Quien no puede
 * encerrar ninguna pasa; cuando no puede ninguno de los dos, gana quien tiene más.
 *
 * El estado: marks (las fichas de cada uno), turn, winner, over, last (la última puesta) y passed (quien acaba de pasar, o null).
 */
class Reversi implements DuelGame
{
    public const CODE = 'reversi';

    public const NAME = 'Reversi';

    public const COMMAND = 'REVERSI';

    public const TEXTS = 'duel_reversi_';

    public const SIZE = 6;

    public const CELLS = self::SIZE ** 2;

    public static function start(int $turn): array
    {
        return ['marks' => [[14, 21], [15, 20]], 'turn' => $turn, 'winner' => null, 'over' => false, 'last' => null, 'passed' => null];
    }

    public static function play(array $state, int $seat, int $cell): ?array
    {
        if (self::isOver($state) || $state['turn'] !== $seat || ! ($flips = self::flips($state, $seat, $cell))) {
            return null;
        }

        $rival = 1 - $seat;
        $state['marks'][$seat] = [...$state['marks'][$seat], $cell, ...$flips];
        $state['marks'][$rival] = array_values(array_diff($state['marks'][$rival], $flips));
        $state['last'] = $cell;
        $state['passed'] = null;

        if (self::moves($state, $rival)) {
            $state['turn'] = $rival;
        } elseif (self::moves($state, $seat)) {
            $state['passed'] = $rival;
        } else {
            $state['over'] = true;
            $state['winner'] = match (count($state['marks'][0]) <=> count($state['marks'][1])) {
                1 => 0, -1 => 1, default => null,
            };
        }

        return $state;
    }

    public static function isOver(array $state): bool
    {
        return $state['over'];
    }

    public static function view(array $state, int $seat): array
    {
        return ['marks' => $state['marks'], 'moves' => self::isOver($state) ? [] : self::moves($state, $state['turn']),
            'last' => $state['last'], 'passed' => $state['passed']];
    }

    /** @return int[] dónde puede jugar */
    public static function moves(array $state, int $seat): array
    {
        return array_values(array_filter(range(0, self::CELLS - 1), fn (int $cell) => self::flips($state, $seat, $cell) !== []));
    }

    /** @return int[] las que daría vuelta jugando ahí; ninguna si no se puede */
    private static function flips(array $state, int $seat, int $cell): array
    {
        if ($cell < 0 || $cell >= self::CELLS) {
            return [];
        }
        $owner = array_fill_keys($state['marks'][$seat], $seat) + array_fill_keys($state['marks'][1 - $seat], 1 - $seat);
        if (isset($owner[$cell])) {
            return [];
        }

        $flips = [];
        foreach ([[-1, -1], [-1, 0], [-1, 1], [0, -1], [0, 1], [1, -1], [1, 0], [1, 1]] as [$down, $right]) {
            $run = [];
            for ($row = intdiv($cell, self::SIZE) + $down, $col = $cell % self::SIZE + $right;
                $row >= 0 && $row < self::SIZE && $col >= 0 && $col < self::SIZE; $row += $down, $col += $right) {
                $at = $owner[$row * self::SIZE + $col] ?? null;
                if ($at !== 1 - $seat) {
                    $flips = $at === $seat ? [...$flips, ...$run] : $flips;
                    break;
                }
                $run[] = $row * self::SIZE + $col;
            }
        }

        return $flips;
    }
}

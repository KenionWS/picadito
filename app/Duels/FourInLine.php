<?php

namespace App\Duels;

/**
 * 4 en línea: 7 columnas por 6 filas. Se elige una columna y la ficha cae hasta el fondo; gana quien junta cuatro seguidas.
 * Se puede tocar cualquier casilla: vale su columna.
 *
 * El estado: marks (las casillas de cada uno, en el orden en que cayeron), turn, winner, line y last (la última que cayó).
 */
class FourInLine implements DuelGame
{
    public const CODE = 'cuatro-en-linea';

    public const NAME = '4 en línea';

    public const COMMAND = 'CUATRO';

    public const TEXTS = 'duel_four_';

    public const SIZE = 7;

    public const CELLS = 42;

    public static function start(int $turn): array
    {
        return ['marks' => [[], []], 'turn' => $turn, 'winner' => null, 'line' => null, 'last' => null];
    }

    public static function play(array $state, int $seat, int $cell): ?array
    {
        if (self::isOver($state) || $state['turn'] !== $seat || $cell < 0 || $cell >= self::CELLS) {
            return null;
        }
        $landing = self::landing($state, $cell % self::SIZE);
        if ($landing === null) {
            return null;
        }

        $state['marks'][$seat][] = $landing;
        $state['last'] = $landing;
        if ($line = self::line($state['marks'][$seat], $landing)) {
            return ['winner' => $seat, 'line' => $line] + $state;
        }
        $state['turn'] = 1 - $seat;

        return $state;
    }

    public static function isOver(array $state): bool
    {
        return $state['winner'] !== null || count($state['marks'][0]) + count($state['marks'][1]) >= self::CELLS;
    }

    public static function view(array $state, int $seat): array
    {
        return ['marks' => $state['marks'], 'line' => $state['line'] ?? [], 'last' => $state['last']];
    }

    /** Dónde cae una ficha en esa columna, o null si está llena. */
    private static function landing(array $state, int $column): ?int
    {
        $taken = array_merge(...$state['marks']);
        for ($cell = self::CELLS - self::SIZE + $column; $cell >= 0; $cell -= self::SIZE) {
            if (! in_array($cell, $taken, true)) {
                return $cell;
            }
        }

        return null;
    }

    /** @return int[] las casillas de todas las líneas de cuatro o más que pasan por esa, ordenadas */
    private static function line(array $mine, int $cell): array
    {
        $line = [];
        foreach ([[0, 1], [1, 0], [1, 1], [1, -1]] as [$down, $right]) {
            $run = [$cell];
            foreach ([1, -1] as $way) {
                $row = intdiv($cell, self::SIZE) + $down * $way;
                $col = $cell % self::SIZE + $right * $way;
                while ($col >= 0 && $col < self::SIZE && in_array($row * self::SIZE + $col, $mine, true)) {
                    $run[] = $row * self::SIZE + $col;
                    $row += $down * $way;
                    $col += $right * $way;
                }
            }
            if (count($run) >= 4) {
                $line = [...$line, ...$run];
            }
        }
        $line = array_values(array_unique($line));
        sort($line);

        return $line;
    }
}

<?php

namespace App\Duels;

/**
 * Buscaminas 1 vs 1: acá las minas se buscan. Por turnos, cada uno toca una casilla: si hay una mina se la queda y sigue; si
 * no, se abre (con sus vecinas, si no tiene minas alrededor) y le toca al otro. Son impares: gana quien junta más de la mitad.
 *
 * El estado: mines, open (casillas abiertas sin mina), marks (minas de cada uno), turn, winner y last (la última tocada).
 */
class MineHunt implements DuelGame
{
    public const CODE = 'buscaminas';

    public const NAME = 'Buscaminas';

    public const COMMAND = 'MINAS';

    public const TEXTS = 'duel_mines_';

    public const SIZE = 7;

    public const CELLS = self::SIZE ** 2;

    public const MINES = 11;

    /** Con estas ya no lo alcanzan. */
    public const TO_WIN = 6;

    /** Casillas en view(): una mina de cada jugador (-1 y -2) y, al terminar, las que nadie encontró. */
    public const LEFT = -3;

    public static function start(int $turn): array
    {
        $cells = range(0, self::CELLS - 1);
        shuffle($cells);

        return ['mines' => array_slice($cells, 0, self::MINES), 'open' => [], 'marks' => [[], []], 'turn' => $turn, 'winner' => null, 'last' => null];
    }

    public static function play(array $state, int $seat, int $cell): ?array
    {
        if (self::isOver($state) || $state['turn'] !== $seat || $cell < 0 || $cell >= self::CELLS
            || in_array($cell, [...$state['open'], ...$state['marks'][0], ...$state['marks'][1]], true)) {
            return null;
        }

        $state['last'] = $cell;
        if (in_array($cell, $state['mines'], true)) {
            $state['marks'][$seat][] = $cell;
            $state['winner'] = count($state['marks'][$seat]) >= self::TO_WIN ? $seat : null;

            return $state;
        }
        $state['open'] = self::open($state, $cell);
        $state['turn'] = 1 - $seat;

        return $state;
    }

    public static function isOver(array $state): bool
    {
        return $state['winner'] !== null;
    }

    public static function view(array $state, int $seat): array
    {
        return ['cells' => self::cells($state), 'found' => array_map('count', $state['marks']), 'last' => $state['last']];
    }

    /** @return array<int,?int> null tapada, 0 a 8 abierta, -1 y -2 mina de cada uno, LEFT mina que quedó */
    public static function cells(array $state): array
    {
        return array_map(fn (int $cell) => match (true) {
            in_array($cell, $state['marks'][0], true) => -1,
            in_array($cell, $state['marks'][1], true) => -2,
            in_array($cell, $state['open'], true) => self::number($state, $cell),
            self::isOver($state) && in_array($cell, $state['mines'], true) => self::LEFT,
            default => null,
        }, range(0, self::CELLS - 1));
    }

    /** Minas alrededor, encontradas o no. */
    private static function number(array $state, int $cell): int
    {
        return count(array_intersect(self::neighbors($cell), $state['mines']));
    }

    /** @return int[] las abiertas, sumando esta y, si no tiene minas alrededor, sus vecinas */
    private static function open(array $state, int $cell): array
    {
        $open = array_fill_keys($state['open'], true);
        $pending = [$cell];
        while ($pending) {
            $c = array_pop($pending);
            if (isset($open[$c])) {
                continue;
            }
            $open[$c] = true;
            if (self::number($state, $c) === 0) {
                $pending = [...$pending, ...self::neighbors($c)];
            }
        }

        return array_keys($open);
    }

    /** @return int[] */
    private static function neighbors(int $cell): array
    {
        [$row, $col] = [intdiv($cell, self::SIZE), $cell % self::SIZE];
        $cells = [];
        for ($r = max(0, $row - 1); $r <= min(self::SIZE - 1, $row + 1); $r++) {
            for ($c = max(0, $col - 1); $c <= min(self::SIZE - 1, $col + 1); $c++) {
                if ([$r, $c] !== [$row, $col]) {
                    $cells[] = $r * self::SIZE + $c;
                }
            }
        }

        return $cells;
    }
}

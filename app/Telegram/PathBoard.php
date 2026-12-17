<?php

namespace App\Telegram;

/**
 * Las cuentas de El caminito. Las casillas van de 0 a 24, de izquierda a derecha y de arriba abajo. $numbers son las
 * casillas numeradas, en orden: el camino arranca en la primera, termina en la última y pasa una vez por todo el tablero.
 */
final class PathBoard
{
    public const SIZE = 5;

    public const CELLS = self::SIZE ** 2;

    /** Con menos números, más difícil. Debajo de 5 se vuelve prueba y error. */
    private const MIN_NUMBERS = 5;

    private const MAX_NUMBERS = 7;

    /** Con pocas curvas sale de memoria, yendo y viniendo por las filas. */
    private const MIN_TURNS = 11;

    /** Cómo se dibuja un tramo según hacia dónde sigue: arriba 1, derecha 2, abajo 4, izquierda 8. */
    private const LINES = [1 => '┃', 2 => '━', 4 => '┃', 8 => '━', 5 => '┃', 10 => '━', 3 => '┗', 6 => '┏', 9 => '┛', 12 => '┓'];

    /** @return int[] las casillas numeradas de un tablero con una sola solución */
    public static function generate(): array
    {
        while (true) {
            $path = self::randomPath();
            if (self::turns($path) < self::MIN_TURNS) {
                continue;
            }

            // Arranca con todas numeradas (una sola solución) y saca números mientras lo siga siendo.
            $keep = range(0, self::CELLS - 1);
            $middle = range(1, self::CELLS - 2);
            shuffle($middle);
            foreach ($middle as $i) {
                $less = array_values(array_diff($keep, [$i]));
                if (count($less) >= self::MIN_NUMBERS && self::solutions(array_map(fn ($k) => $path[$k], $less)) === 1) {
                    $keep = $less;
                }
            }
            if (count($keep) <= self::MAX_NUMBERS) {
                return array_map(fn ($k) => $path[$k], $keep);
            }
        }
    }

    /**
     * Cuántas soluciones tiene, sin pasar de $limit.
     *
     * @param  int[]  $numbers
     */
    public static function solutions(array $numbers, int $limit = 2): int
    {
        return self::search($numbers[0], 1 << $numbers[0], 1, 1, array_flip($numbers), $limit);
    }

    /**
     * El camino después de tocar $cell: sigue en línea recta hasta ahí o, si ya había pasado, vuelve hasta esa casilla.
     *
     * @param  int[]  $numbers
     * @param  int[]  $path
     * @return int[]|string el camino nuevo, o por qué no se puede: line (no está en línea recta o cruza el camino) u order
     *                      (se saltea un número)
     */
    public static function touch(array $numbers, array $path, int $cell): array|string
    {
        $at = array_search($cell, $path, true);
        if ($at !== false) {
            return array_slice($path, 0, $at + 1);
        }

        $head = end($path);
        $sameRow = intdiv($head, self::SIZE) === intdiv($cell, self::SIZE);
        if (! $sameRow && $head % self::SIZE !== $cell % self::SIZE) {
            return 'line';
        }
        $step = ($sameRow ? 1 : self::SIZE) * ($cell <=> $head);
        $order = array_flip($numbers);
        while ($head !== $cell) {
            $next = count(array_intersect($numbers, $path));
            if ($next === count($numbers)) {
                return 'line'; // ya está en el último número: de ahí no se sigue
            }
            $head += $step;
            if (in_array($head, $path, true)) {
                return 'line';
            }
            if (isset($order[$head]) && $order[$head] !== $next) {
                return 'order';
            }
            $path[] = $head;
        }

        return $path;
    }

    /** @param  int[]  $numbers @param  int[]  $path */
    public static function isSolved(array $numbers, array $path): bool
    {
        return count($path) === self::CELLS && end($path) === end($numbers);
    }

    /**
     * Las 25 casillas dibujadas: los números que faltan resaltados, los que ya pasó en negro y 🟢 donde va.
     *
     * @param  int[]  $numbers
     * @param  int[]  $path
     * @return string[]
     */
    public static function draw(array $numbers, array $path): array
    {
        $order = array_flip($numbers);
        $position = array_flip($path);
        $solved = self::isSolved($numbers, $path);

        $out = [];
        for ($cell = 0; $cell < self::CELLS; $cell++) {
            $number = isset($order[$cell]) ? $order[$cell] + 1 : null;
            $at = $position[$cell] ?? null;
            $out[] = match (true) {
                $at === null => $number ? $number.'️⃣' : '·',
                $at === count($path) - 1 && ! $solved => '🟢'.$number,
                $number !== null => mb_chr(0x2775 + $number), // ❶ ❷ ❸...
                default => self::LINES[self::side($cell, $path[$at - 1]) | (isset($path[$at + 1]) ? self::side($cell, $path[$at + 1]) : 0)],
            };
        }

        return $out;
    }

    // --- internos -----------------------------------------------------------------------------

    private static function side(int $from, int $to): int
    {
        return match ($to - $from) {
            -self::SIZE => 1,
            1 => 2,
            self::SIZE => 4,
            -1 => 8,
        };
    }

    /** @return int[] */
    private static function neighbors(int $cell): array
    {
        $col = $cell % self::SIZE;

        return array_values(array_filter([
            $cell - self::SIZE,
            $col < self::SIZE - 1 ? $cell + 1 : -1,
            $cell + self::SIZE,
            $col > 0 ? $cell - 1 : -1,
        ], fn ($n) => $n >= 0 && $n < self::CELLS));
    }

    /** Un camino al azar por todo el tablero. Solo se puede desde las casillas "blancas" del ajedrez, que son una más. */
    private static function randomPath(): array
    {
        $start = 2 * random_int(0, intdiv(self::CELLS - 1, 2));
        $path = [$start];
        self::walk($path, 1 << $start);

        return $path;
    }

    private static function walk(array &$path, int $seen): bool
    {
        if (count($path) === self::CELLS) {
            return true;
        }
        $next = self::neighbors(end($path));
        shuffle($next);
        foreach ($next as $cell) {
            if ($seen >> $cell & 1) {
                continue;
            }
            $path[] = $cell;
            if (self::walk($path, $seen | 1 << $cell)) {
                return true;
            }
            array_pop($path);
        }

        return false;
    }

    /** @param  array<int,int>  $order  casilla => lugar entre los números */
    private static function search(int $cell, int $seen, int $length, int $next, array $order, int $limit): int
    {
        if ($length === self::CELLS) {
            return $next === count($order) ? 1 : 0;
        }
        if ($next === count($order)) {
            return 0; // llegó al último y quedan casillas vacías
        }
        $found = 0;
        foreach (self::neighbors($cell) as $n) {
            if ($seen >> $n & 1 || (isset($order[$n]) && $order[$n] !== $next)) {
                continue;
            }
            $found += self::search($n, $seen | 1 << $n, $length + 1, $next + (isset($order[$n]) ? 1 : 0), $order, $limit - $found);
            if ($found >= $limit) {
                break;
            }
        }

        return $found;
    }

    private static function turns(array $path): int
    {
        $turns = 0;
        for ($i = 2; $i < count($path); $i++) {
            $turns += $path[$i] - $path[$i - 1] !== $path[$i - 1] - $path[$i - 2] ? 1 : 0;
        }

        return $turns;
    }
}

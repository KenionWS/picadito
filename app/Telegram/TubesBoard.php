<?php

namespace App\Telegram;

use SplPriorityQueue;

/**
 * Las cuentas de Tubos de colores. El tablero es una lista de tubos; cada tubo, un texto con sus bolitas de abajo hacia
 * arriba (una letra por color): "aabc".
 */
final class TubesBoard
{
    public const SIZE = 4;

    public const EMOJI = ['a' => '🔴', 'b' => '🔵', 'c' => '🟢', 'd' => '🟡', 'e' => '🟣'];

    public const TUBES = 7; // 5 colores y 2 vacíos

    /** Con menos movimientos sale enseguida. */
    private const MIN_MOVES = 11;

    /** Estados que se miran antes de descartar un tablero: buscar el mínimo tiene que ser rápido. */
    private const MAX_STATES = 15000;

    /** Mezcla las bolitas hasta que salga uno que se pueda resolver. @return array{0:string[],1:int} tablero y mínimo */
    public static function generate(): array
    {
        do {
            $balls = str_split(str_repeat(implode('', array_keys(self::EMOJI)), self::SIZE));
            shuffle($balls);
            $tubes = array_pad(str_split(implode('', $balls), self::SIZE), self::TUBES, '');
            $min = self::minMoves($tubes);
        } while ($min === null || $min < self::MIN_MOVES);

        return [$tubes, $min];
    }

    /**
     * Pasa las bolitas de arriba del mismo color que entren: a un tubo vacío o sobre otra del mismo color.
     *
     * @param  string[]  $tubes
     * @return string[]|null null si no se puede
     */
    public static function move(array $tubes, int $from, int $to): ?array
    {
        $source = $tubes[$from] ?? '';
        $room = self::SIZE - strlen($tubes[$to] ?? str_repeat('x', self::SIZE));
        if ($from === $to || $source === '' || $room === 0) {
            return null;
        }
        $color = $source[-1];
        if ($tubes[$to] !== '' && $tubes[$to][-1] !== $color) {
            return null;
        }
        $count = min($room, strlen($source) - strlen(rtrim($source, $color)));
        $tubes[$from] = substr($source, 0, -$count);
        $tubes[$to] .= str_repeat($color, $count);

        return $tubes;
    }

    /** @param  string[]  $tubes */
    public static function isSolved(array $tubes): bool
    {
        return array_filter($tubes, fn ($tube) => $tube !== '' && ! self::isComplete($tube)) === [];
    }

    public static function isComplete(string $tube): bool
    {
        return strlen($tube) === self::SIZE && $tube === str_repeat($tube[0], self::SIZE);
    }

    /**
     * La menor cantidad de movimientos que lo resuelve, o null si no se puede (o si hay que buscar demasiado). Es una
     * búsqueda A*: cada movimiento junta como mucho dos tiras de un mismo color, así que faltan al menos tantos como
     * tiras sobran. El orden de los tubos no importa.
     *
     * @param  string[]  $tubes
     */
    public static function minMoves(array $tubes): ?int
    {
        sort($tubes);
        $queue = new SplPriorityQueue;
        $queue->insert([$tubes, 0], [-self::extraRuns($tubes), 0]);
        $best = [implode(',', $tubes) => 0];
        $seen = 0;

        while (! $queue->isEmpty()) {
            [$tubes, $moves] = $queue->extract();
            if (self::isSolved($tubes)) {
                return $moves;
            }
            if ($best[implode(',', $tubes)] < $moves) {
                continue;
            }
            if (++$seen > self::MAX_STATES) {
                return null;
            }
            foreach ($tubes as $from => $source) {
                if ($source === '' || self::isComplete($source)) {
                    continue;
                }
                $triedEmpty = false;
                foreach ($tubes as $to => $target) {
                    if ($target === '') {
                        // Todos los vacíos son iguales, y mover un tubo de un solo color a uno vacío no cambia nada.
                        if ($triedEmpty || rtrim($source, $source[-1]) === '') {
                            continue;
                        }
                        $triedEmpty = true;
                    }
                    if (! $next = self::move($tubes, $from, $to)) {
                        continue;
                    }
                    sort($next);
                    $key = implode(',', $next);
                    if (! isset($best[$key]) || $best[$key] > $moves + 1) {
                        $best[$key] = $moves + 1;
                        $queue->insert([$next, $moves + 1], [-($moves + 1 + self::extraRuns($next)), $moves]);
                    }
                }
            }
        }

        return null;
    }

    /** Tiras de un mismo color que sobran: resuelto queda una por color. */
    private static function extraRuns(array $tubes): int
    {
        $runs = 0;
        $colors = [];
        foreach ($tubes as $tube) {
            for ($i = 0, $n = strlen($tube); $i < $n; $i++) {
                $runs += $i === 0 || $tube[$i] !== $tube[$i - 1] ? 1 : 0;
                $colors[$tube[$i]] = true;
            }
        }

        return $runs - count($colors);
    }
}

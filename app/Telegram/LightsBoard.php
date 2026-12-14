<?php

namespace App\Telegram;

/** Las cuentas de Apagá las luces. El tablero es un número con un bit por casilla (0 a 15): prendida = 1. */
final class LightsBoard
{
    public const SIZE = 4;

    public const CELLS = self::SIZE ** 2;

    /** Con menos toques sale enseguida; con más se vuelve pura prueba y error. */
    private const MIN_TAPS = 4;

    private const TAPS = 5;

    /** Toca casillas al azar sobre el tablero apagado: así siempre se puede resolver. @return array{0:int,1:int} tablero y mínimo */
    public static function generate(): array
    {
        do {
            $lights = array_reduce((array) array_rand(range(0, self::CELLS - 1), self::TAPS), fn ($l, $cell) => self::tap($l, $cell), 0);
            $min = self::minTaps($lights);
        } while ($min < self::MIN_TAPS);

        return [$lights, $min];
    }

    /** Cambia esa luz y las de arriba, abajo, izquierda y derecha. */
    public static function tap(int $lights, int $cell): int
    {
        return $lights ^ self::mask($cell);
    }

    public static function isOn(int $lights, int $cell): bool
    {
        return (bool) ($lights >> $cell & 1);
    }

    /**
     * La menor cantidad de toques que las apaga, o null si no se puede. Tocar dos veces la misma casilla no cambia
     * nada y el orden no importa: alcanza con probar cada combinación, cambiando de a una casilla por vez.
     */
    public static function minTaps(int $lights): ?int
    {
        $masks = array_map(self::mask(...), range(0, self::CELLS - 1));
        $best = $lights === 0 ? 0 : null;
        $chosen = 0;
        $count = 0;
        for ($i = 1; $i < 1 << self::CELLS; $i++) {
            for ($cell = 0; ! ($i >> $cell & 1); $cell++);
            $chosen ^= 1 << $cell;
            $count += $chosen >> $cell & 1 ? 1 : -1;
            $lights ^= $masks[$cell];
            if ($lights === 0 && ($best === null || $count < $best)) {
                $best = $count;
            }
        }

        return $best;
    }

    private static function mask(int $cell): int
    {
        [$row, $col] = [intdiv($cell, self::SIZE), $cell % self::SIZE];
        $mask = 1 << $cell;
        $mask |= $row > 0 ? 1 << $cell - self::SIZE : 0;
        $mask |= $row < self::SIZE - 1 ? 1 << $cell + self::SIZE : 0;
        $mask |= $col > 0 ? 1 << $cell - 1 : 0;
        $mask |= $col < self::SIZE - 1 ? 1 << $cell + 1 : 0;

        return $mask;
    }
}

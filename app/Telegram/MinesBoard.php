<?php

namespace App\Telegram;

/** Tablero de Buscaminas: las cuentas del juego, sin base de datos ni mensajes. Las casillas van de 0 a 35. */
final class MinesBoard
{
    public const SIZE = 6;

    public const MINES = 6;

    /** Con más casillas regaladas al empezar, queda poco para pensar. */
    private const MAX_START_OPEN = 16;

    /** @param  int[]  $mines */
    public function __construct(public readonly array $mines, public readonly int $start) {}

    /** Un tablero al azar que se puede resolver entero sin adivinar. */
    public static function generate(): self
    {
        $cells = range(0, self::SIZE ** 2 - 1);
        do {
            shuffle($cells);
            $mines = array_slice($cells, 0, self::MINES);
            sort($mines);
            $board = new self($mines, $cells[self::MINES]);
            $ok = $board->number($board->start) === 0
                && count($board->startOpen()) <= self::MAX_START_OPEN
                && $board->solvable();
        } while (! $ok);

        return $board;
    }

    public function isMine(int $cell): bool
    {
        return in_array($cell, $this->mines, true);
    }

    /** Minas alrededor. */
    public function number(int $cell): int
    {
        return count(array_intersect(self::neighbors($cell), $this->mines));
    }

    /** @return int[] lo que ya viene abierto */
    public function startOpen(): array
    {
        return $this->open([], $this->start);
    }

    /** Abre una casilla sin mina. Si no tiene minas alrededor, abre también las vecinas. @return int[] */
    public function open(array $opened, int $cell): array
    {
        $seen = array_fill_keys($opened, true);
        $pending = [$cell];
        while ($pending) {
            $c = array_pop($pending);
            if (isset($seen[$c])) {
                continue;
            }
            $seen[$c] = true;
            if ($this->number($c) === 0) {
                $pending = [...$pending, ...self::neighbors($c)];
            }
        }
        $cells = array_keys($seen);
        sort($cells);

        return $cells;
    }

    public static function safeCells(): int
    {
        return self::SIZE ** 2 - self::MINES;
    }

    /** @return int[] */
    public static function neighbors(int $cell): array
    {
        [$row, $col] = [intdiv($cell, self::SIZE), $cell % self::SIZE];
        $out = [];
        for ($r = max(0, $row - 1); $r <= min(self::SIZE - 1, $row + 1); $r++) {
            for ($c = max(0, $col - 1); $c <= min(self::SIZE - 1, $col + 1); $c++) {
                if ($r !== $row || $c !== $col) {
                    $out[] = $r * self::SIZE + $c;
                }
            }
        }

        return $out;
    }

    /**
     * Juega como una persona que no adivina: mira cada número, compara los que comparten casillas y cuenta las minas
     * que faltan. Si así llega al final, el tablero sirve.
     */
    public function solvable(): bool
    {
        $opened = $this->startOpen();
        $known = []; // minas deducidas

        while (count($opened) < self::safeCells()) {
            $closed = array_diff(range(0, self::SIZE ** 2 - 1), $opened, $known);
            $rules = [[self::mask($closed), self::MINES - count($known)]];
            foreach ($opened as $cell) {
                $around = self::neighbors($cell);
                $mask = self::mask(array_intersect($around, $closed));
                if ($mask) {
                    $rules[] = [$mask, $this->number($cell) - count(array_intersect($around, $known))];
                }
            }

            [$safe, $mines] = [0, 0];
            foreach ($rules as [$a, $minesA]) {
                foreach ([[0, 0], ...$rules] as [$b, $minesB]) {
                    if (($a & $b) !== $b || $a === $b) {
                        continue; // solo sirve si todo b está adentro de a
                    }
                    $rest = $a & ~$b;
                    if ($minesA === $minesB) {
                        $safe |= $rest;
                    } elseif ($minesA - $minesB === substr_count(decbin($rest), '1')) {
                        $mines |= $rest;
                    }
                }
            }
            if (! $safe && ! $mines) {
                return false;
            }
            foreach ($closed as $cell) {
                if ($safe >> $cell & 1) {
                    $opened = $this->open($opened, $cell);
                } elseif ($mines >> $cell & 1) {
                    $known[] = $cell;
                }
            }
        }

        return true;
    }

    private static function mask(array $cells): int
    {
        return array_reduce($cells, fn ($mask, $cell) => $mask | 1 << $cell, 0);
    }
}

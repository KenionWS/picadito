<?php

namespace App\Duels;

use App\Games\Modules\CodeModule;

/**
 * Código secreto: cada uno esconde un número de 4 cifras y después, por turnos, adivinan el del otro con las pistas del Código
 * oculto. Los dos tienen los mismos intentos: si quien empezó lo descubre, el otro tiene uno más para empatar.
 *
 * Acá no hay casillas: cada jugada es el número entero (del 0 al 9999), primero el que se esconde y después los intentos.
 *
 * El estado: secrets (null hasta que lo elige), marks (los intentos de cada uno, de 4 cifras), turn, winner, over y draft (lo
 * que va marcando en el teclado de Telegram quien tiene el turno).
 */
class SecretCode implements DuelGame
{
    public const CODE = 'codigo-secreto';

    public const NAME = 'Código secreto';

    public const COMMAND = 'SECRETO';

    public const TEXTS = 'duel_code_';

    public const DIGITS = 4;

    public const CELLS = 10 ** self::DIGITS;

    /** Intentos de cada uno. Si nadie lo descubre, es empate. */
    public const MAX_GUESSES = 8;

    /** Teclas de Telegram que no son una cifra. */
    public const ERASE = 10;

    public const SEND = 11;

    public static function start(int $turn): array
    {
        return ['secrets' => [null, null], 'marks' => [[], []], 'turn' => $turn, 'winner' => null, 'over' => false, 'draft' => ''];
    }

    public static function play(array $state, int $seat, int $cell): ?array
    {
        if (self::isOver($state) || $state['turn'] !== $seat || $cell < 0 || $cell >= self::CELLS) {
            return null;
        }

        $number = str_pad((string) $cell, self::DIGITS, '0', STR_PAD_LEFT);
        $rival = 1 - $seat;
        if ($state['secrets'][$seat] === null) {
            $state['secrets'][$seat] = $number;
        } elseif (in_array($number, $state['marks'][$seat], true)) {
            return null; // ya lo probó
        } else {
            $state['marks'][$seat][] = $number;
            // Se decide recién cuando los dos probaron la misma cantidad de veces.
            if (count($state['marks'][0]) === count($state['marks'][1])) {
                $solved = [self::solved($state, 0), self::solved($state, 1)];
                $state['over'] = $solved[0] || $solved[1] || count($state['marks'][$seat]) >= self::MAX_GUESSES;
                $state['winner'] = $solved[0] === $solved[1] ? null : ($solved[0] ? 0 : 1);
            }
        }
        $state['turn'] = $rival;
        $state['draft'] = '';

        return $state;
    }

    /** Una tecla del teclado de Telegram. SEND no cambia nada: ahí se juega el número. */
    public static function type(array $state, int $seat, int $key): ?array
    {
        $draft = $state['draft'];
        $next = match (true) {
            self::isOver($state) || $state['turn'] !== $seat => $draft,
            $key === self::ERASE => substr($draft, 0, -1),
            $key >= 0 && $key <= 9 && strlen($draft) < self::DIGITS => $draft.$key,
            default => $draft,
        };

        return $next === $draft ? null : ['draft' => $next] + $state;
    }

    public static function isOver(array $state): bool
    {
        return $state['over'];
    }

    /** El número del otro se ve recién al terminar. */
    public static function view(array $state, int $seat): array
    {
        return [
            'hiding' => self::isHiding($state),
            'chance' => self::isLastChance($state),
            'secrets' => array_map(fn (int $s) => $s === $seat || self::isOver($state) ? $state['secrets'][$s] : null, [0, 1]),
            'tries' => [self::tries($state, 0), self::tries($state, 1)],
            'max' => self::MAX_GUESSES,
        ];
    }

    /** @return array<int,array{0:string,1:string}> cada intento con sus pistas 🟢🟡⚫ */
    public static function tries(array $state, int $seat): array
    {
        return array_map(fn (string $guess) => [$guess, CodeModule::feedback($state['secrets'][1 - $seat], $guess)], $state['marks'][$seat]);
    }

    /** Todavía falta que alguno elija su número. */
    public static function isHiding(array $state): bool
    {
        return in_array(null, $state['secrets'], true);
    }

    /** Quien empezó ya lo descubrió: al otro le queda un intento para empatar. */
    public static function isLastChance(array $state): bool
    {
        return ! self::isOver($state) && self::solved($state, 1 - $state['turn']);
    }

    private static function solved(array $state, int $seat): bool
    {
        return $state['marks'][$seat] !== [] && in_array($state['secrets'][1 - $seat], $state['marks'][$seat], true);
    }
}

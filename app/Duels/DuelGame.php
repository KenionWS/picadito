<?php

namespace App\Duels;

/**
 * Las reglas de un juego 1 vs 1, sin base de datos ni mensajes. El estado es un array con lo que necesite cada juego y
 * siempre: turn (0 o 1), winner (0, 1 o null) y marks (las casillas de cada uno, o lo que haya jugado). Duels le suma first,
 * quién empezó.
 *
 * Cada juego define CODE (duels.game y su dirección en la web), NAME, CELLS (cuántas jugadas distintas hay), COMMAND (lo que se manda en Telegram) y TEXTS (con qué
 * empiezan sus textos en bot_texts).
 */
interface DuelGame
{
    /** @param  int  $turn  quién empieza */
    public static function start(int $turn): array;

    /** @return array|null null si no se puede: no es su turno, la casilla no está libre o la partida terminó */
    public static function play(array $state, int $seat, int $cell): ?array;

    public static function isOver(array $state): bool;

    /** Lo que ve la página de ese jugador: nada que no tenga que saber. */
    public static function view(array $state, int $seat): array;
}

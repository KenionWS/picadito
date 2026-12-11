<?php

namespace App\Admin;

use App\Bot\BotKernel;
use App\Games\Streaks;
use App\Models\Play;
use App\Models\PlayMove;
use App\Models\UserSession;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Borra la partida de un jugador para que pueda volver a jugar ese desafío (pensado para pruebas).
 * Le recalcula la racha sin esa partida, lo saca de la partida en curso y le devuelve las respuestas de
 * "después de jugar".
 */
class PlayReset
{
    public function __construct(private Streaks $streaks) {}

    public function reset(Play $play): void
    {
        $user = $play->user;
        $day = $play->challenge->game_day->toDateString();

        DB::transaction(function () use ($play, $user) {
            PlayMove::where('play_id', $play->id)->delete();
            $play->delete();

            $session = UserSession::find($user->id);
            if ($session && ($session->context['play_id'] ?? null) === $play->id) {
                $session->set('idle');
            }

            $this->streaks->recompute($user);
        });

        Cache::forget(BotKernel::afterGameKey($user->id, $day));
    }
}

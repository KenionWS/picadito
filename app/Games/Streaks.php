<?php

namespace App\Games;

use App\Models\DailyChallenge;
use App\Models\User;
use App\Support\GameClock;

/**
 * Racha: días de juego consecutivos con una partida terminada, gane o pierda.
 * Un día con el desafío anulado (voided), o sin desafío publicado, no corta la racha.
 */
class Streaks
{
    private const MAX_LOOKBACK_DAYS = 30;

    public function __construct(private GameClock $clock) {}

    /** El último día de juego anterior a $day que contaba para la racha. */
    public function previousPlayableDay(string $day): string
    {
        $candidate = $this->clock->previousGameDay($day);

        for ($i = 0; $i < self::MAX_LOOKBACK_DAYS; $i++) {
            $challenge = DailyChallenge::whereDate('game_day', $candidate)->first(['id', 'status']);
            if ($challenge && $challenge->status !== 'voided') {
                return $candidate;
            }
            $candidate = $this->clock->previousGameDay($candidate);
        }

        return $candidate;
    }

    /** Al terminar una partida: suma 1 si jugó el día jugable anterior, si no arranca en 1. */
    public function recordFinishedPlay(User $user, string $day): void
    {
        $last = $user->last_played_day?->toDateString();
        if ($last !== null && $last >= $day) {
            return;
        }

        $user->current_streak = $last === $this->previousPlayableDay($day) ? $user->current_streak + 1 : 1;
        $user->best_streak = max($user->best_streak, $user->current_streak);
        $user->last_played_day = $day;
        $user->save();
    }

    /**
     * streaks:reconcile: pone current_streak = 0 a quien no terminó el día jugable anterior.
     * Es idempotente; se corre después de publicar.
     *
     * @return int usuarios a los que se les cortó la racha
     */
    public function reconcile(?string $today = null): int
    {
        $expected = $this->previousPlayableDay($today ?? $this->clock->gameDay());

        return User::where('current_streak', '>', 0)
            ->where(fn ($q) => $q->whereNull('last_played_day')->orWhereDate('last_played_day', '<', $expected))
            ->update(['current_streak' => 0]);
    }
}

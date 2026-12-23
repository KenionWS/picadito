<?php

namespace App\Telegram;

use App\Bot\BotUi;
use App\Games\Rankings;
use App\Models\User;
use App\Support\BotTexts;
use App\Support\GameClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Ranking de los juegos que están solo en Telegram: suma los puntos de todos. No se mezcla con el del juego del día,
 * que es el mismo para WhatsApp y Telegram. Un juego nuevo entra llamando a record() cuando alguien termina.
 */
class TelegramRanking
{
    private const TOP = 10;

    private const FINISHED_TOP = 5;

    public function __construct(private Rankings $rankings, private BotTexts $texts, private GameClock $clock) {}

    /** Guarda los puntos de una partida terminada. Vale la primera de cada persona, juego y día. */
    public function record(User $user, string $game, string $day, int $score): void
    {
        DB::table('telegram_scores')->insertOrIgnore([
            'user_id' => $user->id, 'game' => $game, 'game_day' => $day, 'score' => $score, 'finished_at' => now(),
        ]);
    }

    /** @return Collection<int,object{user_id:int,alias:string,points:int,position:int}> */
    public function day(string $day, ?User $viewer = null): Collection
    {
        return $this->between($day, $day, $viewer);
    }

    /** De lunes a domingo. @return Collection<int,object{user_id:int,alias:string,points:int,position:int}> */
    public function week(string $day, ?User $viewer = null): Collection
    {
        return $this->between(...$this->rankings->weekRange($day), viewer: $viewer);
    }

    /** Al terminar un juego de Telegram: retar a alguien, el ranking y las ligas. */
    public static function finishedButtons(BotTexts $texts): array
    {
        return DuelTable::duelButton($texts) + self::button($texts);
    }

    /** El ranking de Telegram y las ligas, para cuando mira otro ranking. */
    public static function button(BotTexts $texts): array
    {
        return ['RANKING TELEGRAM' => $texts->get('btn_extras_ranking')] + Leagues::button($texts);
    }

    /** Respuesta de RANKING TELEGRAM: hoy y la semana en un solo mensaje. */
    public function text(User $user): string
    {
        $today = $this->clock->gameDay();
        $week = $this->week($today, $user);
        if ($week->isEmpty()) {
            return $this->texts->get('extras_ranking_empty');
        }
        [$from, $to] = array_map(fn ($d) => CarbonImmutable::parse($d)->format('d/m'), $this->rankings->weekRange($today));
        $day = $this->day($today, $user);

        return $this->texts->get('extras_ranking', [
            'today' => $day->isEmpty() ? $this->texts->get('extras_ranking_nobody') : $this->rows($day, $user, self::TOP),
            'week' => $this->rows($week, $user, self::TOP),
            'from' => $from,
            'to' => $to,
        ]);
    }

    /** Lo que se suma al resultado cuando alguien termina un juego. */
    public function finishedText(User $user): string
    {
        return $this->texts->get('extras_ranking_finished', [
            'rows' => $this->rows($this->day($this->clock->gameDay(), $user), $user, self::FINISHED_TOP),
        ]);
    }

    /** El top y, si quedó más abajo, también la persona con su puesto. */
    private function rows(Collection $all, User $user, int $limit): string
    {
        $rows = $all->take($limit);
        $mine = $all->firstWhere('user_id', $user->id);
        if ($mine && ! $rows->contains('user_id', $user->id)) {
            $rows->push($mine);
        }

        return BotUi::rows($this->texts, $rows, 'points', $user);
    }

    private function between(string $from, string $to, ?User $viewer): Collection
    {
        $rows = DB::table('telegram_scores')->join('users', 'users.id', '=', 'telegram_scores.user_id')
            ->whereBetween('telegram_scores.game_day', [$from, $to])
            ->where(fn ($q) => $q->where('users.is_test', false)->when($viewer, fn ($q) => $q->orWhere('users.id', $viewer->id)))
            ->groupBy('telegram_scores.user_id', 'users.alias', 'users.profile_name')
            ->selectRaw('telegram_scores.user_id, users.alias, users.profile_name, SUM(telegram_scores.score) AS points, MAX(telegram_scores.finished_at) AS last_finished')
            ->orderByDesc('points')
            ->when($viewer, fn ($q) => $q->orderByRaw('telegram_scores.user_id = ? DESC', [$viewer->id]))
            ->orderBy('last_finished')->orderBy('telegram_scores.user_id')
            ->get()
            ->map(fn ($row) => (object) [
                'user_id' => (int) $row->user_id,
                'alias' => $row->alias ?? $row->profile_name ?? '—',
                'points' => (int) $row->points,
            ]);

        return $this->rankings->withPositions($rows, 'points');
    }
}

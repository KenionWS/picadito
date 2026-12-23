<?php

namespace App\Admin;

use App\Support\GameClock;
use App\Telegram\DailyExtra;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Cómo les va a los extras de Telegram. Cuentan las mismas personas que en Statistics. */
class ExtraStatistics
{
    public function __construct(private GameClock $clock, private StatisticsStart $start, private StatisticsExclusions $exclusions) {}

    /** Los extras que salieron en los últimos días, del más nuevo al más viejo. */
    public function days(int $days = 30): Collection
    {
        $today = $this->clock->gameDay();
        $from = max(CarbonImmutable::parse($today)->subDays($days - 1)->toDateString(), (string) $this->start->day());
        $since = $this->start->at();
        $out = $this->exclusions->ids();
        $counted = fn ($q) => $q->when($since, fn ($w) => $w->where('created_at', '>=', $since))
            ->whereHas('user', fn ($u) => $u->where('is_test', false)->whereNotIn('id', $out));
        $finished = fn ($q) => $counted($q)->whereNotNull('finished_at');

        return collect(DailyExtra::GAMES)->flatMap(fn (string $model, string $code) => $model::whereBetween('game_day', [$from, $today])
            ->withCount(['plays as players' => $counted, 'plays as finished' => $finished])->withSum(['plays as score_sum' => $finished], 'score')
            ->get()->toBase()->map(fn ($game) => (object) [
                'day' => $game->game_day->toDateString(),
                'game' => DailyExtra::NAMES[$code],
                'players' => (int) $game->players,
                'finished' => (int) $game->finished,
                'score_sum' => (int) $game->score_sum,
            ])->all())->sortByDesc('day')->values();
    }

    /** Lo mismo, sumado por juego. */
    public function byGame(Collection $days): Collection
    {
        return $days->groupBy('game')->map(fn (Collection $rows, string $game) => (object) [
            'game' => $game,
            'days' => $rows->count(),
            'players' => (int) round($rows->avg('players')),
            'finished_pct' => $rows->sum('players') ? (int) round(100 * $rows->sum('finished') / $rows->sum('players')) : null,
            'avg_score' => $rows->sum('finished') ? (int) round($rows->sum('score_sum') / $rows->sum('finished')) : null,
        ])->sortByDesc('players')->values();
    }
}

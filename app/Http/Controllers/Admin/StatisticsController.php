<?php

namespace App\Http\Controllers\Admin;

use App\Admin\Invitations;
use App\Admin\Statistics;
use App\Admin\StatisticsExclusions;
use App\Admin\StatisticsStart;
use App\Duels\Duels;
use App\Games\Rankings;
use App\Http\Controllers\Controller;
use App\Models\DailyChallenge;
use App\Models\User;
use App\Support\GameClock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Estadísticas de cualquier día, rankings diario y semanal, y evolución. */
class StatisticsController extends Controller
{
    private const RANKING_LIMIT = 500;

    public function show(Request $request, Statistics $statistics, Invitations $invitations, Rankings $rankings, GameClock $clock, Duels $duels,
        StatisticsStart $start, StatisticsExclusions $exclusions): View
    {
        $today = $clock->gameDay();
        $day = (string) $request->query('dia', '');
        $day = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $day, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $day : $today;

        $challenge = DailyChallenge::with('gameType')->whereDate('game_day', $day)->first();
        $evolution = $statistics->evolution();

        return view('admin.statistics', [
            'day' => $day,
            'today' => $today,
            'since' => $start->at(),
            'excluded' => User::whereIn('id', $exclusions->ids())->get(),
            'beforeStart' => $start->day() !== null && $day < $start->day(),
            'challenge' => $challenge,
            'previousDay' => DailyChallenge::where('game_day', '<', $day)->orderByDesc('game_day')->first()?->game_day->toDateString(),
            'nextDay' => DailyChallenge::where('game_day', '>', $day)->orderBy('game_day')->first()?->game_day->toDateString(),
            'firstDay' => DailyChallenge::orderBy('game_day')->first()?->game_day->toDateString(),
            'stats' => $challenge && $challenge->status !== 'voided' ? $statistics->day($challenge) : null,
            'daily' => $challenge ? $rankings->dailyTop($challenge, self::RANKING_LIMIT) : collect(),
            'weekly' => $rankings->weekly($day),
            'week' => $rankings->weekRange($day),
            'evolution' => $evolution,
            'users' => $statistics->users([$day, ...$evolution->pluck('day')]),
            'games' => $statistics->byGame($evolution),
            'invitations' => $invitations->summary($day),
            'duels' => $duels->summary($day, since: $start->at(), without: $exclusions->ids()),
            'community' => $statistics->community($today),
        ]);
    }

    /** Empieza a contar desde ahora. No borra nada. */
    public function restart(StatisticsStart $start): RedirectResponse
    {
        $start->restart();

        return redirect()->route('admin.statistics')->with('status', 'Listo: las estadísticas cuentan desde ahora. No se borró nada.');
    }

    public function undoRestart(StatisticsStart $start): RedirectResponse
    {
        $start->undo();

        return redirect()->route('admin.statistics')->with('status', 'Las estadísticas vuelven a contar todo, desde el primer día.');
    }
}

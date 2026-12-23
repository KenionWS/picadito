<?php

namespace App\Http\Controllers\Admin;

use App\Admin\ExtraStatistics;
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
use App\Telegram\TelegramRanking;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Números: cualquier día con sus rankings, la evolución y cómo le va a cada juego. */
class StatisticsController extends Controller
{
    private const RANKING_LIMIT = 500;

    public function __construct(private StatisticsStart $start, private StatisticsExclusions $exclusions) {}

    /** Un día: cuántos jugaron, el aviso, los horarios y los rankings del día y de su semana. */
    public function show(Request $request, Statistics $statistics, Rankings $rankings, TelegramRanking $telegram, GameClock $clock): View
    {
        $today = $clock->gameDay();
        $day = (string) $request->query('dia', '');
        $day = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $day, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $day : $today;

        $challenge = DailyChallenge::with('gameType')->whereDate('game_day', $day)->first();

        return $this->page('day', [
            'day' => $day,
            'today' => $today,
            'beforeStart' => $this->start->day() !== null && $day < $this->start->day(),
            'challenge' => $challenge,
            'previousDay' => DailyChallenge::where('game_day', '<', $day)->orderByDesc('game_day')->first()?->game_day->toDateString(),
            'nextDay' => DailyChallenge::where('game_day', '>', $day)->orderBy('game_day')->first()?->game_day->toDateString(),
            'firstDay' => DailyChallenge::orderBy('game_day')->first()?->game_day->toDateString(),
            'stats' => $challenge && $challenge->status !== 'voided' ? $statistics->day($challenge) : null,
            'daily' => $challenge ? $rankings->dailyTop($challenge, self::RANKING_LIMIT) : collect(),
            'weekly' => $rankings->weekly($day),
            'extraDaily' => $telegram->day($day),
            'extraWeekly' => $telegram->week($day),
            'week' => $rankings->weekRange($day),
            'users' => $statistics->users([$day]),
        ]);
    }

    /** La comunidad hoy, los últimos 30 juegos y las invitaciones. */
    public function evolution(Statistics $statistics, Invitations $invitations, Duels $duels, GameClock $clock): View
    {
        $today = $clock->gameDay();
        $evolution = $statistics->evolution();

        return $this->page('evolution', [
            'evolution' => $evolution,
            'users' => $statistics->users($evolution->pluck('day')->all()),
            'invitations' => $invitations->summary($today),
            'duels' => $duels->summary($today, since: $this->start->at(), without: $this->exclusions->ids()),
            'community' => $statistics->community($today),
        ]);
    }

    /** Cómo le va a cada juego del día, a cada extra de Telegram y a cada duelo. */
    public function games(Statistics $statistics, ExtraStatistics $extras, Duels $duels, GameClock $clock): View
    {
        $days = $extras->days();

        return $this->page('games', [
            'games' => $statistics->byGame($statistics->evolution()),
            'extras' => $extras->byGame($days),
            'extraDays' => $days,
            'duels' => $duels->byGame($clock->now()->toDateString(), since: $this->start->at(), without: $this->exclusions->ids()),
        ]);
    }

    /** Empieza a contar desde ahora. No borra nada. */
    public function restart(): RedirectResponse
    {
        $this->start->restart();

        return redirect()->route('admin.statistics')->with('status', 'Listo: las estadísticas cuentan desde ahora. No se borró nada.');
    }

    public function undoRestart(): RedirectResponse
    {
        $this->start->undo();

        return redirect()->route('admin.statistics')->with('status', 'Las estadísticas vuelven a contar todo, desde el primer día.');
    }

    private function page(string $view, array $data): View
    {
        return view('admin.statistics.'.$view, $data + [
            'since' => $this->start->at(),
            'excluded' => User::whereIn('id', $this->exclusions->ids())->get(),
        ]);
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Admin\ChallengeAdmin;
use App\Admin\MessageUsage;
use App\Admin\StatisticsExclusions;
use App\Admin\StatisticsStart;
use App\Admin\TodayBoard;
use App\Duels\Duels;
use App\Games\ChallengePublisher;
use App\Games\DailyNoticeSender;
use App\Games\ResultsSummary;
use App\Http\Controllers\Controller;
use App\Models\DailyChallenge;
use App\Models\DailyNotice;
use App\Support\GameClock;
use App\Support\Settings;
use App\Telegram\ExtraNotice;
use Carbon\CarbonImmutable;
use Illuminate\View\View;

/** Hoy: la portada del admin. Cómo va el día, qué falta resolver y los envíos. */
class TodayController extends Controller
{
    public function __invoke(
        GameClock $clock, ChallengePublisher $publisher, ChallengeAdmin $admin, TodayBoard $board, ResultsSummary $summary,
        DailyNoticeSender $notices, ExtraNotice $extraNotice, MessageUsage $messages, Settings $settings,
        Duels $duels, StatisticsStart $start, StatisticsExclusions $exclusions,
    ): View {
        $day = $clock->gameDay();
        $publisher->ensureForDay($day); // si el cron no corrió y nadie escribió, el de hoy sale acá (idempotente)
        $challenge = DailyChallenge::with('gameType')->whereDate('game_day', $day)->first();
        $live = $challenge?->status === 'live';
        $week = $board->week();
        $usage = $messages->current();

        return view('admin.today', [
            'date' => CarbonImmutable::parse($day)->locale('es'),
            'challenge' => $challenge,
            'stats' => $challenge ? $admin->stats($challenge) : null,
            'notice' => $live ? ['pending' => $notices->pendingCount($challenge),
                'sent' => DailyNotice::whereDate('game_day', $day)->where('status', 'sent')->count()] : null,
            'results' => $live ? $admin->resultsCounts($challenge, $summary) : null,
            'resultsHour' => $settings->get('results_auto', true) ? (string) $settings->get('results_hour', '21:00') : null,
            'extra' => ['name' => $week[0]['extra'], 'players' => $board->extraPlayers(),
                'pending' => $extraNotice->pendingCount(), 'sent' => $extraNotice->sentCount()],
            'duels' => $duels->summary($clock->now()->toDateString(), 1, $start->at(), $exclusions->ids()),
            'week' => $week,
            'pending' => $board->pending($week, $challenge, $usage),
            'usage' => $usage,
        ]);
    }
}

<?php

namespace App\Bot;

use App\Games\GameEngine;
use App\Games\Rankings;
use App\Models\User;
use App\Support\BotTexts;
use App\Support\GameClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Respuestas de RANKING (top 10 del día) y SEMANA (top 10 semanal). */
class RankingReplies
{
    private const MEDALS = [1 => '🥇', 2 => '🥈', 3 => '🥉'];

    public function __construct(
        private Rankings $rankings,
        private GameEngine $engine,
        private GameClock $clock,
        private BotTexts $texts,
    ) {}

    public function daily(User $user): BotReply
    {
        $challenge = $this->engine->todayChallenge();
        if (! $challenge) {
            return BotReply::text($this->texts->get('no_challenge'), 'ranking');
        }

        $vars = ['game' => $challenge->snapshot['_meta']['name'] ?? '', 'number' => $challenge->number];
        $top = $this->rankings->dailyTop($challenge, 10, $user);

        if ($top->isEmpty()) {
            $body = $this->texts->get('ranking_daily_empty', $vars);
        } else {
            $standing = $this->rankings->dailyStanding($challenge, $user);
            $me = $standing
                ? $this->texts->get('ranking_me_daily', $standing)
                : $this->texts->get('ranking_me_not_played');

            $body = $this->texts->get('ranking_daily', $vars + [
                'rows' => $this->rows($top, 'score', $user),
                'me' => $me,
            ]);
        }

        return new BotReply([OutboundMessage::buttons($body, [
            'SEMANA' => $this->texts->get('btn_week'),
            'LIGAS' => $this->texts->get('btn_leagues'),
        ])], 'ranking');
    }

    public function weekly(User $user): BotReply
    {
        $day = $this->clock->gameDay();
        [$from, $to] = $this->rankings->weekRange($day);
        $vars = ['from' => $this->shortDate($from), 'to' => $this->shortDate($to)];

        $all = $this->rankings->weekly($day, $user);
        if ($all->isEmpty()) {
            return BotReply::text($this->texts->get('ranking_weekly_empty', $vars), 'semana');
        }

        $mine = $all->firstWhere('user_id', $user->id);
        $me = $mine
            ? $this->texts->get('ranking_me_weekly', ['position' => $mine->position, 'players' => $all->count(), 'points' => $mine->points, 'max' => 700])
            : $this->texts->get('ranking_me_weekly_none');

        return BotReply::text($this->texts->get('ranking_weekly', $vars + [
            'rows' => $this->rows($all->take(10), 'points', $user),
            'me' => $me,
        ]), 'semana');
    }

    /** Filas "🥇 Ana · 100", "4. Juan · 80 👈". */
    public function rows(Collection $rows, string $field, ?User $viewer = null): string
    {
        return $rows->map(fn ($row) => $this->texts->get('ranking_row', [
            'medal' => self::MEDALS[$row->position] ?? $row->position.'.',
            'alias' => $row->alias,
            'score' => $row->{$field},
        ]).($viewer && $row->user_id === $viewer->id ? ' 👈' : ''))->implode("\n");
    }

    private function shortDate(string $date): string
    {
        return CarbonImmutable::parse($date)->format('d/m');
    }
}

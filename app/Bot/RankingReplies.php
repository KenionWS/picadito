<?php

namespace App\Bot;

use App\Games\GameEngine;
use App\Games\Rankings;
use App\Models\User;
use App\Support\BotTexts;
use App\Support\GameClock;
use App\Telegram\DuelTable;
use App\Telegram\Leagues;
use App\Telegram\TelegramRanking;
use Carbon\CarbonImmutable;

/** Respuestas de RANKING (top 10 del día) y SEMANA (top 10 semanal). */
class RankingReplies
{
    public function __construct(
        private Rankings $rankings,
        private GameEngine $engine,
        private GameClock $clock,
        private BotTexts $texts,
        private BotUi $ui,
        private TelegramRanking $telegram,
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
                'rows' => $this->ui->rankingRows($top, 'score', $user),
                'me' => $me,
            ]);
        }

        return new BotReply([OutboundMessage::buttons($body, [
            'SEMANA' => $this->texts->get('btn_week'),
        ] + ($user->channel() === 'telegram' ? TelegramRanking::button($this->texts) : []), telegramRow: DuelTable::duelRow($this->texts))], 'ranking');
    }

    /** RANKING TELEGRAM: el de los juegos que están solo ahí. */
    public function telegram(User $user): BotReply
    {
        $body = $this->telegram->text($user);

        return new BotReply([OutboundMessage::buttons($body, $this->ui->extraButton($user) + Leagues::button($this->texts), telegramRow: DuelTable::duelRow($this->texts))], 'ranking_telegram');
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
            'rows' => $this->ui->rankingRows($all->take(10), 'points', $user),
            'me' => $me,
        ]), 'semana');
    }

    private function shortDate(string $date): string
    {
        return CarbonImmutable::parse($date)->format('d/m');
    }
}

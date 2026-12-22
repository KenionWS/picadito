<?php

namespace App\Admin;

use App\Games\Rankings;
use App\Models\DailyChallenge;
use App\Models\User;
use App\Support\GameClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Números para la pantalla de Estadísticas. Los usuarios de test y los de StatisticsExclusions nunca cuentan, y los desafíos anulados tampoco
 * (sus partidas quedan voided). Si se empezó de cero (StatisticsStart), lo anterior solo sirve para saber quién ya había jugado. "Jugó" es haber empezado la partida, la haya terminado o no.
 */
class Statistics
{
    public function __construct(private GameClock $clock, private StatisticsStart $start, private StatisticsExclusions $exclusions) {}

    /**
     * Personas que le escribieron al bot por primera vez ese día de juego, y cuántas había en total al cerrar el día.
     * Cuentan aunque no hayan elegido nombre ni jugado.
     *
     * @param  string[]  $days
     * @return array<string, object{new:int,named:int,total:int}>
     */
    public function users(array $days): array
    {
        $since = $this->start->at();
        $joined = User::where('is_test', false)->whereNotIn('id', $this->exclusions->ids())->get(['id', 'alias', 'created_at'])
            ->map(fn (User $u) => ['day' => $this->clock->gameDay($u->created_at->toImmutable()), 'named' => $u->alias !== null,
                'counts' => ! $since || $u->created_at->gte($since)]);

        $out = [];
        foreach ($days as $day) {
            $new = $joined->where('day', $day)->where('counts', true);
            $out[$day] = (object) [
                'new' => $new->count(),
                'named' => $new->where('named', true)->count(),
                'total' => $joined->where('day', '<=', $day)->count(),
            ];
        }

        return $out;
    }

    /** Un día en detalle. */
    public function day(DailyChallenge $challenge): array
    {
        $day = $challenge->game_day->toDateString();
        $plays = $this->plays()->where('plays.daily_challenge_id', $challenge->id)
            ->get(['plays.user_id', 'plays.status', 'plays.score', 'plays.started_at', 'plays.finished_at', 'users.referred_by_user_id']);
        $players = $plays->pluck('user_id');
        $finished = $plays->whereIn('status', Rankings::FINISHED);

        $veterans = $this->playsWithDay(all: true)->where('daily_challenges.game_day', '<', $day)
            ->whereIn('plays.user_id', $players)->distinct()->pluck('plays.user_id');
        $new = $plays->whereNotIn('user_id', $veterans);

        $previous = DailyChallenge::where('status', '!=', 'voided')->where('game_day', '<', $day)
            ->when($this->start->day(), fn ($q, $first) => $q->where('game_day', '>=', $first))->orderByDesc('game_day')->first();
        $before = $previous ? $this->plays()->where('plays.daily_challenge_id', $previous->id)->pluck('plays.user_id') : collect();
        $retained = $before->intersect($players)->count();

        $hours = array_fill(0, 24, 0);
        foreach ($plays as $play) {
            $hours[CarbonImmutable::parse($play->started_at)->hour]++;
        }

        return [
            'players' => $plays->count(),
            'finished' => $finished->count(),
            'finished_pct' => $this->pct($finished->count(), $plays->count()),
            'win_pct' => $this->pct($finished->where('status', 'won')->count(), $finished->count()),
            'avg_score' => $finished->isEmpty() ? null : (int) round($finished->avg('score')),
            'minutes' => $this->medianMinutes($finished),
            'new' => $new->count(),
            'referred' => $new->whereNotNull('referred_by_user_id')->count(),
            'previous' => $previous,
            'previous_players' => $before->count(),
            'retained' => $retained,
            'retained_pct' => $this->pct($retained, $before->count()),
            'hours' => $hours,
            'notice' => $this->notice($challenge),
        ];
    }

    /** Los últimos desafíos, del más viejo al más nuevo, para ver la evolución. */
    public function evolution(int $days = 30): Collection
    {
        // Uno más que los pedidos: hace falta el día anterior para saber quién volvió.
        $challenges = DailyChallenge::with('gameType')->when($this->start->day(), fn ($q, $first) => $q->where('game_day', '>=', $first))->orderByDesc('game_day')->limit($days + 1)->get()->reverse()->values();
        $plays = $this->plays()->whereIn('plays.daily_challenge_id', $challenges->pluck('id'))
            ->get(['plays.daily_challenge_id', 'plays.user_id', 'plays.status', 'plays.score'])->groupBy('daily_challenge_id');
        $firstDay = $this->playsWithDay(all: true)->groupBy('plays.user_id')
            ->selectRaw('plays.user_id, MIN(daily_challenges.game_day) AS first_day')->pluck('first_day', 'user_id');
        $notices = $this->noticeRows($challenges->map(fn ($c) => $c->game_day->toDateString())->all())
            ->where('daily_notices.status', 'sent')->groupBy('daily_notices.game_day')
            ->selectRaw("daily_notices.game_day AS game_day, SUM(plays.id IS NOT NULL) AS played,
                SUM(plays.id IS NOT NULL OR messages.channel = 'telegram' OR COALESCE(messages.delivery_status, '') IN ('delivered', 'read')) AS arrived")
            ->get()->keyBy(fn ($r) => substr((string) $r->game_day, 0, 10));

        $previous = null;
        $rows = $challenges->map(function (DailyChallenge $c) use ($plays, $firstDay, $notices, &$previous) {
            $day = $c->game_day->toDateString();
            $mine = $plays->get($c->id, collect());
            $players = $mine->pluck('user_id');
            $finished = $mine->whereIn('status', Rankings::FINISHED);
            $won = $finished->where('status', 'won')->count();
            $new = $players->filter(fn ($id) => substr((string) $firstDay[$id], 0, 10) === $day)->count();
            $arrived = (int) ($notices->get($day)->arrived ?? 0);
            $played = (int) ($notices->get($day)->played ?? 0);

            $row = (object) [
                'day' => $day,
                'date' => $c->game_day,
                'game' => $c->gameType->name,
                'emoji' => $c->gameType->emoji,
                'voided' => $c->status === 'voided',
                'players' => $mine->count(),
                'new' => $new,
                'returning' => $mine->count() - $new,
                'retained_pct' => $previous === null || $c->status === 'voided' ? null : $this->pct($previous->intersect($players)->count(), $previous->count()),
                'finished' => $finished->count(),
                'finished_pct' => $this->pct($finished->count(), $mine->count()),
                'won' => $won,
                'win_pct' => $this->pct($won, $finished->count()),
                'score_sum' => (int) $finished->sum('score'),
                'avg_score' => $finished->isEmpty() ? null : (int) round($finished->avg('score')),
                'notice_arrived' => $arrived,
                'notice_played' => $played,
                'notice_pct' => $this->pct($played, $arrived),
            ];
            if (! $row->voided) {
                $previous = $players;
            }

            return $row;
        });

        return $rows->count() > $days ? $rows->slice(1)->values() : $rows;
    }

    /** Cómo le va a cada juego, juntando los días de la evolución. */
    public function byGame(Collection $evolution): Collection
    {
        return $evolution->where('voided', false)->groupBy('game')->map(fn (Collection $rows, string $game) => (object) [
            'game' => $game,
            'emoji' => $rows->first()->emoji,
            'days' => $rows->count(),
            'players' => (int) round($rows->avg('players')),
            'finished_pct' => $this->pct($rows->sum('finished'), $rows->sum('players')),
            'win_pct' => $this->pct($rows->sum('won'), $rows->sum('finished')),
            'avg_score' => $rows->sum('finished') ? (int) round($rows->sum('score_sum') / $rows->sum('finished')) : null,
        ])->sortByDesc('players')->values();
    }

    public function community(string $today): array
    {
        $real = fn () => User::where('is_test', false)->whereNotIn('id', $this->exclusions->ids());

        return [
            'registered' => $real()->whereNotNull('alias')->count(),
            'active_week' => $this->playsWithDay()
                ->whereBetween('daily_challenges.game_day', [CarbonImmutable::parse($today)->subDays(6)->toDateString(), $today])
                ->distinct()->count('plays.user_id'),
            'reachable' => $real()->where('status', 'active')->reachable()->count(),
            'telegram' => $real()->whereNotNull('telegram_id')->count(),
            'notices_off' => $real()->where('status', 'active')->where('notify_daily', false)->count(),
            'unsubscribed' => $real()->where('status', 'unsubscribed')->count(),
            'streaks' => $real()->where('current_streak', '>', 1)->orderByDesc('current_streak')->orderBy('id')->limit(5)->get(),
        ];
    }

    // --- internos -----------------------------------------------------------------------------

    /**
     * Qué pasó con los que recibieron el aviso del juego. "Jugó" es haber empezado después de recibirlo.
     * A quien jugó le llegó seguro, aunque WhatsApp no haya informado la entrega. Telegram no informa ni la entrega ni
     * la lectura: si aceptó el mensaje, se toma como entregado.
     */
    private function notice(DailyChallenge $challenge): array
    {
        $rows = $this->noticeRows([$challenge->game_day->toDateString()])
            ->get(['daily_notices.user_id', 'daily_notices.status', 'messages.delivery_status', 'messages.channel', 'plays.status as play_status', 'users.alias', 'users.profile_name']);

        $sent = $rows->where('status', 'sent');
        $played = $sent->whereNotNull('play_status');
        $arrived = $sent->filter(fn ($r) => $r->play_status !== null || $r->channel === 'telegram' || in_array($r->delivery_status, ['delivered', 'read'], true));

        return [
            'sent' => $sent->count(),
            'failed' => $rows->where('status', 'failed')->count(),
            'arrived' => $arrived->count(),
            'read' => $sent->filter(fn ($r) => $r->play_status !== null || $r->delivery_status === 'read')->count(),
            'telegram' => $sent->where('channel', 'telegram')->count(),
            'played' => $played->count(),
            'played_pct' => $this->pct($played->count(), $arrived->count()),
            'finished' => $played->whereIn('play_status', Rankings::FINISHED)->count(),
            'missing' => $arrived->whereNull('play_status')->map(fn ($r) => (object) [
                'user_id' => (int) $r->user_id, 'alias' => $r->alias ?? $r->profile_name ?? '—',
            ])->sortBy('alias', SORT_NATURAL | SORT_FLAG_CASE)->values(),
        ];
    }

    /** @param  bool  $all  también las de antes de empezar de cero */
    private function plays(bool $all = false): Builder
    {
        return DB::table('plays')->join('users', 'users.id', '=', 'plays.user_id')
            ->where('users.is_test', false)->whereNotIn('users.id', $this->exclusions->ids())->where('plays.status', '!=', 'voided')
            ->when($all ? null : $this->start->at(), fn ($q, $since) => $q->where('plays.started_at', '>=', $since));
    }

    private function playsWithDay(bool $all = false): Builder
    {
        return $this->plays($all)->join('daily_challenges', 'daily_challenges.id', '=', 'plays.daily_challenge_id');
    }

    /** Avisos de esos días, con su mensaje y la partida que empezó después (si hubo). */
    private function noticeRows(array $days): Builder
    {
        return DB::table('daily_notices')
            ->join('users', 'users.id', '=', 'daily_notices.user_id')
            ->join('daily_challenges', 'daily_challenges.game_day', '=', 'daily_notices.game_day')
            ->leftJoin('messages', 'messages.id', '=', 'daily_notices.message_id')
            ->leftJoin('plays', fn ($join) => $join->on('plays.daily_challenge_id', '=', 'daily_challenges.id')
                ->on('plays.user_id', '=', 'daily_notices.user_id')
                ->on('plays.started_at', '>=', 'daily_notices.created_at')
                ->where('plays.status', '!=', 'voided'))
            ->where('users.is_test', false)->whereNotIn('users.id', $this->exclusions->ids())
            ->when($this->start->at(), fn ($q, $since) => $q->where('daily_notices.created_at', '>=', $since))
            ->whereIn('daily_notices.game_day', $days);
    }

    private function pct(int $part, int $total): ?int
    {
        return $total > 0 ? (int) round(100 * $part / $total) : null;
    }

    /** Mediana y no promedio: quien deja la partida abierta y vuelve a la noche no la distorsiona. */
    private function medianMinutes(Collection $finished): ?float
    {
        $seconds = $finished->whereNotNull('finished_at')
            ->map(fn ($p) => CarbonImmutable::parse($p->started_at)->diffInSeconds(CarbonImmutable::parse($p->finished_at)))->median();

        return $seconds === null ? null : round($seconds / 60, 1);
    }
}

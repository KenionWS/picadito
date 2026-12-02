<?php

namespace App\Games;

use App\Models\DailyChallenge;
use App\Models\League;
use App\Models\Play;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Rankings sobre plays (índice idx_ranking). Cuentan solo las partidas terminadas (won/lost).
 * Los usuarios de test quedan afuera, salvo el que mira (así el simulador ve su propio puesto).
 *
 * - Diario: más puntaje primero; a igual puntaje, terminó antes (finished_at).
 * - Semanal: suma de lunes a domingo (máximo 700); a igual suma, quien terminó su última partida antes.
 */
class Rankings
{
    public const FINISHED = ['won', 'lost'];

    // --- Diario -------------------------------------------------------------------------------

    /** @return Collection<int,object{user_id:int,alias:string,score:int,position:int}> */
    public function dailyTop(DailyChallenge $challenge, int $limit = 10, ?User $viewer = null, ?array $userIds = null): Collection
    {
        return $this->dailyQuery($challenge, $viewer, $userIds)
            ->orderByDesc('plays.score')->orderBy('plays.finished_at')->orderBy('plays.id')
            ->limit($limit)
            ->get(['plays.user_id', 'users.alias', 'users.profile_name', 'plays.score'])
            ->values()
            ->map(fn ($row, $i) => (object) [
                'user_id' => (int) $row->user_id,
                'alias' => $row->alias ?? $row->profile_name ?? '—',
                'score' => (int) $row->score,
                'position' => $i + 1,
            ]);
    }

    /** Puesto del usuario en el día, o null si no terminó la partida. */
    public function dailyStanding(DailyChallenge $challenge, User $user, ?array $userIds = null): ?array
    {
        $play = Play::where('daily_challenge_id', $challenge->id)->where('user_id', $user->id)
            ->whereIn('status', self::FINISHED)->first();
        if (! $play) {
            return null;
        }

        $ahead = $this->dailyQuery($challenge, $user, $userIds)
            ->where(fn ($q) => $q->where('plays.score', '>', $play->score)
                ->orWhere(fn ($q) => $q->where('plays.score', $play->score)
                    ->where(fn ($q) => $q->where('plays.finished_at', '<', $play->finished_at)
                        ->orWhere(fn ($q) => $q->where('plays.finished_at', $play->finished_at)->where('plays.id', '<', $play->id)))))
            ->count();

        return [
            'position' => $ahead + 1,
            'players' => $this->dailyQuery($challenge, $user, $userIds)->count(),
            'score' => (int) $play->score,
        ];
    }

    /** Jugadores que terminaron y % que ganó (sin usuarios de test). */
    public function dailyStats(DailyChallenge $challenge): array
    {
        $row = $this->dailyQuery($challenge, null)
            ->selectRaw("COUNT(*) AS players, SUM(plays.status = 'won') AS won")
            ->first();
        $players = (int) $row->players;

        return ['players' => $players, 'win_pct' => $players ? (int) round(100 * $row->won / $players) : 0];
    }

    // --- Semanal ------------------------------------------------------------------------------

    /** Lunes y domingo de la semana del día de juego. @return array{0:string,1:string} */
    public function weekRange(string $day): array
    {
        $d = CarbonImmutable::parse($day);

        return [$d->startOfWeek(CarbonImmutable::MONDAY)->toDateString(), $d->endOfWeek(CarbonImmutable::SUNDAY)->toDateString()];
    }

    /** @return Collection<int,object{user_id:int,alias:string,points:int,plays:int,position:int}> */
    public function weekly(string $day, ?User $viewer = null, ?array $userIds = null): Collection
    {
        [$from, $to] = $this->weekRange($day);

        return DB::table('plays')
            ->join('daily_challenges', 'daily_challenges.id', '=', 'plays.daily_challenge_id')
            ->join('users', 'users.id', '=', 'plays.user_id')
            ->whereBetween('daily_challenges.game_day', [$from, $to])
            ->whereIn('plays.status', self::FINISHED)
            ->tap(fn (Builder $q) => $this->onlyRealUsers($q, $viewer, $userIds))
            ->groupBy('plays.user_id', 'users.alias', 'users.profile_name')
            ->selectRaw('plays.user_id, users.alias, users.profile_name, SUM(plays.score) AS points, COUNT(*) AS plays, MAX(plays.finished_at) AS last_finished')
            ->orderByDesc('points')->orderBy('last_finished')->orderBy('plays.user_id')
            ->get()
            ->values()
            ->map(fn ($row, $i) => (object) [
                'user_id' => (int) $row->user_id,
                'alias' => $row->alias ?? $row->profile_name ?? '—',
                'points' => (int) $row->points,
                'plays' => (int) $row->plays,
                'position' => $i + 1,
            ]);
    }

    /** Puesto semanal del usuario, o null si no sumó partidas esa semana. */
    public function weeklyStanding(string $day, User $user, ?array $userIds = null): ?array
    {
        $all = $this->weekly($day, $user, $userIds);
        $mine = $all->firstWhere('user_id', $user->id);

        return $mine ? ['position' => $mine->position, 'players' => $all->count(), 'points' => $mine->points] : null;
    }

    // --- Ligas --------------------------------------------------------------------------------

    /** Ligas activas del usuario, de más miembros a menos. @return Collection<int,League> */
    public function leaguesOf(User $user, ?int $limit = null): Collection
    {
        return League::query()
            ->where('status', 'active')
            ->whereIn('id', DB::table('league_members')->where('user_id', $user->id)->select('league_id'))
            ->withCount('members')
            ->orderByDesc('members_count')->orderBy('id')
            ->when($limit, fn ($q) => $q->limit($limit))
            ->get();
    }

    /** @return int[] */
    public function memberIds(League $league): array
    {
        return DB::table('league_members')->where('league_id', $league->id)->pluck('user_id')->map(fn ($id) => (int) $id)->all();
    }

    // --- internos -----------------------------------------------------------------------------

    private function dailyQuery(DailyChallenge $challenge, ?User $viewer, ?array $userIds = null): Builder
    {
        return DB::table('plays')
            ->join('users', 'users.id', '=', 'plays.user_id')
            ->where('plays.daily_challenge_id', $challenge->id)
            ->whereIn('plays.status', self::FINISHED)
            ->tap(fn (Builder $q) => $this->onlyRealUsers($q, $viewer, $userIds));
    }

    /** Excluye usuarios de test (salvo el que mira) y, si se pasa, limita a un grupo (miembros de una liga). */
    private function onlyRealUsers(Builder $q, ?User $viewer, ?array $userIds): void
    {
        $q->where(fn ($q) => $q->where('users.is_test', false)
            ->when($viewer, fn ($q) => $q->orWhere('users.id', $viewer->id)));

        if ($userIds !== null) {
            $q->whereIn('plays.user_id', $userIds ?: [0]);
        }
    }
}

<?php

namespace App\Duels;

use App\Models\Duel;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Armar un duelo, aceptarlo, jugar y pedir la revancha, venga de la web o de Telegram. Cada cambio bloquea la fila:
 * dos toques a la vez no se pisan. Devuelven null si no se pudo.
 */
class Duels
{
    /** @var array<string,class-string<DuelGame>> */
    public const GAMES = [
        Tateti::CODE => Tateti::class, MineHunt::CODE => MineHunt::class, FourInLine::CODE => FourInLine::class,
        SecretCode::CODE => SecretCode::class, Reversi::CODE => Reversi::class,
    ];

    /** Los zumbidos: cuántos por turno y cada cuántos segundos. */
    public const BUZZ_MAX = 3;

    public const BUZZ_WAIT = 30;

    /** @param  User|string  $player  la cuenta de Telegram, o la cookie del navegador */
    public function create(User|string $player, string $name, string $game = Tateti::CODE): Duel
    {
        return Duel::create($this->seat(0, $player, $name) + [
            'code' => Duel::newCode(), 'game' => $game, 'status' => 'waiting', 'state' => self::start(self::GAMES[$game], 1),
        ])->refresh();
    }

    public function find(string $code): ?Duel
    {
        return Duel::where('code', strtoupper($code))->first();
    }

    /** Ocupa el lugar libre y arranca: empieza quien aceptó. */
    public function join(Duel $duel, User|string $player, string $name): ?Duel
    {
        return $this->change($duel, fn (Duel $d) => $d->status !== 'waiting' || $d->isTaken(1) || $this->seatOf($d, $player) !== null ? null
            : $this->seat(1, $player, $name) + ['status' => 'playing', 'state' => self::start($d->rules(), 1)]);
    }

    /** Sigue en Telegram con el lugar que ya tenía en el navegador. */
    public function claim(Duel $duel, string $key, User $user, string $name): ?Duel
    {
        return $this->change($duel, function (Duel $d) use ($key, $user, $name) {
            $seat = $d->seatOfKey($key);
            if ($seat === null || ! $d->isTaken($seat) || ! in_array($d->{"p{$seat}_user_id"}, [null, $user->id], true)
                || $d->seatOfUser($user) === Duel::other($seat)) {
                return null;
            }

            return ["p{$seat}_user_id" => $user->id, "p{$seat}_name" => $name];
        });
    }

    public function play(Duel $duel, int $seat, int $cell): ?Duel
    {
        return $this->change($duel, function (Duel $d) use ($seat, $cell) {
            $state = $d->status === 'playing' ? $d->rules()::play($d->state, $seat, $cell) : null;
            if (! $state) {
                return null;
            }
            $state['buzz'] = null; // jugó: los zumbidos arrancan de nuevo
            if (! $d->rules()::isOver($state)) {
                return ['state' => $state];
            }

            $winner = $state['winner'];

            return ['state' => $state, 'status' => 'finished'] + ($winner === null
                ? ['ties' => $d->ties + 1, 'streak_seat' => null, 'streak' => 0]
                : ["p{$winner}_wins" => $d->wins($winner) + 1, 'streak_seat' => $winner, 'streak' => $d->streak_seat === $winner ? $d->streak + 1 : 1]);
        });
    }

    /** Un zumbido para apurar al otro, que es quien tiene que jugar. En state.buzz: from, at y cuántos van en este turno. */
    public function buzz(Duel $duel, int $seat): ?Duel
    {
        return $this->change($duel, function (Duel $d) use ($seat) {
            $sent = $d->state['buzz']['n'] ?? 0;
            if ($d->status !== 'playing' || $d->state['turn'] === $seat || $sent >= self::BUZZ_MAX || $this->buzzWait($d) > 0) {
                return null;
            }

            return ['state' => ['buzz' => ['from' => $seat, 'at' => now()->timestamp, 'n' => $sent + 1]] + $d->state];
        });
    }

    /** Segundos que faltan para poder mandar otro. */
    public function buzzWait(Duel $duel): int
    {
        return max(0, ($duel->state['buzz']['at'] ?? 0) + self::BUZZ_WAIT - now()->timestamp);
    }

    /** La revancha, que puede pedir cualquiera de los dos: empieza quien perdió o, si empataron, quien no había empezado. */
    public function rematch(Duel $duel, int $seat): ?Duel
    {
        return $this->change($duel, fn (Duel $d) => $d->status !== 'finished' ? null : [
            'status' => 'playing',
            'state' => self::start($d->rules(), Duel::other($d->state['winner'] ?? $d->state['first'] ?? 1)),
        ]);
    }

    /** Una tecla del Código secreto en Telegram. No cambia la versión: la página del otro no tiene nada nuevo que mostrar. */
    public function type(Duel $duel, int $seat, int $key): ?Duel
    {
        return $this->change($duel, function (Duel $d) use ($seat, $key) {
            $state = $d->status === 'playing' && $d->rules() === SecretCode::class ? SecretCode::type($d->state, $seat, $key) : null;

            return $state ? ['state' => $state, 'version' => $d->version] : null;
        });
    }

    public function seatOf(Duel $duel, User|string|null $player): ?int
    {
        return $player instanceof User ? $duel->seatOfUser($player) : $duel->seatOfBrowser($player);
    }

    /** Los que se armaron en los últimos días hasta ese inclusive y, si hay $since, desde ese momento. Sin los de esas cuentas. @return array{created:int,games:array<string,int>,accepted:int,rounds:int} */
    public function summary(string $day, int $days = 30, ?CarbonImmutable $since = null, array $without = []): array
    {
        $to = CarbonImmutable::parse($day)->endOfDay();
        $duels = Duel::whereBetween('created_at', [$to->subDays($days - 1)->startOfDay(), $to])
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since));
        foreach ($without ? ['p0_user_id', 'p1_user_id'] : [] as $seat) {
            $duels->where(fn ($q) => $q->whereNull($seat)->orWhereNotIn($seat, $without));
        }
        $games = (clone $duels)->toBase()->groupBy('game')->selectRaw('game, COUNT(*) AS total')->pluck('total', 'game')->map(fn ($n) => (int) $n);
        $row = $duels
            ->selectRaw("COUNT(*) AS created, COALESCE(SUM(status != 'waiting'), 0) AS accepted, COALESCE(SUM(p0_wins + p1_wins + ties), 0) AS rounds")->toBase()->first();

        return ['created' => (int) $row->created, 'games' => $games->sortDesc()->all(), 'accepted' => (int) $row->accepted, 'rounds' => (int) $row->rounds];
    }

    /** @param  Closure(Duel): ?array  $change  lo que cambia, o null para no hacer nada */
    private function change(Duel $duel, Closure $change): ?Duel
    {
        return DB::transaction(function () use ($duel, $change) {
            $locked = Duel::whereKey($duel->id)->lockForUpdate()->first();
            $new = $locked ? $change($locked) : null;
            if ($new === null) {
                return null;
            }
            $locked->update($new + ['version' => $locked->version + 1]);

            return $locked;
        });
    }

    /** @param  class-string<DuelGame>  $rules */
    private static function start(string $rules, int $turn): array
    {
        return $rules::start($turn) + ['first' => $turn];
    }

    private function seat(int $seat, User|string $player, string $name): array
    {
        return ["p{$seat}_name" => $name] + ($player instanceof User
            ? ["p{$seat}_user_id" => $player->id]
            : ["p{$seat}_browser" => hash('sha256', $player)]);
    }
}

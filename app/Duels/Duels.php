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
    public const GAMES = [Tateti::CODE => Tateti::class, MineHunt::CODE => MineHunt::class];

    /** @param  User|string  $player  la cuenta de Telegram, o la cookie del navegador */
    public function create(User|string $player, string $name, string $game = Tateti::CODE): Duel
    {
        return Duel::create($this->seat(0, $player, $name) + [
            'code' => Duel::newCode(), 'game' => $game, 'status' => 'waiting', 'state' => self::GAMES[$game]::start(1),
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
            : $this->seat(1, $player, $name) + ['status' => 'playing', 'state' => $d->rules()::start(1)]);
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
            if (! $d->rules()::isOver($state)) {
                return ['state' => $state];
            }

            $winner = $state['winner'];

            return ['state' => $state, 'status' => 'finished'] + ($winner === null
                ? ['ties' => $d->ties + 1, 'streak_seat' => null, 'streak' => 0]
                : ["p{$winner}_wins" => $d->wins($winner) + 1, 'streak_seat' => $winner, 'streak' => $d->streak_seat === $winner ? $d->streak + 1 : 1]);
        });
    }

    /** La revancha, que puede pedir cualquiera de los dos: empieza quien perdió o, si empataron, quien no había empezado. */
    public function rematch(Duel $duel, int $seat): ?Duel
    {
        return $this->change($duel, fn (Duel $d) => $d->status !== 'finished' ? null : [
            'status' => 'playing',
            'state' => $d->rules()::start($d->state['winner'] === null ? $d->state['turn'] : Duel::other($d->state['winner'])),
        ]);
    }

    public function seatOf(Duel $duel, User|string|null $player): ?int
    {
        return $player instanceof User ? $duel->seatOfUser($player) : $duel->seatOfBrowser($player);
    }

    /** Los últimos días hasta ese inclusive. @return array{created:int,mines:int,accepted:int,rounds:int} */
    public function summary(string $day, int $days = 30): array
    {
        $to = CarbonImmutable::parse($day)->endOfDay();
        $row = Duel::whereBetween('created_at', [$to->subDays($days - 1)->startOfDay(), $to])
            ->selectRaw("COUNT(*) AS created, COALESCE(SUM(game = 'buscaminas'), 0) AS mines, COALESCE(SUM(status != 'waiting'), 0) AS accepted, COALESCE(SUM(p0_wins + p1_wins + ties), 0) AS rounds")->toBase()->first();

        return ['created' => (int) $row->created, 'mines' => (int) $row->mines, 'accepted' => (int) $row->accepted, 'rounds' => (int) $row->rounds];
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

    private function seat(int $seat, User|string $player, string $name): array
    {
        return ["p{$seat}_name" => $name] + ($player instanceof User
            ? ["p{$seat}_user_id" => $player->id]
            : ["p{$seat}_browser" => hash('sha256', $player)]);
    }
}

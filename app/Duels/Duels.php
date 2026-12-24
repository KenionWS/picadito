<?php

namespace App\Duels;

use App\Admin\Sources;
use App\Models\Duel;
use App\Models\Source;
use App\Models\User;
use App\Support\GameClock;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Armar un duelo, aceptarlo, jugar y pedir la revancha, venga de la web o de Telegram. Cada cambio bloquea la fila:
 * dos toques a la vez no se pisan. Devuelven null si no se pudo.
 *
 * Cada uno tiene un duelo por día, al mejor de 3. Le cuenta a quien lo arma, recién cuando alguien lo acepta; aceptar no
 * tiene límite. Lo que quedó por la mitad se puede terminar otro día.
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

    public const BEST_OF = 3;

    public function __construct(private GameClock $clock, private Sources $sources) {}

    /**
     * @param  User|string  $player  la cuenta de Telegram, o la cookie del navegador
     * @param  ?Source  $source  de dónde vino, si está en la web; con cuenta, ya lo sabe
     */
    public function create(User|string $player, string $name, string $game = Tateti::CODE, ?Source $source = null): Duel
    {
        $sourceId = $player instanceof User ? $player->source_id : $source?->id;
        $this->sources->count($sourceId, 'duels');

        return Duel::create($this->seat(0, $player, $name) + [
            'source_id' => $sourceId, 'code' => Duel::newCode(), 'game' => $game, 'status' => 'waiting', 'state' => self::start(self::GAMES[$game], 1),
        ])->refresh();
    }

    public function find(string $code): ?Duel
    {
        return Duel::where('code', strtoupper($code))->first();
    }

    /** Ocupa el lugar libre y arranca: empieza quien aceptó. */
    public function join(Duel $duel, User|string $player, string $name): ?Duel
    {
        $joined = $this->change($duel, fn (Duel $d) => $d->status !== 'waiting' || $d->isTaken(1) || $this->seatOf($d, $player) !== null ? null
            : $this->seat(1, $player, $name) + ['status' => 'playing', 'state' => self::start($d->rules(), 1)] + $this->today(0));
        $joined && $this->sources->count($joined->source_id, 'accepted');

        return $joined;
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
            $series = $d->series();
            $series[$winner ?? 2]++;
            $d->rounds()->create(['day' => $d->day, 'winner_seat' => $winner, 'finished_at' => now()]);

            return ['state' => $state, 'status' => 'finished', 'series' => $series] + ($winner === null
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

    /**
     * La siguiente del mejor de 3 o, desde el otro día, la revancha, que cuenta como el duelo del día de quien la pide.
     * Empieza quien perdió o, si empataron, quien no había empezado.
     */
    public function rematch(Duel $duel, int $seat): ?Duel
    {
        return $this->change($duel, function (Duel $d) use ($seat) {
            $can = $this->canRematch($d, $seat);

            return ! in_array($can, ['next', 'again'], true) ? null : [
                'status' => 'playing',
                'state' => self::start($d->rules(), Duel::other($d->state['winner'] ?? $d->state['first'] ?? 1)),
            ] + ($can === 'again' ? $this->today($seat) : []);
        });
    }

    /** @return 'next'|'again'|'tomorrow'|null si puede seguir el mejor de 3, pedir la revancha o hay que esperar a mañana; null si no terminó */
    public function canRematch(Duel $duel, int $seat): ?string
    {
        return match (true) {
            $duel->status !== 'finished' => null,
            ! $duel->isSeriesOver() => 'next',
            $duel->day === $this->clock->gameDay(),
            $this->spentBy($duel->{"p{$seat}_user_id"}, $duel->{"p{$seat}_browser"}) !== null => 'tomorrow',
            default => 'again',
        };
    }

    /** Su duelo de hoy, si ya lo usó. */
    public function spent(User|string|null $player): ?Duel
    {
        return $player instanceof User ? $this->spentBy($player->id, null) : $this->spentBy(null, $player ? hash('sha256', $player) : null);
    }

    private function spentBy(?int $userId, ?string $browser): ?Duel
    {
        if (! $userId && ! $browser) {
            return null;
        }

        return Duel::where('day', $this->clock->gameDay())->where(function ($q) use ($userId, $browser) {
            foreach ([0, 1] as $seat) {
                $q->orWhere(fn ($q) => $q->where('day_seat', $seat)->where(fn ($q) => $q
                    ->when($userId, fn ($q) => $q->orWhere("p{$seat}_user_id", $userId))
                    ->when($browser, fn ($q) => $q->orWhere("p{$seat}_browser", $browser))));
            }
        })->latest('id')->first();
    }

    /** Arranca el duelo de hoy, y le cuenta a ese lugar. */
    private function today(int $seat): array
    {
        return ['day' => $this->clock->gameDay(), 'day_seat' => $seat, 'series' => [0, 0, 0]];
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
            ->counted($since, $without);
        $games = (clone $duels)->toBase()->groupBy('game')->selectRaw('game, COUNT(*) AS total')->pluck('total', 'game')->map(fn ($n) => (int) $n);
        $row = $duels
            ->selectRaw("COUNT(*) AS created, COALESCE(SUM(status != 'waiting'), 0) AS accepted, COALESCE(SUM(p0_wins + p1_wins + ties), 0) AS rounds")->toBase()->first();

        return ['created' => (int) $row->created, 'games' => $games->sortDesc()->all(), 'accepted' => (int) $row->accepted, 'rounds' => (int) $row->rounds];
    }

    /** Lo mismo, separado por juego y con el más armado primero. @return list<object{game:string,created:int,accepted:int,rounds:int}> */
    public function byGame(string $day, int $days = 30, ?CarbonImmutable $since = null, array $without = []): array
    {
        $to = CarbonImmutable::parse($day)->endOfDay();

        return Duel::whereBetween('created_at', [$to->subDays($days - 1)->startOfDay(), $to])->counted($since, $without)->toBase()
            ->groupBy('game')->selectRaw("game, COUNT(*) AS created, SUM(status != 'waiting') AS accepted, SUM(p0_wins + p1_wins + ties) AS rounds")
            ->orderByDesc('created')->get()->map(fn ($row) => (object) [
                'game' => self::GAMES[$row->game]::NAME, 'created' => (int) $row->created, 'accepted' => (int) $row->accepted, 'rounds' => (int) $row->rounds,
            ])->all();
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

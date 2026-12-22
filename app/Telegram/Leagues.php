<?php

namespace App\Telegram;

use App\Bot\BotReply;
use App\Bot\BotUi;
use App\Bot\LeagueNameValidator;
use App\Bot\OutboundMessage;
use App\Games\Rankings;
use App\Models\League;
use App\Models\User;
use App\Models\UserSession;
use App\Support\BotTexts;
use App\Support\GameClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Ligas privadas, solo en Telegram: se crean, se comparten con un link y cada una tiene su tabla de lunes a domingo,
 * que suma el juego del día (jugado por donde sea) y los extras de Telegram. Una semana cuenta entera aunque
 * alguien haya entrado a la liga por la mitad.
 *
 * Los botones mandan "LIGA <código> [acción] [persona] [SI]".
 */
class Leagues
{
    public const MAX_PER_USER = 5;

    public const MAX_MEMBERS = 50;

    /** Estado de sesión mientras se espera el nombre de la liga nueva. */
    public const NAMING = 'naming_league';

    private const TOP = 15;

    private const SUMMARY_TOP = 5;

    /** Sin los caracteres que se confunden (0/O, 1/I/L). */
    private const CODE_CHARS = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function __construct(
        private Rankings $rankings,
        private BotTexts $texts,
        private GameClock $clock,
        private LeagueNameValidator $names,
    ) {}

    /** El código de "LIGA ABC234", o null si es otra cosa. */
    public static function codeFrom(string $input): ?string
    {
        return preg_match('/^liga ([a-z0-9]{6})$/i', trim($input), $m) ? strtoupper($m[1]) : null;
    }

    public static function button(BotTexts $texts): array
    {
        return ['LIGAS' => $texts->get('btn_leagues')];
    }

    public function find(string $code): ?League
    {
        return League::where('code', $code)->where('status', 'active')->first();
    }

    /** @param  string  $command  ligas, liga o liga_crear, según CommandRouter */
    public function handle(User $user, UserSession $session, string $command, string $input, bool $isButton): BotReply
    {
        if ($command === 'ligas') {
            return $this->mine($user);
        }
        if ($command === 'liga_crear') {
            return preg_match('/^\s*liga\s+crear\s+(.+)$/isu', $input, $m)
                ? $this->create($user, $session, $m[1])
                : $this->askName($user, $session);
        }

        if (! preg_match('/^liga ([a-z0-9]{6})(?: (pasada|invitar|salir|sacar)(?: (\d+))?(?: (si))?)?$/i', trim($input), $m)
            || ! ($league = $this->find(strtoupper($m[1])))) {
            return $this->notice('league_not_found');
        }
        $action = strtolower($m[2] ?? '');

        if (! $this->isMember($league, $user)) {
            // Un botón viejo no vuelve a meter a quien se fue: para entrar hace falta el link o escribir el código.
            return $isButton || $action !== '' ? $this->notice('league_not_member', $league) : $this->join($user, $league);
        }

        $confirmed = ($m[4] ?? '') !== '';

        return match ($action) {
            'pasada' => $this->table($user, $league, lastWeek: true),
            'invitar' => new BotReply([
                OutboundMessage::text($this->texts->get('league_invite_how')),
                $this->invitation($league),
            ], 'liga_invitar'),
            'salir' => $this->leave($user, $league, $confirmed),
            'sacar' => $this->remove($user, $league, (int) ($m[3] ?? 0), $confirmed),
            default => $this->table($user, $league),
        };
    }

    /** LIGAS: las mías, o qué son si todavía no tengo. */
    private function mine(User $user): BotReply
    {
        $leagues = $this->rankings->leaguesOf($user);
        $rows = $this->openButtons($leagues);
        if ($leagues->count() < self::MAX_PER_USER) {
            $rows[] = $this->row('LIGA CREAR', 'btn_league_create');
        }

        return new BotReply([OutboundMessage::board($this->texts->get($leagues->isEmpty() ? 'leagues_empty' : 'leagues_mine'), $rows)], 'ligas');
    }

    private function askName(User $user, UserSession $session): BotReply
    {
        if ($this->rankings->leaguesOf($user)->count() >= self::MAX_PER_USER) {
            return $this->notice('league_limit');
        }
        $session->set(self::NAMING); // si había una partida abierta, se retoma con JUGAR

        return new BotReply([OutboundMessage::board($this->texts->get('league_ask_name'), [$this->row('LIGAS', 'btn_cancel')])], 'liga_crear');
    }

    /** Con el nombre ya escrito. Si no sirve, se sigue esperando otro. */
    public function create(User $user, UserSession $session, string $name): BotReply
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name));
        if ($error = $this->names->error($name)) {
            $session->set(self::NAMING);

            return new BotReply([OutboundMessage::board($this->texts->get($error), [$this->row('LIGAS', 'btn_cancel')])], 'liga_crear');
        }
        $session->set('idle');
        if ($this->rankings->leaguesOf($user)->count() >= self::MAX_PER_USER) {
            return $this->notice('league_limit');
        }

        $league = DB::transaction(function () use ($user, $name) {
            $league = League::create(['name' => $name, 'code' => $this->newCode(), 'owner_user_id' => $user->id, 'status' => 'active']);
            $league->members()->attach($user->id, ['joined_at' => now()]);

            return $league;
        });

        return new BotReply([
            OutboundMessage::text($this->texts->get('league_created', ['league' => $league->name])),
            $this->invitation($league),
            OutboundMessage::board($this->texts->get('league_created_next'), [$this->row("LIGA {$league->code}", 'btn_league_view'), $this->row('JUGAR', 'btn_play')]),
        ], 'liga_crear');
    }

    public function join(User $user, League $league): BotReply
    {
        $error = DB::transaction(function () use ($user, $league) {
            $league = League::whereKey($league->id)->lockForUpdate()->first(); // dos a la vez no pasan el tope

            return match (true) {
                ! $league => 'league_not_found',
                $this->isMember($league, $user) => null,
                DB::table('league_bans')->where('league_id', $league->id)->where('user_id', $user->id)->exists() => 'league_banned',
                $this->rankings->leaguesOf($user)->count() >= self::MAX_PER_USER => 'league_limit',
                $league->members()->count() >= self::MAX_MEMBERS => 'league_full',
                default => $league->members()->attach($user->id, ['joined_at' => now()]),
            };
        });

        return $error
            ? $this->notice($error, $league)
            : $this->table($user, $league)->prepend(OutboundMessage::text($this->texts->get('league_joined', ['league' => $league->name])));
    }

    private function table(User $user, League $league, bool $lastWeek = false): BotReply
    {
        $day = $this->clock->gameDay();
        if ($lastWeek) {
            $day = CarbonImmutable::parse($day)->subWeek()->toDateString();
        }
        [$from, $to] = $this->rankings->weekRange($day);
        $rows = $this->standings($league, $day);
        $played = $rows->contains(fn ($row) => $row->points > 0);

        $buttons = $lastWeek
            ? [$this->row("LIGA {$league->code}", 'btn_league_this_week')]
            : [
                $this->row("LIGA {$league->code} INVITAR", 'btn_league_invite'),
                [...$this->row("LIGA {$league->code} PASADA", 'btn_league_last_week'), ...$this->row("LIGA {$league->code} SALIR", 'btn_league_leave')],
                ...($league->owner_user_id === $user->id && $rows->count() > 1 ? [$this->row("LIGA {$league->code} SACAR", 'btn_league_remove')] : []),
                $this->row('JUGAR', 'btn_play'),
            ];

        $body = $this->texts->get($lastWeek ? 'league_last_week' : 'league_table', [
            'league' => $league->name,
            'from' => CarbonImmutable::parse($from)->format('d/m'),
            'to' => CarbonImmutable::parse($to)->format('d/m'),
            'rows' => $lastWeek && ! $played ? $this->texts->get('league_last_week_empty') : $this->rows($rows, $user, self::TOP),
            'members' => $rows->count(),
        ]);

        return new BotReply([OutboundMessage::board($body, $buttons)], 'liga');
    }

    /** El mensaje para mandar a un grupo, con el botón que lo abre escrito en WhatsApp. */
    private function invitation(League $league): OutboundMessage
    {
        $text = $this->texts->get('league_invite', ['league' => $league->name, 'link' => route('invitation.league', $league->code)]);

        return OutboundMessage::textWithLink($text, $this->texts->get('btn_share_whatsapp'), BotUi::waShareUrl($text));
    }

    private function leave(User $user, League $league, bool $confirmed): BotReply
    {
        if (! $confirmed) {
            return $this->confirm($league, "LIGA {$league->code} SALIR SI", 'btn_league_leave_yes',
                $this->texts->get('league_leave_confirm', ['league' => $league->name]));
        }

        DB::transaction(function () use ($user, $league) {
            $league = League::whereKey($league->id)->lockForUpdate()->first();
            $league?->members()->detach($user->id);
            $next = $league ? DB::table('league_members')->where('league_id', $league->id)->orderBy('joined_at')->orderBy('user_id')->value('user_id') : null;
            if ($league && ! $next) {
                DB::table('league_bans')->where('league_id', $league->id)->delete();
                $league->delete();
            } elseif ($league?->owner_user_id === $user->id) {
                $league->update(['owner_user_id' => $next]); // queda a cargo quien está hace más tiempo
            }
        });

        return $this->notice('league_left', $league);
    }

    /** Solo quien la maneja. Sin persona, muestra a quién puede sacar. */
    private function remove(User $user, League $league, int $memberId, bool $confirmed): BotReply
    {
        $others = $league->members()->where('users.id', '!=', $user->id)->orderBy('alias')->get();
        if ($league->owner_user_id !== $user->id || $others->isEmpty()) {
            return $this->table($user, $league);
        }

        $target = $others->firstWhere('id', $memberId);
        if (! $target) {
            $rows = $others->map(fn (User $u) => [['id' => "LIGA {$league->code} SACAR {$u->id}", 'title' => $u->displayName()]])->all();
            $rows[] = $this->row("LIGA {$league->code}", 'btn_cancel');

            return new BotReply([OutboundMessage::board($this->texts->get('league_remove_who', ['league' => $league->name]), $rows)], 'liga_sacar');
        }
        if (! $confirmed) {
            return $this->confirm($league, "LIGA {$league->code} SACAR {$target->id} SI", 'btn_league_remove_yes',
                $this->texts->get('league_remove_confirm', ['alias' => $target->displayName(), 'league' => $league->name]));
        }

        DB::transaction(function () use ($league, $target) {
            $league->members()->detach($target->id);
            DB::table('league_bans')->insertOrIgnore(['league_id' => $league->id, 'user_id' => $target->id]);
        });

        return $this->table($user, $league)->prepend(OutboundMessage::text($this->texts->get('league_removed', ['alias' => $target->displayName()])));
    }

    /** Cómo va en sus ligas, para cuando termina un juego. @return OutboundMessage[] */
    public function afterGame(User $user): array
    {
        $leagues = $this->rankings->leaguesOf($user);
        if ($leagues->isEmpty()) {
            return [];
        }

        $day = $this->clock->gameDay();
        $parts = [];
        foreach ($leagues as $i => $league) {
            $standings = $this->standings($league, $day);
            $parts[] = $i === 0
                ? $this->texts->get('league_after_game', ['league' => $league->name, 'rows' => $this->rows($standings, $user, self::SUMMARY_TOP)])
                : $this->texts->get('league_after_game_other', [
                    'league' => $league->name,
                    'position' => $standings->firstWhere('user_id', $user->id)->position,
                    'players' => $standings->count(),
                ]);
        }

        return [OutboundMessage::board(implode("\n\n", $parts), $this->openButtons($leagues))];
    }

    /**
     * La tabla de la semana de ese día, con todos los de la liga (quien no jugó, con 0).
     *
     * @return Collection<int,object{user_id:int,alias:string,points:int,position:int}>
     */
    public function standings(League $league, string $day): Collection
    {
        [$from, $to] = $this->rankings->weekRange($day);
        // En una semana que ya pasó no aparece quien entró después.
        $members = $league->members()->get()->filter(
            fn (User $u) => $this->clock->gameDay(CarbonImmutable::parse($u->pivot->joined_at, config('app.timezone'))) <= $to
        );
        $ids = $members->pluck('id')->all();

        $daily = DB::table('plays')->join('daily_challenges', 'daily_challenges.id', '=', 'plays.daily_challenge_id')
            ->whereIn('plays.user_id', $ids)->whereIn('plays.status', Rankings::FINISHED)
            ->whereBetween('daily_challenges.game_day', [$from, $to])
            ->groupBy('plays.user_id')->selectRaw('plays.user_id, SUM(plays.score) AS points')->pluck('points', 'user_id');
        $extras = DB::table('telegram_scores')->whereIn('user_id', $ids)->whereBetween('game_day', [$from, $to])
            ->groupBy('user_id')->selectRaw('user_id, SUM(score) AS points')->pluck('points', 'user_id');

        $rows = collect($members->map(fn (User $u) => (object) [
            'user_id' => $u->id,
            'alias' => $u->displayName(),
            'points' => (int) ($daily[$u->id] ?? 0) + (int) ($extras[$u->id] ?? 0),
        ])->all())->sort(fn ($a, $b) => [$b->points, mb_strtolower($a->alias)] <=> [$a->points, mb_strtolower($b->alias)]);

        return $this->rankings->withPositions($rows, 'points');
    }

    // --- internos -----------------------------------------------------------------------------

    private function isMember(League $league, User $user): bool
    {
        return DB::table('league_members')->where('league_id', $league->id)->where('user_id', $user->id)->exists();
    }

    private function newCode(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= self::CODE_CHARS[random_int(0, strlen(self::CODE_CHARS) - 1)];
            }
        } while (League::where('code', $code)->exists());

        return $code;
    }

    /** El top y, si quedó más abajo, también la persona con su puesto. */
    private function rows(Collection $all, User $user, int $limit): string
    {
        $rows = $all->take($limit);
        $mine = $all->firstWhere('user_id', $user->id);
        if ($mine && ! $rows->contains('user_id', $user->id)) {
            $rows->push($mine);
        }

        return BotUi::rows($this->texts, $rows, 'points', $user);
    }

    private function notice(string $key, ?League $league = null): BotReply
    {
        return new BotReply([OutboundMessage::board($this->texts->get($key, [
            'league' => $league?->name,
            'max' => $key === 'league_full' ? self::MAX_MEMBERS : self::MAX_PER_USER,
        ]), [[...$this->row('LIGAS', 'btn_leagues'), ...$this->row('JUGAR', 'btn_play')]])], $key);
    }

    private function confirm(League $league, string $yes, string $button, string $body): BotReply
    {
        return new BotReply([OutboundMessage::board($body, [$this->row($yes, $button), $this->row("LIGA {$league->code}", 'btn_cancel')])], 'liga_confirmar');
    }

    private function openButtons(Collection $leagues): array
    {
        return $leagues->map(fn (League $l) => [['id' => "LIGA {$l->code}", 'title' => '🏆 '.$l->name]])->all();
    }

    /** Una fila con un solo botón. */
    private function row(string $id, string $titleKey): array
    {
        return [['id' => $id, 'title' => $this->texts->get($titleKey)]];
    }
}

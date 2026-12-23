<?php

namespace App\Telegram;

use App\Bot\BotReply;
use App\Bot\BotUi;
use App\Bot\OutboundMessage;
use App\Duels\Duels;
use App\Duels\FourInLine;
use App\Duels\MineHunt;
use App\Duels\Reversi;
use App\Duels\SecretCode;
use App\Duels\Tateti;
use App\Models\Duel;
use App\Models\User;
use App\Support\BotTexts;
use App\WhatsApp\Sender;

/**
 * Los duelos en Telegram: armar uno (el COMMAND de cada juego; con DUELO se elige), entrar por el link (DUELO <código>), jugar (DUELO <código> <casilla>), la
 * revancha (DUELO <código> OTRA) y el zumbido (DUELO <código> ZUMBIDO). El rival puede estar acá o en la web: sync() le muestra lo que pasó a quien tenga Telegram.
 */
class DuelTable
{
    private const PIECES = ['🔵', '🟠'];

    /** La ficha que se borra con la próxima jugada. */
    private const FADING = ['🔹', '🔸'];

    /** La última que se puso, y las que forman la línea ganadora. */
    private const LAST = ['🔷', '🔶'];

    private const LINE = ['🟦', '🟧'];

    /** Si hace más que esto que no toca, el tablero va en un mensaje nuevo, que suena; si no, se actualiza el que está. */
    private const AWAY_SECONDS = 40;

    /** Ganar tantas seguidas es tenerlo de hijo. También llevarse el duelo del día sin perder ninguna. */
    public const STREAK = 3;

    public function __construct(
        private Duels $duels,
        private BotTexts $texts,
        private Sender $sender,
        private LiveBoard $live,
    ) {}

    /** Pide un duelo nuevo: de qué juego, '' si no dice cuál, o null si no es eso. BUSCAMINAS solo es el extra del día. */
    public static function wanted(string $input): ?string
    {
        return match (1) {
            preg_match('/^(jugar )?ta ?te ?t[ií]$/iu', trim($input)) => Tateti::CODE,
            preg_match('/^((jugar )?minas|(jugar )?buscaminas (1 ?(vs?|contra) ?1|de a dos))$/iu', trim($input)) => MineHunt::CODE,
            preg_match('/^(jugar )?(cuatro|(4|cuatro) en (l[ií]nea|raya)( 1 ?vs? ?1)?)$/iu', trim($input)) => FourInLine::CODE,
            preg_match('/^(jugar )?(c[oó]digo )?secreto$/iu', trim($input)) => SecretCode::CODE,
            preg_match('/^(jugar )?reversi$/iu', trim($input)) => Reversi::CODE,
            preg_match('/^(duelos?|1 ?vs? ?1)$/iu', trim($input)) => '',
            default => null,
        };
    }

    /** Entra a un duelo por el link: el código y, si ya jugaba en el navegador, su clave. */
    public static function invitation(string $input): ?string
    {
        return preg_match('/^DUELO ([A-Z0-9]{8}(?: [a-f0-9]{24})?)$/i', trim($input), $m) ? $m[1] : null;
    }

    /** Un toque en el tablero: no cuenta para el tope de mensajes por minuto. */
    public static function isTap(string $input): bool
    {
        return (bool) preg_match('/^DUELO [A-Z0-9]{8} (\d{1,2}|OTRA|ZUMBIDO)$/', $input);
    }

    public function handle(User $user, string $input): BotReply
    {
        if (self::isTap($input)) {
            [, $code, $action] = explode(' ', $input);

            return $this->tap($user, $code, $action);
        }

        if ($invitation = self::invitation($input)) {
            return $this->enter($user, $invitation);
        }

        if ($spent = $this->duels->spent($user)) {
            return $this->spent($spent, $spent->seatOfUser($user));
        }

        return ($game = self::wanted($input)) ? $this->create($user, $game) : $this->notice('duel_choose');
    }

    /** En WhatsApp no se puede jugar: el link para hacerlo en la web. */
    public function whatsAppText(string $input): string
    {
        return ($game = self::wanted($input)) ? $this->text($game, 'whatsapp', ['link' => route('duels.create', $game)])
            : $this->texts->get('duels_whatsapp', ['link' => route('duels.index')]);
    }

    /** Un texto que cambia según el juego. */
    public function text(string $game, string $key, array $vars = []): string
    {
        return $this->texts->get(Duels::GAMES[$game]::TEXTS.$key, $vars);
    }

    /** Recién eligió su nombre: se lo confirma y después aparece el tablero. */
    public function welcome(User $user, string $invitation): BotReply
    {
        $hello = OutboundMessage::text($this->text($this->invited($invitation)?->game ?? Tateti::CODE, 'alias_ok', ['alias' => $user->alias]));

        return (new BotReply([$hello], 'onboarding_done'))->after(function () use ($user, $invitation) {
            $reply = $this->enter($user, $invitation);
            $this->sender->send($user, $reply->messages, $reply->intent, channel: 'telegram');
        });
    }

    /** Quién reta, para darle la bienvenida a quien entra por el link sin tener cuenta. */
    public function invited(string $invitation): ?Duel
    {
        return $this->duels->find(substr($invitation, 0, 8));
    }

    private function create(User $user, string $game): BotReply
    {
        $duel = $this->duels->create($user, $user->displayName(), $game);
        $link = $duel->url();
        $text = $this->text($game, 'invite', ['name' => $duel->name(0), 'link' => $link]);

        return new BotReply([OutboundMessage::board($this->text($game, 'created')."\n\n".$this->texts->get('duel_best_of'), [
            [['title' => $this->texts->get('btn_challenge_whatsapp'), 'url' => BotUi::waShareUrl($text)]],
            [['title' => $this->texts->get('btn_share_telegram'), 'url' => 'https://t.me/share/url?'.http_build_query([
                'url' => $link, 'text' => $this->text($game, 'invite_telegram')], encoding_type: PHP_QUERY_RFC3986)]],
        ])], 'duel_created');
    }

    /** Ya usó el duelo de hoy: cómo seguirlo o, si terminó, el juego del día. */
    private function spent(Duel $duel, int $seat): BotReply
    {
        $button = match (true) {
            $duel->status === 'playing' => ['id' => "DUELO {$duel->code}", 'title' => $this->texts->get('btn_duel_continue')],
            $this->duels->canRematch($duel, $seat) === 'next' => $this->rematchButton($duel, 'next'),
            default => $this->dailyButton(),
        };

        return new BotReply([OutboundMessage::board($this->texts->get('duel_spent', ['rival' => $duel->name(Duel::other($seat))]), [[$button]])], 'duel_spent');
    }

    private function enter(User $user, string $invitation): BotReply
    {
        [$code, $key] = array_pad(explode(' ', $invitation), 2, null);
        $duel = $this->duels->find($code);
        if (! $duel) {
            return $this->notice('duel_not_found');
        }

        if ($key !== null && ($claimed = $this->duels->claim($duel, $key, $user, $user->displayName()))) {
            $seat = $claimed->seatOfUser($user);
            $claimed->status === 'waiting' ? null : $this->board($claimed, $seat, fresh: true);

            return $claimed->status === 'waiting' ? BotReply::text($this->texts->get('duel_waiting'), 'duel_waiting') : BotReply::none('duel_claimed');
        }
        if (($seat = $duel->seatOfUser($user)) !== null) {
            if ($duel->status === 'waiting') {
                return BotReply::text($this->texts->get('duel_own_link'), 'duel_waiting');
            }
            $this->board($duel, $seat, fresh: true);

            return BotReply::none('duel_board');
        }

        $joined = $this->duels->join($duel, $user, $user->displayName());
        if (! $joined) {
            return $this->notice('duel_full');
        }
        $this->sync($joined, fresh: true);

        return BotReply::none('duel_joined');
    }

    private function tap(User $user, string $code, string $action): BotReply
    {
        $duel = $this->duels->find($code);
        $seat = $duel?->seatOfUser($user);
        if ($seat === null) {
            return BotReply::none('duel_old_button');
        }
        $duel->update(["p{$seat}_tapped_at" => now()]);

        if ($action === 'ZUMBIDO') {
            $buzzed = $this->duels->buzz($duel, $seat);
            $buzzed && $this->buzzed($buzzed);

            return BotReply::none($buzzed ? 'duel_buzz' : 'duel_invalid');
        }

        // En el Código secreto se toca un teclado: hasta que manda el número, solo cambia su tablero.
        if ($duel->rules() === SecretCode::class && $action !== 'OTRA') {
            if ((int) $action !== SecretCode::SEND) {
                $typed = $this->duels->type($duel, $seat, (int) $action);
                $typed && $this->board($typed, $seat, fresh: false);

                return BotReply::none($typed ? 'duel_tap' : 'duel_invalid');
            }
            $draft = $duel->state['turn'] === $seat ? $duel->state['draft'] : '';
            if (strlen($draft) !== SecretCode::DIGITS) {
                return BotReply::none('duel_invalid');
            }
            $action = $draft;
        }

        $changed = $action === 'OTRA' ? $this->duels->rematch($duel, $seat) : $this->duels->play($duel, $seat, (int) $action);
        if ($changed) {
            $this->sync($changed, fresh: $action === 'OTRA');
        } elseif ($action === 'OTRA' && $this->duels->canRematch($duel->refresh(), $seat) === 'tomorrow') {
            return new BotReply([OutboundMessage::board($this->texts->get('duel_rematch_wait'), [[$this->dailyButton()]])], 'duel_rematch_wait');
        }

        return BotReply::none($changed ? 'duel_tap' : 'duel_invalid');
    }

    /** Le muestra cómo quedó a quien esté en Telegram, después de un cambio de cualquiera de los dos. */
    public function sync(Duel $duel, bool $fresh = false): void
    {
        foreach ([0, 1] as $seat) {
            $now = $duel->fresh() ?? $duel; // mientras tanto pudo jugar el otro: el tablero va al día
            $tapped = $now->{"p{$seat}_tapped_at"};
            $away = $now->status === 'playing' && $now->state['turn'] === $seat
                && (! $tapped || $tapped->lt(now()->subSeconds(self::AWAY_SECONDS)));
            $this->board($now, $seat, $fresh || $away);

            if ($duel->status === 'finished' && ($user = $this->reachable($duel, $seat))) {
                $this->sender->send($user, [$this->result($duel, $seat)], 'duel_result', channel: 'telegram');
            }
        }
    }

    /** Un zumbido, venga de donde venga: a quien le toca le llega con su tablero abajo; quien lo mandó ve cuántos van. */
    public function buzzed(Duel $duel): void
    {
        $from = $duel->state['buzz']['from'];
        $to = Duel::other($from);
        if ($user = $this->reachable($duel, $to)) {
            $this->sender->send($user, [OutboundMessage::animation(asset('animaciones/zumbido.mp4'),
                $this->texts->get('duel_buzz', ['name' => $duel->name($from)]))], 'duel_buzz', channel: 'telegram');
        }
        $this->board($duel, $to, fresh: true);
        $this->board($duel->fresh() ?? $duel, $from, fresh: false);
    }

    /** Actualiza su tablero o, con $fresh, lo manda de nuevo abajo de todo y borra el anterior. */
    private function board(Duel $duel, int $seat, bool $fresh): void
    {
        $user = $this->reachable($duel, $seat);
        if (! $user) {
            return;
        }
        $old = $duel->{"p{$seat}_message_id"};
        $board = $this->message($duel, $seat);
        if ($old && ! $fresh) {
            $this->live->edit($user, $old, $board);

            return;
        }

        [$sent] = $this->sender->send($user, [$board], 'duel_board', channel: 'telegram');
        if ($sent->delivery_status !== 'failed' && $sent->wa_message_id) {
            Duel::whereKey($duel->id)->update(["p{$seat}_message_id" => LiveBoard::messageId($sent)]);
            $old && $this->live->delete($user, $old);
        }
    }

    private function message(Duel $duel, int $seat): OutboundMessage
    {
        $state = $duel->state;
        $rival = Duel::other($seat);
        $status = match (true) {
            $duel->status === 'finished' => $this->texts->get(match ($state['winner']) {
                $seat => 'duel_you_won', $rival => 'duel_you_lost', default => 'duel_tied',
            }),
            $state['turn'] === $seat => $this->text($duel->game, $this->turnText($duel, $seat),
                ['piece' => self::PIECES[$seat], 'fading' => self::FADING[$seat], 'rival' => $duel->name($rival)]),
            ($state['passed'] ?? null) === $seat => $this->text($duel->game, 'passed', ['name' => $duel->name($rival)]),
            default => $this->texts->get('duel_their_turn', ['name' => $duel->name($rival)]),
        };
        $series = $duel->series();
        $waiting = $duel->status === 'playing' && $state['turn'] === $rival;
        $buzzes = $state['buzz']['n'] ?? 0;
        if ($waiting && $buzzes) {
            $status .= "\n".$this->texts->get('duel_buzz_sent', ['sent' => $buzzes, 'max' => Duels::BUZZ_MAX]);
        }
        $buzz = $waiting && $buzzes < Duels::BUZZ_MAX ? [[['id' => "DUELO {$duel->code} ZUMBIDO", 'title' => $this->texts->get('btn_buzz')]]] : [];
        $body = $this->text($duel->game, 'board', [
            'found' => count($state['marks'][$seat]), 'rival_found' => count($state['marks'][$rival]), 'to_win' => MineHunt::TO_WIN,
            'name' => $duel->name($seat), 'wins' => $series[$seat], 'piece' => self::PIECES[$seat],
            'rival' => $duel->name($rival), 'rival_wins' => $series[$rival], 'rival_piece' => self::PIECES[$rival],
            'status' => $status, 'numbers' => $duel->rules() === SecretCode::class ? $this->numbers($duel, $seat) : '',
        ]);
        if ($duel->rules() === SecretCode::class) {
            return OutboundMessage::board(preg_replace('/\n{3,}/', "\n\n", $body), $duel->status === 'playing' && $state['turn'] === $seat ? $this->keypad($duel) : $buzz);
        }

        $cells = match ($duel->rules()) {
            MineHunt::class => $this->mines($state),
            FourInLine::class => $this->pieces($state, FourInLine::CELLS),
            Reversi::class => $this->pieces($state, Reversi::CELLS, $duel->status === 'playing' && $state['turn'] === $seat ? Reversi::moves($state, $seat) : []),
            default => $this->pieces($state, Tateti::CELLS),
        };
        $buttons = array_map(fn (int $cell, string $title) => $this->key($duel, $cell, $title), array_keys($cells), $cells);

        return OutboundMessage::board($body, [...array_chunk($buttons, $duel->rules()::SIZE), ...$buzz]);
    }

    /** Qué se le dice a quien le toca: cómo termina la clave del texto. */
    private function turnText(Duel $duel, int $seat): string
    {
        $state = $duel->state;

        return match (true) {
            $duel->rules() === Tateti::class && Tateti::fading($state) !== null => 'your_turn_fading',
            $duel->rules() === SecretCode::class && $state['secrets'][$seat] === null => 'hide',
            $duel->rules() === SecretCode::class && SecretCode::isLastChance($state) => 'last_chance',
            $duel->rules() === Reversi::class && $state['passed'] !== null => 'again',
            default => 'your_turn',
        };
    }

    private function key(Duel $duel, int $cell, string $title): array
    {
        return ['id' => "DUELO {$duel->code} $cell", 'title' => $title];
    }

    /** El teclado del Código secreto. ✅ aparece con las cuatro cifras puestas. */
    private function keypad(Duel $duel): array
    {
        $digit = fn (int $n) => $this->key($duel, $n, (string) $n);
        $draft = $duel->state['draft'];

        return array_values(array_filter([
            array_map($digit, [1, 2, 3, 4, 5]),
            array_map($digit, [6, 7, 8, 9, 0]),
            [
                ...($draft !== '' ? [$this->key($duel, SecretCode::ERASE, $this->texts->get('btn_erase'))] : []),
                ...(strlen($draft) === SecretCode::DIGITS ? [$this->key($duel, SecretCode::SEND, $this->texts->get('btn_send_code'))] : []),
            ],
        ]));
    }

    /** Lo que ve cada uno en el Código secreto: su número, los intentos de los dos y lo que está marcando. */
    private function numbers(Duel $duel, int $seat): string
    {
        $state = $duel->state;
        $rival = Duel::other($seat);
        $tries = fn (int $who) => implode("\n", array_map(fn ($try) => $try[0].'  '.$try[1], SecretCode::tries($state, $who)));

        return implode("\n\n", array_filter([
            $state['secrets'][$seat] !== null ? $this->text($duel->game, 'mine', ['secret' => $state['secrets'][$seat]]) : null,
            SecretCode::isOver($state) ? $this->text($duel->game, 'theirs', ['rival' => $duel->name($rival), 'secret' => $state['secrets'][$rival]]) : null,
            $state['marks'][$rival] ? $this->text($duel->game, 'their_tries', ['rival' => $duel->name($rival), 'tries' => $tries($rival)]) : null,
            $state['marks'][$seat] ? $this->text($duel->game, 'your_tries', ['tries' => $tries($seat)]) : null,
            ! SecretCode::isOver($state) && $state['turn'] === $seat ? '👉 '.implode(' ', str_split(str_pad($state['draft'], SecretCode::DIGITS, '_'))) : null,
        ]));
    }

    /**
     * Lo que muestra cada casilla en los juegos de fichas.
     *
     * @param  int[]  $moves  dónde puede jugar, si no es en cualquiera libre
     * @return string[]
     */
    private function pieces(array $state, int $size, array $moves = []): array
    {
        $fading = $size === Tateti::CELLS ? Tateti::fading($state) : null;
        $cells = array_replace(array_fill(0, $size, '▫️'), array_fill_keys($moves, '➕'));
        foreach ($state['marks'] as $owner => $marks) {
            foreach ($marks as $cell) {
                $cells[$cell] = (match (true) {
                    $cell === $fading => self::FADING,
                    $size !== Tateti::CELLS && in_array($cell, $state['line'] ?? [], true) => self::LINE,
                    $cell === ($state['last'] ?? null) => self::LAST,
                    default => self::PIECES,
                })[$owner];
            }
        }

        return $cells;
    }

    /** @return string[] y del buscaminas */
    private function mines(array $state): array
    {
        return array_map(fn (?int $cell) => match ($cell) {
            null => '⬜',
            0 => '·',
            -1 => self::PIECES[0],
            -2 => self::PIECES[1],
            MineHunt::LEFT => '💣',
            default => (string) $cell,
        }, MineHunt::cells($state));
    }

    /** La cargada: la animación, cómo van, la revancha y el botón para contarlo por WhatsApp. */
    private function result(Duel $duel, int $seat): OutboundMessage
    {
        [$animation, $text] = $this->outcome($duel);
        $can = $this->duels->canRematch($duel, $seat);
        $more = match ($can) {
            'next' => "\n\n".$this->texts->get('duel_series_on'),
            'tomorrow' => "\n".$this->texts->get('duel_series_tomorrow'),
            default => '',
        };

        return OutboundMessage::animation(asset("animaciones/$animation.mp4"), $text.$more, $this->texts->get('btn_share_whatsapp'),
            $this->shareUrl($duel, $text), [$this->rematchButton($duel, $can), ...($can === 'tomorrow' ? [$this->dailyButton()] : [])]);
    }

    /** El de "mañana" sirve desde el otro día. */
    private function rematchButton(Duel $duel, ?string $can): array
    {
        return ['id' => "DUELO {$duel->code} OTRA", 'title' => $this->texts->get(match ($can) {
            'next' => 'btn_duel_next', 'tomorrow' => 'btn_rematch_tomorrow', default => 'btn_rematch',
        })];
    }

    private function dailyButton(): array
    {
        return ['id' => 'JUGAR', 'title' => $this->texts->get('btn_daily')];
    }

    /** Para contar el resultado por WhatsApp, con el link para armar otro duelo. */
    public function shareUrl(Duel $duel, string $text): string
    {
        return BotUi::waShareUrl($text."\n\n👉 ".route('duels.create', $duel->game));
    }

    /** @return array{0:string,1:string} la animación y el texto, también para la web */
    public function outcome(Duel $duel): array
    {
        $winner = $duel->state['winner'];
        $first = $winner ?? 0;
        $series = $duel->series();
        $over = $duel->isSeriesOver();
        $sweep = $over && $duel->streak > 1 && $series[Duel::other($first)] === 0;
        $streak = $winner !== null && ($sweep || $duel->streak >= self::STREAK);
        $best = $duel->seriesWinner();
        $end = match (true) {
            ! $over => '',
            $best === null => "\n\n".$this->texts->get('duel_series_tied', ['wins' => $series[0], 'losses' => $series[1]]),
            default => "\n\n".$this->texts->get('duel_series_won', ['winner' => $duel->name($best), 'wins' => $series[$best], 'losses' => $series[Duel::other($best)]]),
        };

        return [$winner === null ? 'empate' : ($streak ? 'hijo' : 'gano'),
            $this->text($duel->game, $winner === null ? 'result_tie' : ($streak ? 'result_streak' : 'result'), [
                'winner' => $duel->name($first), 'loser' => $duel->name(Duel::other($first)),
                'wins' => $duel->wins($first), 'losses' => $duel->wins(Duel::other($first)), 'streak' => $duel->streak,
            ]).$end];
    }

    private function reachable(Duel $duel, int $seat): ?User
    {
        $user = $duel->user($seat);

        return $user && $user->telegram_id && ! $user->telegram_blocked && ! $user->bot_paused && $user->status === 'active' ? $user : null;
    }

    /** El que abre la lista de duelos. */
    public static function duelButton(BotTexts $texts): array
    {
        return ['DUELO' => $texts->get('btn_duel')];
    }

    /** El mismo, como fila aparte de un mensaje con botones: se ve solo en Telegram. */
    public static function duelRow(BotTexts $texts): array
    {
        return [['id' => 'DUELO', 'title' => $texts->get('btn_duel')]];
    }

    /** Un botón por juego, para armar un duelo. */
    public static function buttons(BotTexts $texts): array
    {
        return array_values(array_map(fn ($rules) => ['id' => $rules::COMMAND, 'title' => $texts->get('btn_'.strtolower($rules::COMMAND))], Duels::GAMES));
    }

    private function notice(string $key): BotReply
    {
        return new BotReply([OutboundMessage::board($this->texts->get($key), array_chunk(self::buttons($this->texts), 2))], $key);
    }
}

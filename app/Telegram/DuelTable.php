<?php

namespace App\Telegram;

use App\Bot\BotReply;
use App\Bot\BotUi;
use App\Bot\OutboundMessage;
use App\Duels\Duels;
use App\Duels\MineHunt;
use App\Duels\Tateti;
use App\Models\Duel;
use App\Models\User;
use App\Support\BotTexts;
use App\WhatsApp\Sender;

/**
 * Los duelos en Telegram: armar uno (TATETI o MINAS; con DUELO se elige), entrar por el link (DUELO <código>), jugar (DUELO <código> <casilla>) y la
 * revancha (DUELO <código> OTRA). El rival puede estar acá o en la web: sync() le muestra lo que pasó a quien tenga Telegram.
 */
class DuelTable
{
    private const PIECES = ['🔵', '🟠'];

    /** La ficha que se borra con la próxima jugada. */
    private const FADING = ['🔹', '🔸'];

    /** Si hace más que esto que no toca, el tablero va en un mensaje nuevo, que suena; si no, se actualiza el que está. */
    private const AWAY_SECONDS = 40;

    /** Ganar tantas seguidas es tenerlo de hijo. */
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
        return (bool) preg_match('/^DUELO [A-Z0-9]{8} (\d{1,2}|OTRA)$/', $input);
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

        return ($game = self::wanted($input)) ? $this->create($user, $game) : $this->notice('duel_choose');
    }

    /** En WhatsApp no se puede jugar: el link para hacerlo en la web. */
    public function whatsAppText(string $input): string
    {
        $games = ($game = self::wanted($input)) ? [$game] : array_keys(Duels::GAMES);

        return implode("\n\n", array_map(fn ($g) => $this->text($g, 'whatsapp', ['link' => route('duels.create', $g)]), $games));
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

        return new BotReply([OutboundMessage::board($this->text($game, 'created'), [
            [['title' => $this->texts->get('btn_challenge_whatsapp'), 'url' => BotUi::waShareUrl($text)]],
            [['title' => $this->texts->get('btn_share_telegram'), 'url' => 'https://t.me/share/url?'.http_build_query([
                'url' => $link, 'text' => $this->text($game, 'invite_telegram')], encoding_type: PHP_QUERY_RFC3986)]],
        ])], 'duel_created');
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

        $changed = $action === 'OTRA' ? $this->duels->rematch($duel, $seat) : $this->duels->play($duel, $seat, (int) $action);
        if ($changed) {
            $this->sync($changed, fresh: $action === 'OTRA');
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
                $this->sender->send($user, [$this->result($duel)], 'duel_result', channel: 'telegram');
            }
        }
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
            $state['turn'] === $seat => $this->text($duel->game, $duel->game === Tateti::CODE && Tateti::fading($state) !== null ? 'your_turn_fading' : 'your_turn',
                ['piece' => self::PIECES[$seat], 'fading' => self::FADING[$seat]]),
            default => $this->texts->get('duel_their_turn', ['name' => $duel->name($rival)]),
        };
        $body = $this->text($duel->game, 'board', [
            'found' => count($state['marks'][$seat]), 'rival_found' => count($state['marks'][$rival]), 'to_win' => MineHunt::TO_WIN,
            'name' => $duel->name($seat), 'wins' => $duel->wins($seat), 'piece' => self::PIECES[$seat],
            'rival' => $duel->name($rival), 'rival_wins' => $duel->wins($rival), 'rival_piece' => self::PIECES[$rival],
            'status' => $status,
        ]);

        $buttons = array_map(fn (int $cell, string $title) => ['id' => "DUELO {$duel->code} $cell", 'title' => $title],
            range(0, $duel->rules()::CELLS - 1), $duel->game === MineHunt::CODE ? $this->mines($state) : $this->pieces($state));

        return OutboundMessage::board($body, array_chunk($buttons, $duel->rules()::SIZE));
    }

    /** @return string[] lo que muestra cada casilla del tateti */
    private function pieces(array $state): array
    {
        $fading = Tateti::fading($state);
        $cells = array_fill(0, Tateti::CELLS, '▫️');
        foreach ($state['marks'] as $owner => $marks) {
            foreach ($marks as $cell) {
                $cells[$cell] = $cell === $fading ? self::FADING[$owner] : self::PIECES[$owner];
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
    private function result(Duel $duel): OutboundMessage
    {
        [$animation, $text] = $this->outcome($duel);

        return OutboundMessage::animation(asset("animaciones/$animation.mp4"), $text, $this->texts->get('btn_share_whatsapp'),
            $this->shareUrl($duel, $text), [['id' => "DUELO {$duel->code} OTRA", 'title' => $this->texts->get('btn_rematch')]]);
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
        $streak = $winner !== null && $duel->streak >= self::STREAK;

        return [$winner === null ? 'empate' : ($streak ? 'hijo' : 'gano'),
            $this->text($duel->game, $winner === null ? 'result_tie' : ($streak ? 'result_streak' : 'result'), [
                'winner' => $duel->name($first), 'loser' => $duel->name(Duel::other($first)),
                'wins' => $duel->wins($first), 'losses' => $duel->wins(Duel::other($first)), 'streak' => $duel->streak,
            ])];
    }

    private function reachable(Duel $duel, int $seat): ?User
    {
        $user = $duel->user($seat);

        return $user && $user->telegram_id && ! $user->telegram_blocked && ! $user->bot_paused && $user->status === 'active' ? $user : null;
    }

    /** Un botón por juego, para armar un duelo. */
    public static function buttons(BotTexts $texts): array
    {
        return array_values(array_map(fn ($rules) => ['id' => $rules::COMMAND, 'title' => $texts->get('btn_'.strtolower($rules::COMMAND))], Duels::GAMES));
    }

    private function notice(string $key): BotReply
    {
        return new BotReply([OutboundMessage::board($this->texts->get($key), [self::buttons($this->texts)])], $key);
    }
}

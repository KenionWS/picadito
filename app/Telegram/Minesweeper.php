<?php

namespace App\Telegram;

use App\Bot\BotReply;
use App\Bot\OutboundMessage;
use App\Models\MinesGame;
use App\Models\MinesPlay;
use App\Models\User;
use App\Support\BotTexts;
use App\Support\GameClock;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Sleep;

/**
 * Buscaminas: un tablero de botones que se actualiza en el mismo mensaje. Es un extra de Telegram (en WhatsApp no
 * entran tantos botones ni se puede cambiar un mensaje). Una partida por día; suma al ranking de Telegram.
 *
 * Los botones mandan MINA <juego> <casilla>, y MINA <juego> MODO para cambiar entre abrir y marcar.
 */
class Minesweeper
{
    private const WIN_SCORE = 100;

    /** Lo máximo que se lleva quien toca una mina, según cuánto había abierto. */
    private const MAX_LOST_SCORE = 60;

    public function __construct(
        private DailyExtra $extra,
        private BotTexts $texts,
        private GameClock $clock,
        private TelegramClient $telegram,
        private TelegramRanking $ranking,
    ) {}

    public static function matches(string $input): bool
    {
        return (bool) preg_match('/^((jugar )?buscaminas|mina \d+ \w+)$/i', trim($input));
    }

    /** Un toque en el tablero. Son muchos por partida: no cuentan para el tope de mensajes por minuto. */
    public static function isTap(string $input): bool
    {
        return (bool) preg_match('/^MINA \d+ (\d+|MODO)$/', $input);
    }

    public function handle(User $user, string $input): BotReply
    {
        if (self::isTap($input)) {
            [, $gameId, $target] = explode(' ', $input);
            $play = MinesPlay::where('user_id', $user->id)->where('mines_game_id', (int) $gameId)->first();

            return $play?->status === 'playing' ? $this->tap($play, $target) : BotReply::none('mines_old_button');
        }

        $game = $this->extra->today();
        if (! $game instanceof MinesGame) {
            $button = $this->extra->button($user);
            $text = $this->texts->get('mines_none');

            return new BotReply([$button ? OutboundMessage::buttons($text, $button) : OutboundMessage::text($text)], 'mines_none');
        }

        $play = $game->plays()->where('user_id', $user->id)->first();
        if ($play && $play->status !== 'playing') {
            return BotReply::text($this->texts->get('mines_played', ['score' => $play->score]), 'mines_played');
        }
        try {
            $play ??= MinesPlay::create(['mines_game_id' => $game->id, 'user_id' => $user->id, 'status' => 'playing',
                'opened' => $game->board()->startOpen(), 'flags' => [], 'flag_mode' => false]);
        } catch (UniqueConstraintViolationException) {
            return BotReply::none('mines_board');
        }

        // Si ya tenía el tablero, va de nuevo abajo de todo y se borra el anterior.
        return new BotReply([$this->message($play)], 'mines_board', afterSend: function (array $sent) use ($play) {
            if ($sent[0]->delivery_status === 'failed') {
                return;
            }
            $old = $play->board_message_id;
            $play->update(['board_message_id' => (int) substr((string) strrchr((string) $sent[0]->wa_message_id, '.'), 1)]);
            if ($old) {
                $this->call('deleteMessage', ['chat_id' => $play->user->telegram_id, 'message_id' => $old]);
            }
        });
    }

    private function tap(MinesPlay $play, string $target): BotReply
    {
        $board = $play->game->board();

        if ($target === 'MODO') {
            $play->update(['flag_mode' => ! $play->flag_mode]);
            $this->refresh($play);

            return BotReply::none('mines_tap');
        }

        $cell = (int) $target;
        $flagged = in_array($cell, $play->flags, true);
        if ($cell >= MinesBoard::SIZE ** 2 || in_array($cell, $play->opened, true) || ($flagged && ! $play->flag_mode)) {
            return BotReply::none('mines_tap'); // una con bandera no se abre: primero hay que sacarla
        }

        if ($play->flag_mode) {
            $play->update(['flags' => $flagged ? array_values(array_diff($play->flags, [$cell])) : [...$play->flags, $cell]]);
            $this->refresh($play);

            return BotReply::none('mines_tap');
        }

        if ($board->isMine($cell)) {
            return $this->finish($play, 'lost', $cell);
        }

        $opened = $board->open($play->opened, $cell);
        $play->update(['opened' => $opened, 'flags' => array_values(array_diff($play->flags, $opened))]);
        if (count($opened) === MinesBoard::safeCells()) {
            return $this->finish($play, 'won');
        }
        $this->refresh($play);

        return BotReply::none('mines_tap');
    }

    private function finish(MinesPlay $play, string $status, ?int $hit = null): BotReply
    {
        $free = count($play->game->board()->startOpen());
        $opened = count($play->opened) - $free;
        $total = MinesBoard::safeCells() - $free;
        $score = $status === 'won' ? self::WIN_SCORE : intdiv(self::MAX_LOST_SCORE * $opened, $total);
        $play->update(['status' => $status, 'score' => $score, 'finished_at' => now()]);

        $day = $play->game->game_day->toDateString();
        $this->ranking->record($play->user, 'mines', $day, $score);
        $this->refresh($play, $hit);

        $body = $this->texts->get($status === 'won' ? 'mines_won' : 'mines_lost', ['score' => $score, 'opened' => $opened, 'total' => $total]);
        if ($day === $this->clock->gameDay()) {
            $body .= "\n\n".$this->ranking->finishedText($play->user);
        }

        return new BotReply([OutboundMessage::buttons($body, TelegramRanking::button($this->texts))], 'mines_finished');
    }

    /** El tablero. Al terminar muestra dónde estaban las minas. */
    private function message(MinesPlay $play, ?int $hit = null): OutboundMessage
    {
        $board = $play->game->board();
        $done = $play->status !== 'playing';
        $rows = [];
        for ($cell = 0; $cell < MinesBoard::SIZE ** 2; $cell++) {
            $rows[intdiv($cell, MinesBoard::SIZE)][] = [
                'id' => "MINA {$play->mines_game_id} $cell",
                'title' => match (true) {
                    $cell === $hit => '💥',
                    in_array($cell, $play->opened, true) => (string) ($board->number($cell) ?: '·'),
                    $done && $board->isMine($cell) => '💣',
                    in_array($cell, $play->flags, true) => $done ? '❌' : '🚩',
                    default => '⬜',
                },
            ];
        }
        if (! $done) {
            $rows[] = [['id' => "MINA {$play->mines_game_id} MODO", 'title' => $this->texts->get($play->flag_mode ? 'mines_mode_flag' : 'mines_mode_open')]];
        }

        return OutboundMessage::board($this->texts->get($done ? 'mines_board_done' : 'mines_board', [
            'mines' => MinesBoard::MINES, 'flags' => count($play->flags),
        ]), $rows);
    }

    private function refresh(MinesPlay $play, ?int $hit = null): void
    {
        if (! $play->board_message_id || $play->user->telegram_id === null) {
            return;
        }
        $payload = TelegramFormat::payload($this->message($play, $hit), (string) $play->user->telegram_id);
        unset($payload['method']);
        $this->call('editMessageText', $payload + ['message_id' => $play->board_message_id]);
    }

    /** La partida ya quedó guardada: si Telegram falla, el próximo toque (o /buscaminas) muestra el tablero al día. */
    private function call(string $method, array $params): void
    {
        for ($try = 1; $try <= 2; $try++) {
            try {
                $this->telegram->call($method, $params);

                return;
            } catch (TelegramException $e) {
                if ($try === 1 && ($e->details['code'] ?? null) === 429) {
                    Sleep::for(1)->second(); // tocó muy rápido

                    continue;
                }
                if (! str_contains($e->details['description'] ?? '', 'not modified')) {
                    report($e);
                }

                return;
            }
        }
    }
}

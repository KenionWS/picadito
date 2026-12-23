<?php

namespace App\Telegram;

use App\Bot\BotReply;
use App\Bot\OutboundMessage;
use App\Models\PathGame;
use App\Models\PathPlay;
use App\Models\User;
use App\Support\BotTexts;
use App\Support\GameClock;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * El caminito: unir los números en orden con un solo camino que pase por todas las casillas.
 * Es un extra de Telegram. Una partida por día; suma al ranking de Telegram.
 *
 * Los botones mandan PASO <juego> <casilla>, y PASO <juego> REINICIAR para volver al 1. Tocar una casilla por la que ya
 * pasó vuelve hasta ahí, y es lo único que resta: un toque que no se puede no cuesta nada.
 */
class LittlePath
{
    private const PENALTY_PER_BACK = 5;

    /** Siempre se puede terminar: por más que corrija, algo suma. */
    private const MIN_SCORE = 40;

    public function __construct(
        private DailyExtra $extra,
        private BotTexts $texts,
        private GameClock $clock,
        private LiveBoard $live,
        private TelegramRanking $ranking,
    ) {}

    public static function matches(string $input): bool
    {
        return (bool) preg_match('/^((jugar )?(el )?caminito|paso \d+ \w+)$/iu', trim($input));
    }

    /** Un toque en el tablero. Son muchos por partida: no cuentan para el tope de mensajes por minuto. */
    public static function isTap(string $input): bool
    {
        return (bool) preg_match('/^PASO \d+ (\d+|REINICIAR)$/', $input);
    }

    public function handle(User $user, string $input): BotReply
    {
        if (self::isTap($input)) {
            [, $gameId, $target] = explode(' ', $input);
            $play = PathPlay::where('user_id', $user->id)->where('path_game_id', (int) $gameId)->first();

            return $play?->status === 'playing' ? $this->tap($play, $target) : BotReply::none('path_old_button');
        }

        $game = $this->extra->today();
        if (! $game instanceof PathGame) {
            return $this->extra->notToday($user, 'path');
        }

        $play = $game->plays()->where('user_id', $user->id)->first();
        if ($play?->status === 'won') {
            return new BotReply([OutboundMessage::buttons($this->texts->get('path_played', ['score' => $play->score]), DuelTable::duelButton($this->texts))], 'path_played');
        }
        try {
            $play ??= PathPlay::create(['path_game_id' => $game->id, 'user_id' => $user->id, 'status' => 'playing',
                'path' => [$game->numbers[0]], 'backs' => 0]);
        } catch (UniqueConstraintViolationException) {
            return BotReply::none('path_board');
        }

        return $this->live->reply($play, $this->message($play), 'path_board');
    }

    private function tap(PathPlay $play, string $target): BotReply
    {
        $numbers = $play->game->numbers;
        $cell = $target === 'REINICIAR' ? $numbers[0] : (int) $target;
        if ($cell >= PathBoard::CELLS) {
            return BotReply::none('path_tap');
        }

        $path = PathBoard::touch($numbers, $play->path, $cell);
        if (is_string($path)) {
            $this->live->refresh($play, $this->message($play, $this->texts->get('path_bad_'.$path, ['next' => $this->next($play)])));

            return BotReply::none('path_tap');
        }
        if (count($path) === count($play->path)) {
            return BotReply::none('path_tap'); // tocó donde ya está
        }

        $play->update(['path' => $path, 'backs' => $play->backs + (count($path) < count($play->path) ? 1 : 0)]);
        if (PathBoard::isSolved($numbers, $path)) {
            return $this->finish($play);
        }
        $this->live->refresh($play, $this->message($play, end($path) === end($numbers) ? $this->texts->get('path_early_end') : null));

        return BotReply::none('path_tap');
    }

    /** El próximo número al que tiene que llegar. */
    private function next(PathPlay $play): int
    {
        $numbers = $play->game->numbers;

        return min(count($numbers), count(array_intersect($numbers, $play->path)) + 1);
    }

    private function finish(PathPlay $play): BotReply
    {
        $score = max(self::MIN_SCORE, 100 - self::PENALTY_PER_BACK * $play->backs);
        $play->update(['status' => 'won', 'score' => $score, 'finished_at' => now()]);

        $day = $play->game->game_day->toDateString();
        $this->ranking->record($play->user, 'path', $day, $score);
        $this->live->refresh($play, $this->message($play));

        $body = $this->texts->get($play->backs === 0 ? 'path_won_perfect' : 'path_won', ['score' => $score, 'backs' => $play->backs]);
        if ($day === $this->clock->gameDay()) {
            $body .= "\n\n".$this->ranking->finishedText($play->user);
        }

        return new BotReply([OutboundMessage::buttons($body, TelegramRanking::finishedButtons($this->texts))], 'path_finished');
    }

    /** @param  string|null  $hint  por qué no se pudo el último toque; si no hay, a qué número va */
    private function message(PathPlay $play, ?string $hint = null): OutboundMessage
    {
        $done = $play->status !== 'playing';
        $rows = [];
        foreach (PathBoard::draw($play->game->numbers, $play->path) as $cell => $title) {
            $rows[intdiv($cell, PathBoard::SIZE)][] = ['id' => "PASO {$play->path_game_id} $cell", 'title' => $title];
        }
        if (! $done) {
            $rows[] = [['id' => "PASO {$play->path_game_id} REINICIAR", 'title' => $this->texts->get('path_restart')]];
        }

        return OutboundMessage::board($this->texts->get($done ? 'path_board_done' : 'path_board', [
            'last' => count($play->game->numbers),
            'penalty' => self::PENALTY_PER_BACK,
            'left' => PathBoard::CELLS - count($play->path),
            'backs' => $play->backs,
            'hint' => $hint ?? $this->texts->get('path_next', ['next' => $this->next($play)]),
        ]), $rows);
    }
}

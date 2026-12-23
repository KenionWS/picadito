<?php

namespace App\Telegram;

use App\Bot\BotReply;
use App\Bot\OutboundMessage;
use App\Models\TubesGame;
use App\Models\TubesPlay;
use App\Models\User;
use App\Support\BotTexts;
use App\Support\GameClock;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Tubos de colores: se toca un tubo y después otro para pasar las bolitas, hasta que cada uno quede de un solo color.
 * Es un extra de Telegram. Una partida por día; suma al ranking de Telegram.
 *
 * Los botones mandan TUBO <juego> <tubo>, TUBO <juego> DESHACER y TUBO <juego> REINICIAR. Deshacer no cuesta puntos,
 * pero el movimiento ya hecho sigue contando: así nadie queda trabado.
 */
class ColorTubes
{
    private const PENALTY_PER_MOVE = 3;

    /** Siempre se puede terminar: por más movimientos que use, algo suma. */
    private const MIN_SCORE = 20;

    public function __construct(
        private DailyExtra $extra,
        private BotTexts $texts,
        private GameClock $clock,
        private LiveBoard $live,
        private TelegramRanking $ranking,
    ) {}

    public static function matches(string $input): bool
    {
        return (bool) preg_match('/^((jugar )?tubos( de colores)?|tubo \d+ \w+)$/iu', trim($input));
    }

    /** Un toque en el tablero. Son muchos por partida: no cuentan para el tope de mensajes por minuto. */
    public static function isTap(string $input): bool
    {
        return (bool) preg_match('/^TUBO \d+ (\d|DESHACER|REINICIAR)$/', $input);
    }

    public function handle(User $user, string $input): BotReply
    {
        if (self::isTap($input)) {
            [, $gameId, $target] = explode(' ', $input);
            $play = TubesPlay::where('user_id', $user->id)->where('tubes_game_id', (int) $gameId)->first();

            return $play?->status === 'playing' ? $this->tap($play, $target) : BotReply::none('tubes_old_button');
        }

        $game = $this->extra->today();
        if (! $game instanceof TubesGame) {
            return $this->extra->notToday($user, 'tubes');
        }

        $play = $game->plays()->where('user_id', $user->id)->first();
        if ($play?->status === 'won') {
            return new BotReply([OutboundMessage::buttons($this->texts->get('tubes_played', ['score' => $play->score]), DuelTable::duelButton($this->texts))], 'tubes_played');
        }
        try {
            $play ??= TubesPlay::create(['tubes_game_id' => $game->id, 'user_id' => $user->id, 'status' => 'playing',
                'tubes' => $game->start, 'history' => [], 'moves' => 0]);
        } catch (UniqueConstraintViolationException) {
            return BotReply::none('tubes_board');
        }

        return $this->live->reply($play, $this->message($play), 'tubes_board');
    }

    private function tap(TubesPlay $play, string $target): BotReply
    {
        if ($target === 'REINICIAR') {
            $play->fill(['tubes' => $play->game->start, 'history' => [], 'picked' => null]); // los movimientos ya hechos siguen contando
        } elseif ($target === 'DESHACER') {
            $history = $play->history;
            $play->fill(['tubes' => array_pop($history) ?? $play->tubes, 'history' => $history, 'picked' => null]);
        } elseif ((int) $target >= count($play->tubes)) {
            return BotReply::none('tubes_tap');
        } else {
            $this->touch($play, (int) $target);
        }
        if (! $play->isDirty()) {
            return BotReply::none('tubes_tap');
        }
        $play->save();
        if (TubesBoard::isSolved($play->tubes)) {
            return $this->finish($play);
        }
        $this->live->refresh($play, $this->message($play));

        return BotReply::none('tubes_tap');
    }

    /** El primer toque elige el tubo; el segundo pasa las bolitas. Si ahí no van, queda elegido el que tocó. */
    private function touch(TubesPlay $play, int $tube): void
    {
        if ($play->picked === $tube) {
            $play->picked = null;

            return;
        }
        $next = $play->picked === null ? null : TubesBoard::move($play->tubes, $play->picked, $tube);
        if ($next) {
            $play->fill(['history' => [...$play->history, $play->tubes], 'tubes' => $next, 'picked' => null, 'moves' => $play->moves + 1]);
        } elseif ($play->tubes[$tube] !== '') {
            $play->picked = $tube;
        }
    }

    private function finish(TubesPlay $play): BotReply
    {
        $min = $play->game->min_moves;
        $score = max(self::MIN_SCORE, 100 - self::PENALTY_PER_MOVE * ($play->moves - $min));
        $play->update(['status' => 'won', 'score' => $score, 'finished_at' => now()]);

        $day = $play->game->game_day->toDateString();
        $this->ranking->record($play->user, 'tubes', $day, $score);
        $this->live->refresh($play, $this->message($play));

        $body = $this->texts->get($play->moves === $min ? 'tubes_won_perfect' : 'tubes_won', ['score' => $score, 'moves' => $play->moves, 'min' => $min]);
        if ($day === $this->clock->gameDay()) {
            $body .= "\n\n".$this->ranking->finishedText($play->user);
        }

        return new BotReply([OutboundMessage::buttons($body, TelegramRanking::finishedButtons($this->texts))], 'tubes_finished');
    }

    /** Cada columna es un tubo: se toca en cualquier parte. Abajo, su número, 👆 si está elegido o ✅ si está completo. */
    private function message(TubesPlay $play): OutboundMessage
    {
        $done = $play->status !== 'playing';
        $rows = [];
        foreach ($play->tubes as $i => $tube) {
            $id = "TUBO {$play->tubes_game_id} $i";
            for ($level = TubesBoard::SIZE - 1; $level >= 0; $level--) {
                $rows[TubesBoard::SIZE - 1 - $level][] = ['id' => $id, 'title' => TubesBoard::EMOJI[$tube[$level] ?? ''] ?? '▫️'];
            }
            $rows[TubesBoard::SIZE][] = ['id' => $id, 'title' => match (true) {
                TubesBoard::isComplete($tube) => '✅',
                $play->picked === $i => '👆',
                default => (string) ($i + 1),
            }];
        }
        ksort($rows);
        if (! $done) {
            $rows[] = [
                ['id' => "TUBO {$play->tubes_game_id} DESHACER", 'title' => $this->texts->get('tubes_undo')],
                ['id' => "TUBO {$play->tubes_game_id} REINICIAR", 'title' => $this->texts->get('tubes_restart')],
            ];
        }

        return OutboundMessage::board($this->texts->get($done ? 'tubes_board_done' : 'tubes_board', [
            'min' => $play->game->min_moves, 'moves' => $play->moves, 'penalty' => self::PENALTY_PER_MOVE,
        ]), $rows);
    }
}

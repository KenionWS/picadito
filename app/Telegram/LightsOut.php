<?php

namespace App\Telegram;

use App\Bot\BotReply;
use App\Bot\OutboundMessage;
use App\Models\LightsGame;
use App\Models\LightsPlay;
use App\Models\User;
use App\Support\BotTexts;
use App\Support\GameClock;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Apagá las luces: cada toque cambia esa luz y las vecinas, y hay que apagarlas todas en la menor cantidad de toques.
 * Es un extra de Telegram. Una partida por día; suma al ranking de Telegram.
 *
 * Los botones mandan LUZ <juego> <casilla>, y LUZ <juego> REINICIAR para volver al tablero del principio.
 */
class LightsOut
{
    private const PENALTY_PER_TAP = 5;

    /** Siempre se puede terminar: por más toques que use, algo suma. */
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
        return (bool) preg_match('/^((jugar )?(apag[aá] las )?luces|luz \d+ \w+)$/iu', trim($input));
    }

    /** Un toque en el tablero. Son muchos por partida: no cuentan para el tope de mensajes por minuto. */
    public static function isTap(string $input): bool
    {
        return (bool) preg_match('/^LUZ \d+ (\d+|REINICIAR)$/', $input);
    }

    public function handle(User $user, string $input): BotReply
    {
        if (self::isTap($input)) {
            [, $gameId, $target] = explode(' ', $input);
            $play = LightsPlay::where('user_id', $user->id)->where('lights_game_id', (int) $gameId)->first();

            return $play?->status === 'playing' ? $this->tap($play, $target) : BotReply::none('lights_old_button');
        }

        $game = $this->extra->today();
        if (! $game instanceof LightsGame) {
            return $this->extra->notToday($user, 'lights');
        }

        $play = $game->plays()->where('user_id', $user->id)->first();
        if ($play?->status === 'won') {
            return new BotReply([OutboundMessage::buttons($this->texts->get('lights_played', ['score' => $play->score]), DuelTable::duelButton($this->texts))], 'lights_played');
        }
        try {
            $play ??= LightsPlay::create(['lights_game_id' => $game->id, 'user_id' => $user->id, 'status' => 'playing',
                'lights' => $game->start, 'taps' => 0]);
        } catch (UniqueConstraintViolationException) {
            return BotReply::none('lights_board');
        }

        return $this->live->reply($play, $this->message($play), 'lights_board');
    }

    private function tap(LightsPlay $play, string $target): BotReply
    {
        if ($target === 'REINICIAR') {
            $play->update(['lights' => $play->game->start]); // los toques ya hechos siguen contando
        } elseif ((int) $target < LightsBoard::CELLS) {
            $play->update(['lights' => LightsBoard::tap($play->lights, (int) $target), 'taps' => $play->taps + 1]);
        }
        if ($play->lights === 0) {
            return $this->finish($play);
        }
        $this->live->refresh($play, $this->message($play));

        return BotReply::none('lights_tap');
    }

    private function finish(LightsPlay $play): BotReply
    {
        $min = $play->game->min_taps;
        $score = max(self::MIN_SCORE, 100 - self::PENALTY_PER_TAP * ($play->taps - $min));
        $play->update(['status' => 'won', 'score' => $score, 'finished_at' => now()]);

        $day = $play->game->game_day->toDateString();
        $this->ranking->record($play->user, 'lights', $day, $score);
        $this->live->refresh($play, $this->message($play));

        $body = $this->texts->get($play->taps === $min ? 'lights_won_perfect' : 'lights_won', ['score' => $score, 'taps' => $play->taps, 'min' => $min]);
        if ($day === $this->clock->gameDay()) {
            $body .= "\n\n".$this->ranking->finishedText($play->user);
        }

        return new BotReply([OutboundMessage::buttons($body, TelegramRanking::finishedButtons($this->texts))], 'lights_finished');
    }

    private function message(LightsPlay $play): OutboundMessage
    {
        $done = $play->status !== 'playing';
        $rows = [];
        for ($cell = 0; $cell < LightsBoard::CELLS; $cell++) {
            $rows[intdiv($cell, LightsBoard::SIZE)][] = [
                'id' => "LUZ {$play->lights_game_id} $cell",
                'title' => LightsBoard::isOn($play->lights, $cell) ? '💡' : '⚫',
            ];
        }
        if (! $done) {
            $rows[] = [['id' => "LUZ {$play->lights_game_id} REINICIAR", 'title' => $this->texts->get('lights_restart')]];
        }

        return OutboundMessage::board($this->texts->get($done ? 'lights_board_done' : 'lights_board', [
            'min' => $play->game->min_taps, 'taps' => $play->taps, 'penalty' => self::PENALTY_PER_TAP,
        ]), $rows);
    }
}

<?php

namespace App\Telegram;

use App\Bot\BotReply;
use App\Bot\OutboundMessage;
use App\Models\PuzzleGame;
use App\Models\PuzzlePlay;
use App\Models\User;
use App\Models\UserSession;
use App\Support\BotTexts;
use App\Support\GameClock;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Lo común a los acertijos de Telegram (Palabra en común, ¿Quién miente? y Foto de cerca): una partida por día, que se
 * retoma donde quedó, y los puntos al ranking de Telegram. Cada juego define su estado, qué muestra y qué hace con cada
 * respuesta.
 *
 * Los botones mandan <COMANDO> <juego> <lo que necesite cada uno>. En los que se contestan escribiendo, la sesión queda
 * en ANSWERING y lo próximo que escriba es la respuesta.
 */
abstract class PuzzleFlow
{
    /** Estado de la sesión mientras se espera una respuesta escrita. */
    public const ANSWERING = 'puzzle_answer';

    /** Código en DailyExtra::GAMES y prefijo de sus textos. */
    public const CODE = '';

    public function __construct(
        protected BotTexts $texts,
        private GameClock $clock,
        private TelegramRanking $ranking,
        private DailyExtra $extra,
    ) {}

    /** El estado de una partida nueva. */
    abstract protected function start(): array;

    /** Lo que tiene que resolver ahora, con $before arriba. */
    abstract protected function show(PuzzlePlay $play, string $before = ''): BotReply;

    /** Tocó un botón de esta partida. $args es lo que viene después del número de juego. */
    abstract protected function tap(PuzzlePlay $play, array $args): BotReply;

    /** Escribió una respuesta. */
    protected function answer(PuzzlePlay $play, string $input): BotReply
    {
        return $this->show($play);
    }

    public function handle(User $user, string $input): BotReply
    {
        $game = $this->extra->today();
        if (! $game instanceof PuzzleGame || $game->kind !== static::CODE) {
            return $this->extra->notToday($user, static::CODE);
        }

        $parts = preg_split('/\s+/', mb_strtoupper(trim($input)));
        $isButton = is_numeric($parts[1] ?? '');
        if ($isButton && (int) $parts[1] !== $game->id) {
            return BotReply::none(static::CODE.'_old_button');
        }

        $play = $game->plays()->where('user_id', $user->id)->first();
        if ($play?->finished_at) {
            return $isButton
                ? BotReply::none(static::CODE.'_old_button')
                : new BotReply([OutboundMessage::buttons($this->texts->get(static::CODE.'_played', ['score' => $play->score]), DuelTable::duelButton($this->texts))], static::CODE.'_played');
        }
        if ($play) {
            return $isButton ? $this->tap($play, array_slice($parts, 2)) : $this->show($play);
        }

        try {
            $play = $game->plays()->create(['user_id' => $user->id, 'state' => $this->start()]);
        } catch (UniqueConstraintViolationException) {
            return BotReply::none(static::CODE.'_old_button');
        }

        return $this->show($play, $this->texts->get(static::CODE.'_intro'));
    }

    /** Lo que escribió es la respuesta a lo que tiene pendiente. Null si ya no hay nada de hoy. */
    public function typed(User $user, UserSession $session, string $input): ?BotReply
    {
        $play = PuzzlePlay::where('user_id', $user->id)->find($session->context['puzzle_play_id'] ?? 0);
        if (! $play || $play->finished_at || $play->game->kind !== static::CODE || $play->game->game_day?->toDateString() !== $this->clock->gameDay()) {
            $session->set('idle');

            return null;
        }

        return $this->answer($play, mb_substr(trim($input), 0, 100));
    }

    protected function waitForAnswer(PuzzlePlay $play): void
    {
        UserSession::firstOrCreate(['user_id' => $play->user_id], ['state' => 'idle'])
            ->set(self::ANSWERING, ['puzzle_play_id' => $play->id, 'game' => static::CODE]);
    }

    protected function setState(PuzzlePlay $play, array $changes): void
    {
        $play->update(['state' => $changes + $play->state]);
    }

    protected function finish(PuzzlePlay $play, int $score, string $body, bool $won = true, OutboundMessage ...$before): BotReply
    {
        $play->update(['status' => $won ? 'won' : 'lost', 'score' => $score, 'finished_at' => now()]);
        if (($session = $play->user->session) && $session->state === self::ANSWERING) {
            $session->set('idle');
        }
        $this->ranking->record($play->user, static::CODE, $play->game->game_day->toDateString(), $score);

        $body .= "\n\n".$this->ranking->finishedText($play->user);

        return new BotReply([...$before, OutboundMessage::buttons($body, TelegramRanking::finishedButtons($this->texts))], static::CODE.'_finished');
    }
}

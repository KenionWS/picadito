<?php

namespace App\Telegram;

use App\Bot\BotReply;
use App\Bot\OutboundMessage;
use App\Models\Message;
use App\Models\PhotoGame;
use App\Models\PhotoPlay;
use App\Models\User;
use App\Models\UserSession;
use App\Support\BotTexts;
use App\Support\GameClock;
use App\WhatsApp\Sender;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;

/**
 * Foto flash: se ve una foto, el bot la borra y hace preguntas sobre ella. Es un extra de Telegram, porque ahí el bot
 * puede borrar lo que mandó. Una partida por día; suma al ranking de Telegram, no al general ni a la racha.
 *
 * Cada pregunta es con opciones ({text, options, answer: índice}) o para escribir la respuesta ({text, answer: texto,
 * aliases}). En las escritas la sesión queda en ANSWERING y lo próximo que escriba es la respuesta.
 *
 * Los botones mandan FOTO, FOTO VER, FOTO LISTO <juego> y FOTO <juego> <pregunta> <opción>.
 */
class PhotoFlash
{
    public const QUESTIONS = 5;

    /** Estado de la sesión mientras se espera una respuesta escrita. */
    public const ANSWERING = 'photo_answer';

    private const POINTS = 20;

    /** Segundos para mirarla sin perder puntos. */
    private const FREE_SECONDS = 15;

    private const PENALTY_PER_SECOND = 2;

    private const MAX_PENALTY = 40;

    /** Si nadie tocó "Ya la vi", el cron la borra pasado este tiempo. */
    private const EXPIRE_SECONDS = 60;

    /** Si pasó más que esto (el cron estaba apagado), se borra sin mandarle nada. */
    private const SILENT_SECONDS = 3600;

    public function __construct(
        private BotTexts $texts,
        private GameClock $clock,
        private TelegramClient $telegram,
        private Sender $sender,
        private TelegramRanking $ranking,
        private DailyExtra $extra,
    ) {}

    public static function matches(string $input): bool
    {
        return (bool) preg_match('/^foto(\s|$)/i', trim($input));
    }

    public function handle(User $user, string $input): BotReply
    {
        $parts = preg_split('/\s+/', mb_strtoupper(trim($input)));

        if (($parts[1] ?? '') === 'LISTO' || is_numeric($parts[1] ?? '')) {
            $gameId = (int) ($parts[1] === 'LISTO' ? $parts[2] ?? 0 : $parts[1]);
            $play = PhotoPlay::where('user_id', $user->id)->where('photo_game_id', $gameId)->first();
            if ($play) {
                return $parts[1] === 'LISTO' ? $this->continue($play) : $this->answer($play, (int) ($parts[2] ?? -1), (int) ($parts[3] ?? -1));
            }
        }

        $game = $this->extra->today();
        if (! $game instanceof PhotoGame) {
            return $this->extra->notToday($user, 'photo');
        }
        if ($play = $game->plays()->where('user_id', $user->id)->first()) {
            return $this->continue($play); // volver a entrar no muestra la foto otra vez
        }
        if (($parts[1] ?? '') === 'VER') {
            return $this->show($user, $game);
        }

        return new BotReply([OutboundMessage::buttons($this->texts->get('photo_intro', [
            'seconds' => self::FREE_SECONDS, 'questions' => count($game->questions), 'points' => self::POINTS,
            'penalty' => self::PENALTY_PER_SECOND,
        ]), ['FOTO VER' => $this->texts->get('btn_photo_show')])], 'photo_intro');
    }

    /** Lo que escribió es la respuesta a la pregunta que tiene pendiente. Null si ya no hay ninguna de hoy. */
    public function typed(User $user, UserSession $session, string $input): ?BotReply
    {
        $play = PhotoPlay::where('user_id', $user->id)->find($session->context['photo_play_id'] ?? 0);
        $question = $play?->game->questions[count($play->answers)] ?? null;
        if ($play?->status !== 'answering' || $question === null || isset($question['options'])
            || $play->game->game_day?->toDateString() !== $this->clock->gameDay()) {
            $session->set('idle');

            return null;
        }

        return $this->save($play, mb_substr(trim($input), 0, 100));
    }

    /** Cron: borra las fotos que quedaron a la vista y arranca las preguntas. */
    public function expire(): int
    {
        $count = 0;
        foreach (PhotoPlay::where('status', 'watching')->where('shown_at', '<=', now()->subSeconds(self::EXPIRE_SECONDS))->pluck('id') as $id) {
            $play = PhotoPlay::with('user')->find($id);
            try {
                Cache::lock('bocho:user:'.$play->user_id, 30)->block(2, function () use ($play, &$count) {
                    if ($play->refresh()->status !== 'watching') {
                        return; // justo tocó "Ya la vi"
                    }
                    $reply = $this->continue($play, interrupt: false);
                    if ($play->shown_at->gt(now()->subSeconds(self::SILENT_SECONDS))) {
                        $this->sender->send($play->user, $reply->messages, $reply->intent, channel: 'telegram');
                    }
                    $count++;
                });
            } catch (LockTimeoutException) {
                // se está procesando un mensaje suyo: queda para la próxima corrida
            }
        }

        return $count;
    }

    private function show(User $user, PhotoGame $game): BotReply
    {
        try {
            $play = PhotoPlay::create(['photo_game_id' => $game->id, 'user_id' => $user->id, 'shown_at' => now(), 'answers' => []]);
        } catch (UniqueConstraintViolationException) {
            return BotReply::none('photo_show');
        }

        $photo = OutboundMessage::flashPhoto($game->imageUrl(), $this->texts->get('photo_caption'),
            ['FOTO LISTO '.$game->id => $this->texts->get('btn_photo_seen')]);

        return new BotReply([$photo], 'photo_show', afterSend: fn (array $sent) => $this->photoSent($play, $user, $sent[0]));
    }

    private function photoSent(PhotoPlay $play, User $user, Message $message): void
    {
        if ($message->delivery_status === 'failed') {
            $play->delete(); // no la vio: puede volver a empezar
            if (! $user->telegram_blocked) {
                $this->sender->send($user, [OutboundMessage::text($this->texts->get('photo_failed'))], 'photo_failed', channel: 'telegram');
            }

            return;
        }

        // El reloj arranca cuando Telegram ya la entregó.
        $id = (int) substr((string) strrchr((string) $message->wa_message_id, '.'), 1);
        $play->update(['photo_message_id' => $id, 'shown_at' => now()]);
    }

    /** Sigue la partida por donde estaba. Si estaba mirando la foto, se borra y arrancan las preguntas. */
    private function continue(PhotoPlay $play, bool $interrupt = true): BotReply
    {
        if ($play->status === 'finished') {
            return new BotReply([OutboundMessage::buttons($this->texts->get('photo_played', ['score' => $play->score]), DuelTable::duelButton($this->texts))], 'photo_played');
        }
        if ($play->status === 'answering') {
            return $this->question($play);
        }

        $this->deletePhoto($play);
        $seconds = (int) $play->shown_at->diffInSeconds(now());
        $play->update(['status' => 'answering', 'seconds' => min($seconds, self::FREE_SECONDS + self::MAX_PENALTY)]);
        $penalty = $this->penalty($play);

        $gone = $this->texts->get($penalty ? 'photo_gone_late' : 'photo_gone', ['seconds' => $seconds, 'penalty' => $penalty]);

        // Se fue a jugar el juego del día y lo que escriba ahora es una jugada: las preguntas quedan para cuando quiera.
        if (! $interrupt && ! isset($play->game->questions[0]['options']) && $play->user->session?->state === 'in_game') {
            return new BotReply([OutboundMessage::buttons($gone."\n\n".$this->texts->get('photo_later'), ['FOTO' => $this->texts->get('btn_photo_questions')])], 'photo_later');
        }

        return $this->question($play, $gone);
    }

    private function answer(PhotoPlay $play, int $question, int $option): BotReply
    {
        $questions = $play->game->questions;
        // Un botón viejo, de una pregunta que ya contestó.
        if ($play->status !== 'answering' || $question !== count($play->answers) || ! isset($questions[$question]['options'][$option])) {
            return $play->status === 'watching' ? $this->continue($play) : BotReply::none('photo_old_button');
        }

        return $this->save($play, $option);
    }

    /** @param  int|string  $answer  la opción elegida o lo que escribió */
    private function save(PhotoPlay $play, int|string $answer): BotReply
    {
        $questions = $play->game->questions;
        $current = $questions[count($play->answers)];
        $play->answers = [...$play->answers, $answer];
        $feedback = $this->texts->get(self::isRight($current, $answer) ? 'photo_right' : 'photo_wrong', [
            'answer' => isset($current['options']) ? $current['options'][$current['answer']] : $current['answer'],
        ]);

        if (count($play->answers) < count($questions)) {
            $play->save();

            return $this->question($play, $feedback);
        }

        return $this->finish($play, $feedback);
    }

    private function finish(PhotoPlay $play, string $feedback): BotReply
    {
        $questions = $play->game->questions;
        $hits = count(array_filter($play->answers, fn ($answer, $i) => self::isRight($questions[$i], $answer), ARRAY_FILTER_USE_BOTH));
        $penalty = $this->penalty($play);
        $play->fill(['status' => 'finished', 'score' => max(0, $hits * self::POINTS - $penalty), 'finished_at' => now()])->save();

        if (($session = $play->user->session) && $session->state === self::ANSWERING) {
            $session->set('idle');
        }

        $day = $play->game->game_day->toDateString();
        $this->ranking->record($play->user, 'photo', $day, $play->score);

        $others = PhotoPlay::where('photo_game_id', $play->photo_game_id)->where('status', 'finished')
            ->whereHas('user', fn ($q) => $q->where('is_test', false));

        $body = $feedback."\n\n".$this->texts->get('photo_finished', [
            'hits' => $hits,
            'questions' => count($questions),
            'score' => $play->score,
            'penalty_line' => $penalty ? $this->texts->get('photo_penalty', ['penalty' => $penalty]) : '',
            'average' => (int) round($others->avg('score') ?? $play->score),
        ]);
        if ($day === $this->clock->gameDay()) {
            $body .= "\n\n".$this->ranking->finishedText($play->user);
        }

        return new BotReply([OutboundMessage::buttons($body, TelegramRanking::finishedButtons($this->texts))], 'photo_finished');
    }

    private function question(PhotoPlay $play, string $before = ''): BotReply
    {
        $n = count($play->answers);
        $questions = $play->game->questions;
        $body = $this->texts->get('photo_question', ['n' => $n + 1, 'total' => count($questions), 'question' => $questions[$n]['text']]);
        if (! isset($questions[$n]['options'])) {
            UserSession::firstOrCreate(['user_id' => $play->user_id], ['state' => 'idle'])->set(self::ANSWERING, ['photo_play_id' => $play->id]);

            return new BotReply([OutboundMessage::text(trim($before."\n\n".$body."\n\n".$this->texts->get('photo_write')))], 'photo_question');
        }
        $rows = [];
        foreach ($questions[$n]['options'] as $i => $title) {
            $rows[] = ['id' => "FOTO {$play->photo_game_id} $n $i", 'title' => $title];
        }

        return new BotReply([OutboundMessage::list(trim($before."\n\n".$body), 'Opciones', $rows)], 'photo_question');
    }

    private static function isRight(array $question, int|string $answer): bool
    {
        return isset($question['options'])
            ? $answer === $question['answer']
            : LooseAnswer::matches((string) $answer, [$question['answer'], ...$question['aliases'] ?? []]);
    }

    private function penalty(PhotoPlay $play): int
    {
        return min(self::MAX_PENALTY, max(0, (int) $play->seconds - self::FREE_SECONDS) * self::PENALTY_PER_SECOND);
    }

    private function deletePhoto(PhotoPlay $play): void
    {
        if (! $play->photo_message_id || $play->user->telegram_id === null) {
            return;
        }
        try {
            $this->telegram->call('deleteMessage', ['chat_id' => $play->user->telegram_id, 'message_id' => $play->photo_message_id]);
        } catch (TelegramException $e) {
            report($e); // la partida sigue igual
        }
    }
}

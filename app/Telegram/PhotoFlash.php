<?php

namespace App\Telegram;

use App\Bot\BotReply;
use App\Bot\OutboundMessage;
use App\Models\Message;
use App\Models\PhotoGame;
use App\Models\PhotoPlay;
use App\Models\User;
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
 * Los botones mandan FOTO, FOTO VER, FOTO LISTO <juego> y FOTO <juego> <pregunta> <opción>.
 */
class PhotoFlash
{
    public const QUESTIONS = 5;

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
    ) {}

    /** La foto de hoy. Si todavía no hay, sale la siguiente de la fila. */
    public function today(): ?PhotoGame
    {
        $day = $this->clock->gameDay();
        $game = PhotoGame::whereDate('game_day', $day)->first();
        if ($game) {
            return $game;
        }

        $next = PhotoGame::whereNull('game_day')->orderBy('id')->value('id');
        if (! $next) {
            return null;
        }
        try {
            PhotoGame::whereKey($next)->whereNull('game_day')->update(['game_day' => $day]);
        } catch (UniqueConstraintViolationException) {
            // otro pedido en paralelo ya eligió la de hoy
        }

        return PhotoGame::whereDate('game_day', $day)->first();
    }

    /** Botón para jugarla: solo a quien está en Telegram, si hay foto y no la terminó. */
    public function button(User $user): array
    {
        if ($user->channel() !== 'telegram' || ! $game = $this->today()) {
            return [];
        }
        $finished = $game->plays()->where('user_id', $user->id)->where('status', 'finished')->exists();

        return $finished ? [] : ['FOTO' => $this->texts->get('btn_photo')];
    }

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

        $game = $this->today();
        if (! $game) {
            return BotReply::text($this->texts->get('photo_none'), 'photo_none');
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
                    $reply = $this->continue($play);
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
    private function continue(PhotoPlay $play): BotReply
    {
        if ($play->status === 'finished') {
            return BotReply::text($this->texts->get('photo_played', ['score' => $play->score]), 'photo_played');
        }
        if ($play->status === 'answering') {
            return $this->question($play);
        }

        $this->deletePhoto($play);
        $seconds = (int) $play->shown_at->diffInSeconds(now());
        $play->update(['status' => 'answering', 'seconds' => min($seconds, self::FREE_SECONDS + self::MAX_PENALTY)]);
        $penalty = $this->penalty($play);

        return $this->question($play, $this->texts->get($penalty ? 'photo_gone_late' : 'photo_gone', [
            'seconds' => $seconds, 'penalty' => $penalty,
        ]));
    }

    private function answer(PhotoPlay $play, int $question, int $option): BotReply
    {
        $questions = $play->game->questions;
        // Un botón viejo, de una pregunta que ya contestó.
        if ($play->status !== 'answering' || $question !== count($play->answers) || ! isset($questions[$question]['options'][$option])) {
            return $play->status === 'watching' ? $this->continue($play) : BotReply::none('photo_old_button');
        }

        $current = $questions[$question];
        $play->answers = [...$play->answers, $option];
        $feedback = $this->texts->get($option === $current['answer'] ? 'photo_right' : 'photo_wrong', ['answer' => $current['options'][$current['answer']]]);

        if (count($play->answers) < count($questions)) {
            $play->save();

            return $this->question($play, $feedback);
        }

        return $this->finish($play, $feedback);
    }

    private function finish(PhotoPlay $play, string $feedback): BotReply
    {
        $questions = $play->game->questions;
        $hits = count(array_filter($play->answers, fn ($option, $i) => $option === $questions[$i]['answer'], ARRAY_FILTER_USE_BOTH));
        $penalty = $this->penalty($play);
        $play->fill(['status' => 'finished', 'score' => max(0, $hits * self::POINTS - $penalty), 'finished_at' => now()])->save();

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

        return new BotReply([OutboundMessage::buttons($body, TelegramRanking::button($this->texts))], 'photo_finished');
    }

    private function question(PhotoPlay $play, string $before = ''): BotReply
    {
        $n = count($play->answers);
        $questions = $play->game->questions;
        $body = $this->texts->get('photo_question', ['n' => $n + 1, 'total' => count($questions), 'question' => $questions[$n]['text']]);
        $rows = [];
        foreach ($questions[$n]['options'] as $i => $title) {
            $rows[] = ['id' => "FOTO {$play->photo_game_id} $n $i", 'title' => $title];
        }

        return new BotReply([OutboundMessage::list(trim($before."\n\n".$body), 'Opciones', $rows)], 'photo_question');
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

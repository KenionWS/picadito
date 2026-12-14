<?php

namespace App\Games;

use App\Bot\BotUi;
use App\Bot\OutboundMessage;
use App\Models\DailyChallenge;
use App\Models\DailyNotice;
use App\Models\Play;
use App\Models\User;
use App\Support\BotTexts;
use App\Support\GameClock;
use App\Support\Settings;
use App\WhatsApp\Sender;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Sleep;

/**
 * Aviso de "salió el juego de hoy", a la hora de salida (release_hour). En Telegram les llega a todos. En WhatsApp es
 * un mensaje libre, así que solo puede ir a quien escribió en las últimas 24 h. Como el día de juego va de una salida
 * a la otra, quien jugó ayer entra. El automático va a WhatsApp solo si whatsapp_auto_messages está prendido.
 */
class DailyNoticeSender
{
    /** Se puede mandar hasta una hora después de la salida, por si el cron se atrasa. */
    private const MAX_DELAY_MINUTES = 60;

    /** Margen mínimo sobre las 24 h: la ventana se revisa justo antes de cada envío. */
    private const WINDOW_MINUTES = 23 * 60 + 58;

    public function __construct(
        private ChallengePublisher $publisher,
        private GameClock $clock,
        private Settings $settings,
        private BotTexts $texts,
        private Sender $sender,
        private BotUi $ui,
    ) {}

    /**
     * Manda los avisos pendientes de hoy. Si se acaba el tiempo, los que faltan salen en la corrida siguiente.
     *
     * @return array{sent: int, failed: int}
     */
    public function run(int $maxSeconds = 40): array
    {
        $counts = ['sent' => 0, 'failed' => 0];
        if (! $this->settings->get('daily_notice_enabled', true)) {
            return $counts;
        }

        $release = $this->clock->nextRelease()->subDay();
        if ($release->diffInMinutes($this->clock->now()) >= self::MAX_DELAY_MINUTES) {
            return $counts;
        }

        $challenge = $this->publisher->ensureForDay($this->clock->gameDay());
        if (! $challenge || $challenge->status !== 'live') {
            return $counts;
        }

        return $this->deliverPending($challenge, $release, $maxSeconds);
    }

    /**
     * Botón del admin: a cualquier hora y aunque el aviso automático esté apagado. Incluye a quien escribió después
     * de la salida pero no jugó. Corre en el request (no depende del cron), por eso el tope de tiempo es más corto.
     *
     * @return array{sent: int, failed: int}
     */
    public function sendNow(DailyChallenge $challenge, int $maxSeconds = 20): array
    {
        return $this->deliverPending($challenge, null, $maxSeconds);
    }

    /** A cuántos les llegaría el envío manual. */
    public function pendingCount(DailyChallenge $challenge): int
    {
        return $this->eligible($challenge, null)->count();
    }

    /** @return array{sent: int, failed: int} */
    private function deliverPending(DailyChallenge $challenge, ?CarbonImmutable $release, int $maxSeconds): array
    {
        $counts = ['sent' => 0, 'failed' => 0];
        $started = microtime(true);
        $pause = (int) (1_000_000 / max(1, (int) config('bocho.results_per_second', 20)));

        foreach ($this->eligible($challenge, $release)->orderBy('last_inbound_at')->pluck('id') as $id) {
            if (microtime(true) - $started > $maxSeconds) {
                break;
            }
            // Se revisa de nuevo justo antes: pudo cerrarse la ventana, o la persona pudo escribir o darse de baja.
            $user = $this->eligible($challenge, $release)->find($id);
            $outcome = $user ? $this->deliver($challenge, $user) : null;
            if ($outcome) {
                $counts[$outcome]++;
                Sleep::usleep($pause);
            }
        }

        return $counts;
    }

    private function eligible(DailyChallenge $challenge, ?CarbonImmutable $release): Builder
    {
        return User::query()
            ->where('status', 'active')
            ->where('notify_daily', true)
            ->where('bot_paused', false)
            ->where('is_test', false)
            ->reachable(self::WINDOW_MINUTES)
            ->when($release && ! $this->settings->get('whatsapp_auto_messages', false), fn ($q) => $q->onTelegram())
            // En el automático, quien ya escribió después de la salida no necesita el aviso.
            ->when($release, fn ($q) => $q->where('last_inbound_at', '<', $release))
            ->whereNotIn('id', Play::select('user_id')->where('daily_challenge_id', $challenge->id))
            ->whereNotIn('id', DailyNotice::select('user_id')->whereDate('game_day', $challenge->game_day->toDateString()));
    }

    public function message(DailyChallenge $challenge, User $user): OutboundMessage
    {
        $game = $challenge->snapshot['_meta'];
        $taglineKey = 'game_tagline.'.$game['game'];
        $tagline = $this->texts->get($taglineKey);

        return OutboundMessage::buttons($this->texts->get('daily_notice', [
            'emoji' => $game['emoji'] ?? '🎮',
            'game' => $game['name'],
            'tagline' => $tagline === $taglineKey ? '' : $tagline,
            'streak_line' => $user->current_streak > 0 ? $this->texts->get('daily_notice_streak', [
                'streak' => $user->current_streak, 'streak_days' => BotUi::days($user->current_streak),
            ]) : '',
        ]).$this->ui->telegramTeaser($user), ['JUGAR' => $this->texts->get('btn_play')] + $this->ui->telegramButton($user) + $this->ui->extraButton($user));
    }

    /** @return 'sent'|'failed'|null null si otra corrida ya se lo mandó */
    private function deliver(DailyChallenge $challenge, User $user): ?string
    {
        // La fila se crea antes de mandar: la clave única evita el doble aviso.
        try {
            $notice = DailyNotice::create(['game_day' => $challenge->game_day->toDateString(), 'user_id' => $user->id, 'status' => 'failed']);
        } catch (UniqueConstraintViolationException) {
            return null;
        }

        [$message] = $this->sender->send($user, [$this->message($challenge, $user)], 'daily_notice');
        $status = $message->delivery_status === 'failed' ? 'failed' : 'sent';
        $notice->update(['message_id' => $message->id, 'status' => $status]);

        return $status;
    }
}

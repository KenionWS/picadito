<?php

namespace App\Telegram;

use App\Bot\OutboundMessage;
use App\Models\PhotoGame;
use App\Models\PhotoPlay;
use App\Models\User;
use App\Support\BotTexts;
use App\Support\GameClock;
use App\WhatsApp\Sender;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;

/**
 * Botón del admin: avisa que hay Foto flash, con el botón para jugarla. Va solo por Telegram, nunca por WhatsApp.
 * No le llega a quien ya la empezó, a quien ya se le avisó hoy ni a quien apagó los avisos.
 */
class PhotoNotice
{
    public function __construct(
        private PhotoFlash $photos,
        private GameClock $clock,
        private BotTexts $texts,
        private Sender $sender,
    ) {}

    /** Si hoy hay foto, o hay alguna en la fila para que salga. Solo mira: no fija la de hoy. */
    public function available(): bool
    {
        return PhotoGame::whereDate('game_day', $this->clock->gameDay())->orWhereNull('game_day')->exists();
    }

    /** A cuántos les llegaría. */
    public function pendingCount(): int
    {
        return $this->available() ? $this->eligible()->count() : 0;
    }

    /** A cuántos ya se les avisó hoy. */
    public function sentCount(): int
    {
        return $this->noticed()->where('status', 'sent')->count();
    }

    /**
     * Corre en el request (no depende del cron). Si se acaba el tiempo, los que faltan salen apretando de nuevo.
     *
     * @return array{sent: int, failed: int}
     */
    public function send(int $maxSeconds = 20): array
    {
        $counts = ['sent' => 0, 'failed' => 0];
        if (! $this->photos->today()) {
            return $counts;
        }
        $started = microtime(true);
        $pause = (int) (1_000_000 / max(1, (int) config('bocho.results_per_second', 20)));

        foreach ($this->eligible()->orderBy('id')->pluck('id') as $id) {
            if (microtime(true) - $started > $maxSeconds) {
                break;
            }
            // Se revisa de nuevo justo antes: pudo empezarla, bloquear el bot o apagar los avisos.
            $user = $this->eligible()->find($id);
            $outcome = $user ? $this->deliver($user) : null;
            if ($outcome) {
                $counts[$outcome]++;
                Sleep::usleep($pause);
            }
        }

        return $counts;
    }

    /** @return 'sent'|'failed'|null null si otro envío en paralelo ya se lo mandó */
    private function deliver(User $user): ?string
    {
        // La fila se crea antes de mandar: la clave única evita el doble aviso.
        $key = ['user_id' => $user->id, 'game' => 'photo', 'game_day' => $this->clock->gameDay()];
        if (! DB::table('telegram_notices')->insertOrIgnore($key + ['status' => 'failed', 'created_at' => now()])) {
            return null;
        }

        $message = OutboundMessage::buttons($this->texts->get('photo_notice'), ['FOTO' => $this->texts->get('btn_photo')]);
        [$row] = $this->sender->send($user, [$message], 'photo_notice', channel: 'telegram');
        $status = $row->delivery_status === 'failed' ? 'failed' : 'sent';
        DB::table('telegram_notices')->where($key)->update(['message_id' => $row->id, 'status' => $status]);

        return $status;
    }

    private function eligible(): Builder
    {
        return User::query()
            ->onTelegram()
            ->where('status', 'active')
            ->where('notify_daily', true)
            ->where('bot_paused', false)
            ->where('is_test', false)
            ->whereNotIn('id', PhotoPlay::select('user_id')
                ->whereIn('photo_game_id', PhotoGame::select('id')->whereDate('game_day', $this->clock->gameDay())))
            ->whereNotIn('id', $this->noticed()->select('user_id'));
    }

    private function noticed(): \Illuminate\Database\Query\Builder
    {
        return DB::table('telegram_notices')->where('game', 'photo')->where('game_day', $this->clock->gameDay());
    }
}

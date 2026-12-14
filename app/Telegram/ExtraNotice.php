<?php

namespace App\Telegram;

use App\Bot\OutboundMessage;
use App\Models\User;
use App\Support\BotTexts;
use App\Support\GameClock;
use App\WhatsApp\Sender;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;

/**
 * Botón del admin: avisa cuál es el juego extra de hoy, con el botón para jugarlo. Va solo por Telegram, nunca por WhatsApp.
 * No le llega a quien ya lo empezó, a quien ya se le avisó hoy ni a quien apagó los avisos.
 */
class ExtraNotice
{
    public function __construct(
        private DailyExtra $extra,
        private GameClock $clock,
        private BotTexts $texts,
        private Sender $sender,
    ) {}

    /** A cuántos les llegaría. */
    public function pendingCount(): int
    {
        return $this->eligible()->count();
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
        $this->extra->today(); // lo deja fijado antes de avisar
        $started = microtime(true);
        $pause = (int) (1_000_000 / max(1, (int) config('bocho.results_per_second', 20)));

        foreach ($this->eligible()->orderBy('id')->pluck('id') as $id) {
            if (microtime(true) - $started > $maxSeconds) {
                break;
            }
            // Se revisa de nuevo justo antes: pudo empezarlo, bloquear el bot o apagar los avisos.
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
        $key = ['user_id' => $user->id, 'game' => $this->extra->code(), 'game_day' => $this->clock->gameDay()];
        if (! DB::table('telegram_notices')->insertOrIgnore($key + ['status' => 'failed', 'created_at' => now()])) {
            return null;
        }

        $message = OutboundMessage::buttons($this->texts->get($key['game'].'_notice'), $this->extra->playButton());
        [$row] = $this->sender->send($user, [$message], 'extra_notice', channel: 'telegram');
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
            ->when($this->extra->fixed(), fn ($q, $game) => $q->whereNotIn('id', $game->plays()->select('user_id')))
            ->whereNotIn('id', $this->noticed()->select('user_id'));
    }

    private function noticed(): \Illuminate\Database\Query\Builder
    {
        return DB::table('telegram_notices')->where('game', $this->extra->code())->where('game_day', $this->clock->gameDay());
    }
}

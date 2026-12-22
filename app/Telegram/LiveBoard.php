<?php

namespace App\Telegram;

use App\Bot\BotReply;
use App\Bot\OutboundMessage;
use App\Models\LightsPlay;
use App\Models\Message;
use App\Models\MinesPlay;
use App\Models\PathPlay;
use App\Models\TubesPlay;
use App\Models\User;
use Illuminate\Support\Sleep;

/** Un tablero de botones que se actualiza en el mismo mensaje. Lo usan los juegos que se tocan (board_message_id). */
class LiveBoard
{
    public function __construct(private TelegramClient $telegram) {}

    /** Manda el tablero. Si ya tenía uno, va de nuevo abajo de todo y se borra el anterior. */
    public function reply(MinesPlay|LightsPlay|TubesPlay|PathPlay $play, OutboundMessage $board, string $intent): BotReply
    {
        return new BotReply([$board], $intent, afterSend: function (array $sent) use ($play) {
            if ($sent[0]->delivery_status === 'failed') {
                return;
            }
            $old = $play->board_message_id;
            $play->update(['board_message_id' => self::messageId($sent[0])]);
            if ($old) {
                $this->delete($play->user, $old);
            }
        });
    }

    public function refresh(MinesPlay|LightsPlay|TubesPlay|PathPlay $play, OutboundMessage $board): void
    {
        if (! $play->board_message_id || $play->user->telegram_id === null) {
            return;
        }
        $this->edit($play->user, $play->board_message_id, $board);
    }

    public function edit(User $user, int $messageId, OutboundMessage $board): void
    {
        $payload = TelegramFormat::payload($board, (string) $user->telegram_id);
        unset($payload['method']);
        $this->call('editMessageText', $payload + ['message_id' => $messageId]);
    }

    public function delete(User $user, int $messageId): void
    {
        $this->call('deleteMessage', ['chat_id' => $user->telegram_id, 'message_id' => $messageId]);
    }

    /** El número que le puso Telegram a un mensaje ya mandado. */
    public static function messageId(Message $sent): int
    {
        return (int) substr((string) strrchr((string) $sent->wa_message_id, '.'), 1);
    }

    /** La partida ya quedó guardada: si Telegram falla, el próximo toque (o /extra) muestra el tablero al día. */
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

<?php

namespace App\Bot;

use App\Models\Message;
use App\WhatsApp\Sender;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

/**
 * Procesa un mensaje entrante ya guardado: lo pasa por el bot, marca intent/understood
 * y manda las respuestas. Lo usan el worker de la cola y el simulador.
 * Un usuario se procesa de a un mensaje por vez (lock por user_id).
 */
class InboundProcessor
{
    public function __construct(private BotKernel $kernel, private Sender $sender) {}

    /**
     * @return BotReply|null null si el mensaje ya se había procesado
     *
     * @throws LockTimeoutException
     */
    public function process(Message $message, int $waitSeconds = 20): ?BotReply
    {
        return Cache::lock('bocho:user:'.$message->user_id, 30)->block($waitSeconds, function () use ($message) {
            $message->refresh();
            if ($message->intent !== null) {
                return null; // reintento de un mensaje ya procesado
            }

            $user = $message->user()->first();
            $reply = $this->kernel->handle($user, Inbound::fromMessage($message));

            $message->update([
                'intent' => $reply->intent,
                'understood' => $reply->understood,
                'play_id' => $reply->playId,
            ]);

            $sent = $this->sender->send($user->refresh(), $reply->messages, $reply->intent, $reply->playId, channel: $message->channel);
            if ($reply->afterSend && $sent) {
                ($reply->afterSend)($sent);
            }

            return $reply;
        });
    }
}

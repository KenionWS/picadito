<?php

namespace App\WhatsApp;

use App\Bot\OutboundMessage;
use App\Models\Message;
use App\Models\User;
use App\Telegram\TelegramClient;
use App\Telegram\TelegramException;
use App\Telegram\TelegramFormat;

/**
 * Manda mensajes por WhatsApp (Cloud API) o por Telegram, y loguea cada saliente en messages.
 * A los usuarios de test (simulador) no les manda nada: solo los loguea.
 */
class Sender
{
    public function __construct(private WhatsAppClient $client, private TelegramClient $telegram) {}

    /**
     * @param  OutboundMessage[]  $messages
     * @param  string|null  $channel  al contestar, por donde escribió; sin decir nada, el de la persona
     * @return Message[]
     */
    public function send(User $user, array $messages, ?string $intent = null, ?int $playId = null,
        string $sentBy = 'bot', ?int $adminUserId = null, ?string $channel = null): array
    {
        $channel ??= $user->channel();
        $logged = [];

        foreach ($messages as $outbound) {
            $payload = $channel === 'telegram'
                ? TelegramFormat::payload($outbound, (string) $user->telegram_id)
                : $outbound->toCloudApi((string) $user->wa_id);

            $row = Message::create([
                'user_id' => $user->id,
                'direction' => 'out',
                'channel' => $channel,
                'type' => $outbound->messageType(),
                'body' => $outbound->body,
                'payload' => $payload,
                'sent_by' => $sentBy,
                'admin_user_id' => $adminUserId,
                'play_id' => $playId,
                'intent' => $intent,
                'delivery_status' => 'queued',
            ]);
            $logged[] = $row;

            if ($user->is_test) {
                $row->update(['delivery_status' => 'sent']);
            } else {
                try {
                    $id = $channel === 'telegram' ? $this->sendTelegram($payload) : $this->client->send($payload);
                    $row->update(['wa_message_id' => $id, 'delivery_status' => 'sent']);
                } catch (WhatsAppException|TelegramException $e) {
                    $row->update(['delivery_status' => 'failed', 'error' => ['message' => $e->getMessage()] + $e->details]);
                    if ($e instanceof TelegramException && $e->isBlocked()) {
                        $user->update(['telegram_blocked' => true]); // bloqueó el bot: no es un error nuestro
                        break;
                    }
                    report($e);
                } catch (\Throwable $e) {
                    // El sticker es decorativo: si falla por lo que sea, se sigue con el resto de los mensajes.
                    if ($outbound->type !== 'sticker') {
                        throw $e;
                    }
                    $row->update(['delivery_status' => 'failed', 'error' => ['message' => $e->getMessage()]]);
                    report($e);
                }
            }
        }

        return $logged;
    }

    /** @return string id para messages.wa_message_id (el número de Telegram se repite entre chats) */
    private function sendTelegram(array $payload): string
    {
        $method = $payload['method'];
        $params = array_diff_key($payload, ['method' => 1]);

        try {
            $sent = $this->telegram->call($method, $params);
        } catch (TelegramException $e) {
            $sent = match (true) {
                $e->isFormatError() => $this->telegram->call($method, TelegramFormat::plain($params)),
                $method === 'sendAnimation' && ! $e->isBlocked() => $this->telegram->call('sendMessage', TelegramFormat::withoutAnimation($params)),
                default => throw $e,
            };
        }

        return 'tg.out.'.$params['chat_id'].'.'.$sent['message_id'];
    }
}

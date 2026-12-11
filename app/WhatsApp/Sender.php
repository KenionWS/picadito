<?php

namespace App\WhatsApp;

use App\Bot\OutboundMessage;
use App\Models\Message;
use App\Models\User;

/**
 * Manda mensajes por la Cloud API y loguea cada saliente en messages.
 * A los usuarios de test (simulador) no les manda nada: solo los loguea.
 */
class Sender
{
    public function __construct(private WhatsAppClient $client) {}

    /**
     * @param  OutboundMessage[]  $messages
     * @return Message[]
     */
    public function send(User $user, array $messages, ?string $intent = null, ?int $playId = null,
        string $sentBy = 'bot', ?int $adminUserId = null): array
    {
        $logged = [];

        foreach ($messages as $outbound) {
            $payload = $outbound->toCloudApi($user->wa_id);

            $row = Message::create([
                'user_id' => $user->id,
                'direction' => 'out',
                'type' => $outbound->messageType(),
                'body' => $outbound->body,
                'payload' => $payload,
                'sent_by' => $sentBy,
                'admin_user_id' => $adminUserId,
                'play_id' => $playId,
                'intent' => $intent,
                'delivery_status' => 'queued',
            ]);

            if ($user->is_test) {
                $row->update(['delivery_status' => 'sent']);
            } else {
                try {
                    $row->update(['wa_message_id' => $this->client->send($payload), 'delivery_status' => 'sent']);
                } catch (WhatsAppException $e) {
                    $row->update(['delivery_status' => 'failed', 'error' => ['message' => $e->getMessage()] + $e->details]);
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

            $logged[] = $row;
        }

        return $logged;
    }
}

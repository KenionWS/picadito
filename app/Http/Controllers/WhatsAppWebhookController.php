<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessInboundMessage;
use App\Models\Message;
use App\Models\User;
use App\WhatsApp\WebhookParser;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * GET: verificación del webhook. POST: guarda cada mensaje crudo en messages, encola el procesamiento
 * y responde 200 enseguida (Meta reintenta si tarda). La firma la valida VerifyWhatsAppSignature.
 */
class WhatsAppWebhookController extends Controller
{
    public function verify(Request $request): Response
    {
        $token = (string) config('whatsapp.verify_token');

        if ($request->query('hub_mode') === 'subscribe' && $token !== '' && hash_equals($token, (string) $request->query('hub_verify_token'))) {
            return response((string) $request->query('hub_challenge'), 200)->header('Content-Type', 'text/plain');
        }

        return response('Forbidden', 403);
    }

    public function receive(Request $request, WebhookParser $parser): Response
    {
        $payload = $request->json()->all();

        foreach ($parser->messages($payload) as $in) {
            $this->storeInbound($in);
        }

        foreach ($parser->statuses($payload) as $status) {
            $this->applyStatus($status);
        }

        return response('OK', 200);
    }

    private function storeInbound(array $in): void
    {
        // Idempotencia: si Meta reenvía el webhook, el wa_message_id ya está y se ignora.
        if (Message::where('wa_message_id', $in['wa_message_id'])->exists()) {
            return;
        }

        $user = User::firstOrCreate(['wa_id' => $in['wa_id']], ['profile_name' => $in['profile_name']]);
        $user->profile_name = $in['profile_name'] ?? $user->profile_name;
        $user->last_inbound_at = now();
        $user->save();

        try {
            $message = Message::create([
                'user_id' => $user->id,
                'direction' => 'in',
                'wa_message_id' => $in['wa_message_id'],
                'type' => $in['type'],
                'body' => $in['body'],
                'payload' => $in['payload'],
                'sent_by' => 'user',
            ]);
        } catch (UniqueConstraintViolationException) {
            return; // llegó duplicado en paralelo
        }

        // En hosting compartido no hay worker: se procesa en este mismo request, después de responderle 200 a Meta.
        if (config('bocho.inbound_mode') === 'after_response') {
            ProcessInboundMessage::dispatchAfterResponse($message->id, inline: true);
        } else {
            ProcessInboundMessage::dispatch($message->id);
        }
    }

    private const STATUS_ORDER = ['queued' => 0, 'sent' => 1, 'delivered' => 2, 'read' => 3];

    private function applyStatus(array $status): void
    {
        $message = Message::where('wa_message_id', $status['wa_message_id'])->where('direction', 'out')->first();
        if (! $message) {
            return;
        }

        // Meta informa si ese mensaje se cobra; viene en algunos de los estados, no en todos.
        if (isset($status['pricing']['billable'])) {
            $message->update(['billable' => (bool) $status['pricing']['billable'], 'pricing_category' => $status['pricing']['category'] ?? null]);
        }

        $new = $status['status'];
        if ($new === 'failed') {
            $message->update(['delivery_status' => 'failed', 'error' => $status['errors']]);

            return;
        }

        // Los webhooks de estado pueden llegar desordenados: solo se avanza (sent → delivered → read).
        $current = self::STATUS_ORDER[$message->delivery_status] ?? -1;
        if (isset(self::STATUS_ORDER[$new]) && self::STATUS_ORDER[$new] > $current) {
            $message->update(['delivery_status' => $new]);
        }
    }
}

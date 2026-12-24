<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessInboundMessage;
use App\Models\Message;
use App\Models\Source;
use App\Models\User;
use App\Telegram\TelegramLinker;
use App\Telegram\TelegramUpdate;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Webhook de Telegram: guarda el mensaje y lo procesa igual que uno de WhatsApp. Responde 200 enseguida, porque
 * Telegram reintenta si tarda. La clave la valida VerifyTelegramSecret.
 */
class TelegramWebhookController extends Controller
{
    public function receive(Request $request, TelegramLinker $linker): JsonResponse
    {
        $raw = $request->json()->all();
        $update = TelegramUpdate::parse($raw);

        if ($update && ! Message::where('wa_message_id', $update->messageId)->exists()) {
            $this->store($update, $raw, $linker);
        }

        // Un botón queda "cargando" hasta que se contesta: se aprovecha la respuesta del webhook para hacerlo.
        return response()->json($update?->callbackId
            ? ['method' => 'answerCallbackQuery', 'callback_query_id' => $update->callbackId]
            : ['ok' => true]);
    }

    private function store(TelegramUpdate $update, array $raw, TelegramLinker $linker): void
    {
        $input = $update->input;
        $user = null;

        if ($update->linkToken !== null) {
            $user = $linker->link($update->linkToken, $update->telegramId);
            // Quien todavía no eligió nombre sigue con la bienvenida; el resto ve la confirmación.
            $input = match (true) {
                $user === null => 'TELEGRAM VENCIDO',
                $user->status === 'onboarding' => 'JUGAR',
                default => trim('TELEGRAM LISTO '.mb_strtoupper((string) $update->linkTo)),
            };
            unset($raw['message']['text'], $raw['message']['entities']); // el link personal no queda guardado
        }

        $user ??= User::firstOrCreate(['telegram_id' => $update->telegramId], ['profile_name' => $update->profileName]);
        if ($update->source !== null && $user->wasRecentlyCreated) {
            $user->source_id = Source::byCode($update->source)?->id; // quien ya estaba no es de ese lugar
        }
        $user->profile_name = $update->profileName ?? $user->profile_name;
        $user->last_inbound_at = now();
        $user->telegram_blocked = false;
        $user->save();

        try {
            $message = Message::create([
                'user_id' => $user->id,
                'direction' => 'in',
                'channel' => 'telegram',
                'wa_message_id' => $update->messageId,
                'type' => $update->type,
                'body' => $update->body,
                'payload' => ['bot_input' => $input, 'bot_command' => $update->command, 'update' => $raw],
                'sent_by' => 'user',
            ]);
        } catch (UniqueConstraintViolationException) {
            return; // llegó duplicado en paralelo
        }

        ProcessInboundMessage::start($message->id);
    }
}

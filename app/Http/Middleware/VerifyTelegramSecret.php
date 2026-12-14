<?php

namespace App\Http\Middleware;

use App\Telegram\TelegramBot;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/** Valida X-Telegram-Bot-Api-Secret-Token, que Telegram repite en cada webhook. Si no valida: 401 y log. */
class VerifyTelegramSecret
{
    public function handle(Request $request, Closure $next): Response
    {
        $header = (string) $request->header('X-Telegram-Bot-Api-Secret-Token', '');

        if (! TelegramBot::hasToken() || ! hash_equals(TelegramBot::webhookSecret(), $header)) {
            Log::warning('Webhook de Telegram con clave inválida', ['ip' => $request->ip(), 'has_header' => $header !== '']);

            return response('Invalid secret', 401);
        }

        return $next($request);
    }
}

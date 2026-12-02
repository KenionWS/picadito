<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/** Valida X-Hub-Signature-256 (HMAC-SHA256 del cuerpo crudo con el app secret). Si no valida: 401 y log. */
class VerifyWhatsAppSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) config('whatsapp.app_secret');
        $header = (string) $request->header('X-Hub-Signature-256', '');
        $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $secret);

        if ($secret === '' || ! hash_equals($expected, $header)) {
            Log::warning('Webhook de WhatsApp con firma inválida', ['ip' => $request->ip(), 'has_header' => $header !== '']);

            return response('Invalid signature', 401);
        }

        return $next($request);
    }
}

<?php

use App\Http\Middleware\EnsureAdminRole;
use App\Http\Middleware\VerifyTelegramSecret;
use App\Http\Middleware\VerifyWhatsAppSignature;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Los webhooks no mandan token CSRF: Meta firma con X-Hub-Signature-256 y Telegram manda su clave.
        $middleware->validateCsrfTokens(except: ['webhook/whatsapp', 'webhook/telegram']);
        $middleware->redirectGuestsTo(fn () => route('admin.login'));
        $middleware->redirectUsersTo(fn () => route('admin.challenge'));
        $middleware->alias(['wa.signature' => VerifyWhatsAppSignature::class, 'telegram.secret' => VerifyTelegramSecret::class, 'admin.role' => EnsureAdminRole::class]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();

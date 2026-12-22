<?php

namespace App\Providers;

use App\Http\Controllers\DuelController;
use App\Support\BotTexts;
use App\Support\GameClock;
use App\Support\Settings;
use App\Telegram\HttpTelegramClient;
use App\Telegram\TelegramClient;
use App\WhatsApp\CloudApiClient;
use App\WhatsApp\WhatsAppClient;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // scoped: una instancia por request o por job de la cola, así los cambios del admin
        // (textos, settings) se ven en el próximo mensaje sin reiniciar el worker.
        $this->app->scoped(Settings::class);
        $this->app->scoped(BotTexts::class);
        $this->app->scoped(GameClock::class);

        $this->app->bind(WhatsAppClient::class, CloudApiClient::class);
        $this->app->bind(TelegramClient::class, HttpTelegramClient::class);
    }

    public function boot(): void
    {
        // En producción todo va por HTTPS (Meta exige HTTPS para el webhook y el login del admin
        // no tiene que viajar en claro), aunque el hosting termine el TLS antes de PHP.
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        // La página de un duelo pregunta seguido si jugó el otro. Va por navegador: con datos móviles, mucha gente comparte la IP.
        RateLimiter::for('duels', fn (Request $request) => Limit::perMinute(120)->by($request->cookie(DuelController::COOKIE) ?: $request->ip()));
    }
}

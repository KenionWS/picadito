<?php

namespace App\Providers;

use App\Support\BotTexts;
use App\Support\GameClock;
use App\Support\Settings;
use App\WhatsApp\CloudApiClient;
use App\WhatsApp\WhatsAppClient;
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
    }

    public function boot(): void
    {
        //
    }
}

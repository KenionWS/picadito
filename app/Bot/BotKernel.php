<?php

namespace App\Bot;

use App\Games\GameEngine;
use App\Models\User;
use App\Models\UserSession;
use App\Support\BotTexts;
use App\Support\Settings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Entrada del bot para un mensaje ya guardado. Aplica las reglas generales (bloqueo, baja, pausa,
 * mantenimiento, anti-spam, tipos no soportados) y después actúa como Router: onboarding,
 * jugada de la partida en curso o comando.
 */
class BotKernel
{
    public function __construct(
        private Settings $settings,
        private BotTexts $texts,
        private Onboarding $onboarding,
        private CommandRouter $router,
        private GameEngine $engine,
        private BotUi $ui,
    ) {}

    public function handle(User $user, Inbound $inbound): BotReply
    {
        $command = $this->router->resolve($inbound->input);

        if ($user->status === 'blocked') {
            return BotReply::none('blocked');
        }

        if ($user->status === 'unsubscribed') {
            return $command === 'alta' ? $this->router->resubscribe($user) : BotReply::none('unsubscribed');
        }

        if ($user->bot_paused) {
            return BotReply::none('bot_paused'); // lo atiende el admin
        }

        if ($this->settings->get('bot_global_pause')) {
            return BotReply::text((string) $this->settings->get('maintenance_text'), 'maintenance');
        }

        if ($this->isSpamming($user)) {
            return BotReply::none('spam');
        }

        if (! $inbound->isSupported()) {
            return BotReply::text($this->texts->get('only_text'), 'unsupported');
        }

        // BAJA respeta el opt-out siempre, también en el onboarding o en medio de una partida.
        if ($command === 'baja') {
            return $this->router->dispatch($user, 'baja');
        }

        $session = UserSession::firstOrCreate(['user_id' => $user->id], ['state' => 'idle']);

        if ($user->status === 'onboarding') {
            return $this->onboarding->handle($user, $session, $inbound);
        }

        if ($session->state === 'in_game') {
            if ($command === 'menu') {
                $session->set('idle');

                return new BotReply([$this->ui->menu($this->texts->get('menu_from_game'))], 'menu');
            }
            if ($command !== 'reglas' && $command !== 'ayuda') {
                $reply = $this->engine->move($user, $session, $inbound->input);
                if ($reply) {
                    return $reply;
                }
            }
        }

        return $this->router->dispatch($user, $command);
    }

    /** Más de N mensajes por minuto del mismo usuario: se ignoran por 60 s. */
    private function isSpamming(User $user): bool
    {
        $blockKey = 'picadito:spam-block:'.$user->id;
        if (Cache::has($blockKey)) {
            return true;
        }

        $key = 'picadito:inbound:'.$user->id;
        RateLimiter::hit($key, 60);

        if (RateLimiter::attempts($key) > config('whatsapp.spam_max_per_minute')) {
            Cache::put($blockKey, true, config('whatsapp.spam_block_seconds'));
            RateLimiter::clear($key);

            return true;
        }

        return false;
    }
}

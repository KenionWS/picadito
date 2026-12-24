<?php

namespace App\Telegram;

use App\Models\Duel;
use App\Models\League;
use App\Models\Source;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Support\Str;

/** Estado del bot de Telegram y sus links (t.me/<bot>?start=...). */
class TelegramBot
{
    public function __construct(private Settings $settings) {}

    public static function hasToken(): bool
    {
        return (string) config('telegram.token') !== '';
    }

    /** Conectado: hay token y ya se corrió telegram:setup. */
    public function enabled(): bool
    {
        return self::hasToken() && $this->username() !== '';
    }

    public function username(): string
    {
        return (string) $this->settings->get('telegram_bot_username', '');
    }

    public function link(?string $start = null): string
    {
        return 'https://t.me/'.$this->username().($start ? '?start='.$start : '');
    }

    /** Para jugar el del día, anotando de dónde viene. */
    public function playLink(?Source $source): string
    {
        return $this->link($source ? TelegramUpdate::sourceStart($source->code) : 'jugar');
    }

    /** Link para compartir: abre directo el juego extra que toque ese día. */
    public function extraLink(): string
    {
        return $this->link(TelegramUpdate::START_EXTRA);
    }

    /** Link para entrar a una liga. */
    public function leagueLink(League $league): string
    {
        return $this->link(TelegramUpdate::leagueStart($league->code));
    }

    /** @param  ?int  $seat  el lugar que ya ocupa en el navegador, para seguir en Telegram */
    public function duelLink(Duel $duel, ?int $seat = null): string
    {
        return $this->link(TelegramUpdate::duelStart($duel->code, $seat === null ? null : $duel->seatKey($seat)));
    }

    /** @param  ?int  $number  el desafío de hoy, si lo está retando con su resultado */
    public function referralLink(User $user, ?int $number = null): string
    {
        return $this->link(TelegramUpdate::referralStart($user->referral_code, $number));
    }

    /**
     * Link personal para seguir en Telegram con la misma cuenta. Sirve una sola vez. No usa el referral_code, que
     * es público: con él cualquiera que haya recibido una invitación podría quedarse con la cuenta.
     *
     * @param  'ranking'|'extra'|null  $to  qué se abre al entrar
     */
    public function personalLink(User $user, ?string $to = null): string
    {
        if (! $user->telegram_link_token) {
            $user->update(['telegram_link_token' => Str::random(40)]);
        }

        return $this->link(TelegramUpdate::linkStart($user->telegram_link_token, $to));
    }

    /** Si corresponde ofrecerle el botón para seguir en Telegram. */
    public function shouldInvite(User $user): bool
    {
        return $this->invites() && $user->telegram_id === null;
    }

    /** Está prendido en Configuración llevar gente de WhatsApp a Telegram. */
    public function invites(): bool
    {
        return $this->enabled() && (bool) $this->settings->get('telegram_invite_enabled', true);
    }

    /** Los jugadores nuevos entran solo por Telegram; por WhatsApp siguen los que ya jugaban ahí. */
    public function onlyForNewPlayers(): bool
    {
        return $this->enabled() && ! $this->settings->get('whatsapp_new_players', false);
    }

    /** Lo manda Telegram en cada webhook para probar que es él. Sale del token: no hay otra clave que cargar. */
    public static function webhookSecret(): string
    {
        return hash_hmac('sha256', 'bocho-telegram-webhook', (string) config('telegram.token'));
    }
}

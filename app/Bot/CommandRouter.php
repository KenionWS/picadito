<?php

namespace App\Bot;

use App\Duels\Duels;
use App\Games\GameEngine;
use App\Models\User;
use App\Support\BotTexts;
use App\Support\Settings;
use App\Support\TextNormalizer;
use App\Telegram\TelegramBot;
use App\Telegram\TelegramUpdate;

/**
 * Comandos fuera de partida. Se aceptan en mayúsculas o minúsculas, con o sin tilde,
 * y los botones mandan como id el mismo comando (JUGAR, RANKING...).
 */
class CommandRouter
{
    private const EXACT = [
        'jugar' => 'jugar', 'arranco' => 'jugar',
        'ranking' => 'ranking', 'semana' => 'semana', 'ranking semanal' => 'semana', 'racha' => 'racha', 'ligas' => 'ligas',
        'liga' => 'ligas', 'mis ligas' => 'ligas', 'liga crear' => 'liga_crear', 'crear liga' => 'liga_crear',
        'ayuda' => 'ayuda', 'menu' => 'menu', 'reglas' => 'reglas', 'como funciona' => 'como_funciona', 'como se juega' => 'como_funciona',
        'baja' => 'baja', 'alta' => 'alta', 'invitar' => 'invitar',
        'resultados no' => 'resultados_no', 'resultados si' => 'resultados_si',
        'ranking telegram' => 'ranking_telegram', 'ranking de telegram' => 'ranking_telegram',
        'telegram' => 'telegram', 'telegram ranking' => 'telegram_ranking', 'telegram extra' => 'telegram_extra',
        'telegram listo' => 'telegram_listo', 'telegram listo ranking' => 'telegram_listo_ranking', 'telegram listo extra' => 'telegram_listo_extra', 'telegram vencido' => 'telegram_vencido',
        'avisos no' => 'avisos_no', 'avisos si' => 'avisos_si',
    ];

    private const PREFIX = [
        'jugar ' => 'jugar', 'liga crear ' => 'liga_crear', 'liga ' => 'liga', 'alias ' => 'alias',
    ];

    /** Se usan solo en Telegram (App\Telegram\Leagues). */
    public const LEAGUES = ['ligas', 'liga', 'liga_crear'];

    /** Comandos que se resuelven en próximos pasos del orden de implementación. */
    private const COMING_SOON = ['alias'];

    public function __construct(
        private Settings $settings,
        private BotTexts $texts,
        private GameEngine $engine,
        private BotUi $ui,
        private RankingReplies $rankings,
        private TelegramBot $telegram,
    ) {}

    public function resolve(string $input): ?string
    {
        $normalized = TextNormalizer::normalize($input);

        // Alias de comando cargados desde el admin ("jugar hoy" => JUGAR).
        foreach ((array) $this->settings->get('command_aliases', []) as $phrase => $target) {
            if (TextNormalizer::normalize((string) $phrase) === $normalized) {
                $normalized = TextNormalizer::normalize((string) $target);
                break;
            }
        }

        if (isset(self::EXACT[$normalized])) {
            return self::EXACT[$normalized];
        }

        foreach (self::PREFIX as $prefix => $command) {
            if (str_starts_with($normalized, $prefix)) {
                return $command;
            }
        }

        return null;
    }

    /** Si el texto es un comando entero, y no algo que empieza igual ("liga de los jueves"). */
    public function isExact(string $input): bool
    {
        return isset(self::EXACT[TextNormalizer::normalize($input)]);
    }

    public function dispatch(User $user, ?string $command): BotReply
    {
        if (in_array($command, self::COMING_SOON, true) || (in_array($command, self::LEAGUES, true) && ! $this->telegram->enabled())) {
            return BotReply::text($this->texts->get('coming_soon'), $command);
        }
        if (in_array($command, ['telegram', 'telegram_extra'], true) && ! $this->telegram->enabled()) {
            $command = null;
        }
        if ($command === 'telegram_ranking' && ! $this->telegram->enabled()) {
            $command = 'ranking';
        }

        return match ($command) {
            'jugar' => $this->engine->play($user),
            'ranking' => $this->rankings->daily($user),
            'ranking_telegram' => $this->rankings->telegram($user),
            'semana' => $this->rankings->weekly($user),
            'menu' => new BotReply([$this->ui->menu()], 'menu'),
            'ayuda' => BotReply::text($this->texts->get('help', ['schedule' => $this->ui->schedule()])
                .($user->channel() === 'telegram' ? "\n\n".$this->texts->get('extras_help')."\n".implode("\n", array_map(fn ($rules) => $this->texts->get($rules::TEXTS.'help'), Duels::GAMES)) : ''), 'ayuda'),
            'como_funciona' => BotReply::text($this->ui->howItWorks(), 'como_funciona'),
            'reglas' => $this->engine->rules($user),
            'racha' => BotReply::text($this->texts->get('streak', [
                'current' => $user->current_streak, 'current_days' => BotUi::days($user->current_streak),
                'best' => $user->best_streak, 'best_days' => BotUi::days($user->best_streak),
            ]), 'racha'),
            'invitar' => new BotReply([$this->ui->invitation($user)], 'invitar'),
            'ligas', 'liga', 'liga_crear' => BotReply::text($user->telegram_id
                ? $this->texts->get('leagues_on_telegram', ['link' => $this->telegram->link(TelegramUpdate::START_LEAGUES)])
                : $this->texts->get('leagues_whatsapp', ['link' => $this->telegram->personalLink($user)]), 'ligas'),
            'telegram' => BotReply::text($user->telegram_id
                ? $this->texts->get('telegram_already', ['link' => $this->telegram->link()])
                : $this->texts->get('telegram_link', ['link' => $this->telegram->personalLink($user)]), 'telegram'),
            'telegram_ranking' => BotReply::text($user->telegram_id
                ? $this->texts->get('telegram_already', ['link' => $this->telegram->link('ranking')])
                : $this->texts->get('telegram_ranking', ['link' => $this->telegram->personalLink($user, 'ranking')]), 'telegram'),
            'telegram_extra' => BotReply::text($user->telegram_id
                ? $this->texts->get('telegram_already', ['link' => $this->telegram->extraLink()])
                : $this->texts->get('telegram_extra', ['link' => $this->telegram->personalLink($user, 'extra')]), 'telegram'),
            'telegram_listo_ranking' => $user->telegram_id
                ? $this->rankings->daily($user)->prepend(OutboundMessage::text($this->texts->get('telegram_linked', ['alias' => $user->displayName()])))
                : $this->dispatch($user, 'telegram'),
            'telegram_listo' => $user->telegram_id ? $this->telegramLinked($user) : $this->dispatch($user, 'telegram'),
            'telegram_vencido' => BotReply::text($this->texts->get('telegram_expired'), 'telegram_expired'),
            'baja' => $this->unsubscribe($user),
            'alta' => $this->resubscribe($user),
            'resultados_no' => $this->setNotify($user, false),
            'resultados_si' => $this->setNotify($user, true),
            'avisos_no' => $this->setDailyNotice($user, false),
            'avisos_si' => $this->setDailyNotice($user, true),
            default => new BotReply([$this->ui->menu($this->texts->get('unknown_input'))], 'unknown', false),
        };
    }

    public function resubscribe(User $user): BotReply
    {
        $user->update(['status' => $user->alias ? 'active' : 'onboarding']);

        return BotReply::text($this->texts->get('resubscribed'), 'alta');
    }

    private function telegramLinked(User $user): BotReply
    {
        $body = $this->texts->get('telegram_linked', ['alias' => $user->displayName()]);

        return new BotReply([OutboundMessage::buttons($body, ['JUGAR' => $this->texts->get('btn_play')] + $this->ui->extraButton($user))], 'telegram_linked');
    }

    private function unsubscribe(User $user): BotReply
    {
        $user->update(['status' => 'unsubscribed']);
        $user->session?->set('idle');

        return BotReply::text($this->texts->get('unsubscribed'), 'baja');
    }

    private function setDailyNotice(User $user, bool $on): BotReply
    {
        $user->update(['notify_daily' => $on]);

        return BotReply::text($this->texts->get($on ? 'notices_on' : 'notices_off'), $on ? 'avisos_si' : 'avisos_no');
    }

    private function setNotify(User $user, bool $on): BotReply
    {
        $user->update(['notify_results' => $on]);

        return BotReply::text($this->texts->get($on ? 'results_on' : 'results_off'), $on ? 'resultados_si' : 'resultados_no');
    }
}

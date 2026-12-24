<?php

namespace App\Bot;

use App\Games\GameEngine;
use App\Models\User;
use App\Models\UserSession;
use App\Support\BotTexts;
use App\Support\Settings;
use App\Support\TextNormalizer;
use App\Telegram\DuelTable;
use App\Telegram\Leagues;

/**
 * Primer contacto de un número nuevo: bienvenida → alias → arranca el juego del día.
 * Estados de sesión: (idle) → onboarding_welcome → setting_alias → idle/in_game.
 */
class Onboarding
{
    public function __construct(
        private BotTexts $texts,
        private Settings $settings,
        private AliasValidator $aliases,
        private GameEngine $engine,
        private BotUi $ui,
        private Stickers $stickers,
        private Leagues $leagues,
        private DuelTable $duels,
    ) {}

    public function handle(User $user, UserSession $session, Inbound $inbound): BotReply
    {
        $normalized = TextNormalizer::normalize($inbound->input);

        // Entró por el link del juego extra o de una liga de Telegram: primero elige nombre y después sigue con eso.
        if ($inbound->command && $normalized === 'extra') {
            return $this->welcome($user, $session, $normalized, ['extra' => true]);
        }
        if ($inbound->command && $code = Leagues::codeFrom($inbound->input)) {
            $league = $this->leagues->find($code);
            if ($league && ! $user->referred_by_user_id) {
                $user->update(['referred_by_user_id' => $league->owner_user_id]); // el link es de la liga: cuenta para quien la maneja
            }

            return $this->welcome($user, $session, $normalized, $league ? ['league' => $code] : null)->prepend(OutboundMessage::text(
                $league ? $this->texts->get('league_invited', ['league' => $league->name]) : $this->texts->get('league_not_found')));
        }

        if ($inbound->command && ($invitation = DuelTable::invitation($inbound->input)) && $duel = $this->duels->invited($invitation)) {
            $host = $duel->p0_user_id;
            if ($host && $host !== $user->id && ! $user->referred_by_user_id) {
                $user->update(['referred_by_user_id' => $host]);
            }
            if ($duel->source_id && ! $user->source_id) {
                $user->update(['source_id' => $duel->source_id]); // lo trajo alguien que vino de ahí, o es quien lo armó en la web
            }

            return $this->welcome($user, $session, $normalized, ['duel' => $invitation])->prepend(OutboundMessage::text($this->duels->text($duel->game, 'welcome')));
        }

        return match ($session->state) {
            'setting_alias' => $this->setAlias($user, $session, $inbound, $normalized),
            'onboarding_welcome' => $this->afterWelcome($user, $session, $normalized),
            default => $this->welcome($user, $session, $normalized),
        };
    }

    private function welcome(User $user, UserSession $session, string $normalized, ?array $context = null): BotReply
    {
        $this->saveReferrer($user, $normalized);

        $session->set('onboarding_welcome', $context);

        $welcome = $this->welcomeButtons($this->texts->get('welcome', ['terms_url' => $this->settings->get('terms_url')]));
        $sticker = $this->stickers->message('pensando');

        return new BotReply([...($sticker ? [$sticker] : []), $welcome], 'onboarding_welcome');
    }

    /** "JUGAR R4X9", o "JUGAR R4X9 142" si es el link de un desafío: viene de un link de referido. */
    public function saveReferrer(User $user, string $input): void
    {
        if (preg_match('/^jugar ([a-z0-9]{4,12})(?: \d{1,6})?$/', TextNormalizer::normalize($input), $m) && ! $user->referred_by_user_id) {
            $referrer = User::where('referral_code', mb_strtoupper($m[1]))->where('id', '!=', $user->id)->first();
            if ($referrer) {
                $user->update(['referred_by_user_id' => $referrer->id]);
            }
        }
    }

    private function afterWelcome(User $user, UserSession $session, string $normalized): BotReply
    {
        if ($normalized === 'como funciona') {
            $body = $this->ui->howItWorks();

            return new BotReply([$this->welcomeButtons($body)], 'onboarding_how');
        }

        if (in_array($normalized, ['arranco', 'jugar', 'si', 'dale'], true)) {
            return $this->askAlias($user, $session);
        }

        return new BotReply([$this->welcomeButtons($this->texts->get('welcome_nudge'))], 'onboarding_nudge');
    }

    private function askAlias(User $user, UserSession $session): BotReply
    {
        $session->set('setting_alias', $session->context);
        $profile = trim((string) $user->profile_name);

        if ($profile !== '' && $this->aliases->error($profile, $user) === null) {
            $message = OutboundMessage::buttons($this->texts->get('ask_alias_with_profile'), ['ALIAS_PERFIL' => $profile]);
        } else {
            $message = OutboundMessage::text($this->texts->get('ask_alias'));
        }

        return new BotReply([$message], 'onboarding_ask_alias');
    }

    private function setAlias(User $user, UserSession $session, Inbound $inbound, string $normalized): BotReply
    {
        $alias = $inbound->input === 'ALIAS_PERFIL' ? trim((string) $user->profile_name) : trim(preg_replace('/\s+/u', ' ', $inbound->input));

        if ($error = $this->aliases->error($alias, $user)) {
            return BotReply::text($this->texts->get($error, ['alias' => $alias]), 'onboarding_alias_invalid');
        }

        $user->update(['alias' => $alias, 'status' => 'active', 'accepted_terms_at' => now()]);
        $forExtra = $session->context['extra'] ?? false;
        $league = isset($session->context['league']) ? $this->leagues->find($session->context['league']) : null;
        $duel = $session->context['duel'] ?? null;
        $session->set('idle');

        if ($duel) {
            return $this->duels->welcome($user, $duel);
        }
        if ($league) {
            return new BotReply($this->leagues->join($user, $league)->messages, 'onboarding_done');
        }
        if ($forExtra && $extra = $this->ui->extraButton($user)) {
            return new BotReply([OutboundMessage::buttons($this->texts->get('alias_ok_extra', ['alias' => $alias]),
                $extra + ['JUGAR' => $this->texts->get('btn_play')])], 'onboarding_done');
        }

        $game = $this->engine->play($user);

        return new BotReply(
            [OutboundMessage::text($this->texts->get('alias_ok', ['alias' => $alias])), ...$game->messages],
            'onboarding_done', true, $game->playId,
        );
    }

    private function welcomeButtons(string $body): OutboundMessage
    {
        return OutboundMessage::buttons($body, [
            'ARRANCO' => $this->texts->get('btn_start'),
            'COMO FUNCIONA' => $this->texts->get('btn_how'),
        ]);
    }
}

<?php

namespace App\Bot;

use App\Games\GameEngine;
use App\Models\User;
use App\Models\UserSession;
use App\Support\BotTexts;
use App\Support\GameClock;
use App\Support\Settings;
use App\Telegram\CloseUp;
use App\Telegram\ColorTubes;
use App\Telegram\CommonWord;
use App\Telegram\DailyExtra;
use App\Telegram\DuelTable;
use App\Telegram\Leagues;
use App\Telegram\LightsOut;
use App\Telegram\LittlePath;
use App\Telegram\Minesweeper;
use App\Telegram\PhotoFlash;
use App\Telegram\PuzzleFlow;
use App\Telegram\Rivals;
use App\Telegram\TelegramBot;
use App\Telegram\WhoLies;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Entrada del bot para un mensaje ya guardado. Aplica las reglas generales (bloqueo, baja, pausa,
 * mantenimiento, anti-spam, tipos no soportados) y después actúa como Router: onboarding,
 * jugada de la partida en curso o comando.
 */
class BotKernel
{
    /** Intents de las respuestas que cierran un juego. */
    private const FINISHED = ['play_finished', 'photo_finished', 'mines_finished', 'lights_finished', 'tubes_finished',
        'common_finished', 'liar_finished', 'zoom_finished', 'path_finished'];

    /** Se respetan siempre. */
    private const OPT_OUT = ['baja', 'avisos_no', 'resultados_no'];

    /** A quien no puede jugar por WhatsApp, cuántas veces por día se le contesta con el link: cada respuesta se cobra. */
    private const TELEGRAM_ONLY_REPLIES = 3;

    public function __construct(
        private Settings $settings,
        private BotTexts $texts,
        private Onboarding $onboarding,
        private CommandRouter $router,
        private GameEngine $engine,
        private BotUi $ui,
        private GameClock $clock,
        private PhotoFlash $photos,
        private Minesweeper $mines,
        private LightsOut $lights,
        private ColorTubes $tubes,
        private CommonWord $common,
        private WhoLies $liar,
        private CloseUp $zoom,
        private LittlePath $path,
        private DailyExtra $extra,
        private TelegramBot $telegram,
        private Leagues $leagues,
        private Rivals $rivals,
        private DuelTable $duels,
    ) {}

    public function handle(User $user, Inbound $inbound): BotReply
    {
        if ($inbound->channel === 'telegram' && $inbound->command) {
            $this->rivals->accept($user, $inbound->input);
        }
        $reply = $this->reply($user, $inbound);
        if ($inbound->channel === 'telegram' && in_array($reply->intent, ['play_finished', 'already_played'], true)) {
            $reply = $this->rivals->settle($user, $reply);
        }

        // En Telegram, al terminar cualquier juego ve cómo va en sus ligas.
        return $inbound->channel === 'telegram' && in_array($reply->intent, self::FINISHED, true)
            ? $reply->append(...$this->leagues->afterGame($user))
            : $reply;
    }

    private function reply(User $user, Inbound $inbound): BotReply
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

        $boardTap = $inbound->type === 'button_reply' && (Minesweeper::isTap($inbound->input) || LightsOut::isTap($inbound->input) || ColorTubes::isTap($inbound->input)
            || LittlePath::isTap($inbound->input) || DuelTable::isTap($inbound->input));
        if (! $boardTap && $this->isSpamming($user)) {
            return BotReply::none('spam');
        }

        if ($inbound->channel === 'whatsapp' && ! $user->is_test && ! in_array($command, self::OPT_OUT, true)
            && $this->telegram->onlyForNewPlayers() && ! $user->playedOnWhatsApp()) {
            return $this->telegramOnly($user, $inbound);
        }

        if (! $inbound->isSupported()) {
            return BotReply::text($this->texts->get('only_text'), 'unsupported');
        }

        // Los opt-out se respetan siempre, también en el onboarding, en medio de una partida o en silencio.
        if (in_array($command, self::OPT_OUT, true)) {
            return $this->router->dispatch($user, $command);
        }

        // Tocó un link personal que ya se usó: se le avisa antes de darle la bienvenida como cuenta nueva.
        if ($command === 'telegram_vencido') {
            return $this->router->dispatch($user, $command);
        }

        $session = UserSession::firstOrCreate(['user_id' => $user->id], ['state' => 'idle']);

        if ($user->status === 'onboarding') {
            return $this->onboarding->handle($user, $session, $inbound);
        }

        // Un juego de Telegram espera una respuesta escrita: lo que escriba es eso, salvo que sea un comando o toque un botón.
        $waiting = match ($session->state) {
            PhotoFlash::ANSWERING => $this->photos,
            PuzzleFlow::ANSWERING => ($session->context['game'] ?? '') === CloseUp::CODE ? $this->zoom : $this->common,
            default => null,
        };
        if ($waiting && $inbound->channel === 'telegram' && $inbound->type === 'text'
            && ! $inbound->command && ! $this->router->isExact($inbound->input) && ! $this->extraGame($inbound->input)
            && ($reply = $waiting->typed($user, $session, $inbound->input))) {
            return $reply;
        }

        // Está por crear una liga: lo que escriba es el nombre, salvo que sea un comando o toque otro botón.
        if ($session->state === Leagues::NAMING) {
            $session->set('idle');
            if ($inbound->channel === 'telegram' && $inbound->type === 'text' && ! $inbound->command
                && ! $this->router->isExact($inbound->input) && ! $this->extraGame($inbound->input)) {
                return $this->leagues->create($user, $session, $inbound->input);
            }
        }

        // El tateti 1 vs 1. En WhatsApp se juega desde la web.
        $duel = DuelTable::matches($inbound->input);
        if (($duel && $session->state !== 'in_game') || (($inbound->command || $inbound->type === 'button_reply')
            && ($duel || DuelTable::isTap($inbound->input) || DuelTable::invitation($inbound->input)))) {
            return $inbound->channel === 'telegram'
                ? $this->duels->handle($user, $inbound->input)
                : BotReply::text($this->texts->get('duel_whatsapp', ['link' => route('duels.create')]), 'duel_whatsapp');
        }

        // Los juegos extra de Telegram. Escritos en medio de una partida son una jugada; con el botón o un /comando, no.
        if (($extra = $this->extraGame($inbound->input)) && ($session->state !== 'in_game' || $inbound->command || $inbound->type === 'button_reply')) {
            if ($inbound->channel === 'telegram') {
                return $this->playExtra($user, $extra, $inbound->input);
            }
            $command = 'telegram_extra';
        }

        // Entró por el link personal del juego extra.
        if ($command === 'telegram_listo_extra') {
            return $inbound->channel === 'telegram'
                ? $this->playExtra($user, 'today')->prepend(OutboundMessage::text($this->texts->get('telegram_linked', ['alias' => $user->displayName()])))
                : $this->router->dispatch($user, 'telegram_extra');
        }

        // El ranking de los juegos de Telegram se ve solo ahí. Tampoco es una jugada si vino del botón o de un /comando.
        if ($command === 'ranking_telegram' && ($session->state !== 'in_game' || $inbound->command || $inbound->type === 'button_reply')) {
            if ($inbound->channel === 'telegram') {
                return $this->router->dispatch($user, $command);
            }
            $command = 'telegram_ranking';
        }

        // Las ligas, igual: solo en Telegram. En WhatsApp se explica cómo pasarse.
        if (in_array($command, CommandRouter::LEAGUES, true) && $inbound->channel === 'telegram'
            && ($session->state !== 'in_game' || $inbound->command || $inbound->type === 'button_reply')) {
            return $this->leagues->handle($user, $session, $command, $inbound->input, $inbound->type === 'button_reply');
        }

        // Pasarse a Telegram se contesta siempre. Escrito en medio de una partida es una jugada; tocando el botón, no.
        if (in_array($command, ['telegram', 'telegram_ranking', 'telegram_extra', ...CommandRouter::LEAGUES], true) && ($session->state !== 'in_game' || $inbound->type === 'button_reply')) {
            return $this->router->dispatch($user, $command);
        }

        // El tope es para cuidar los mensajes de Meta: en Telegram no hace falta.
        if ($inbound->channel === 'whatsapp' && $session->state !== 'in_game' && ($quiet = $this->afterGameLimit($user))) {
            return $quiet;
        }

        if ($session->state === 'in_game' && ! $inbound->command) {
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

        // En WhatsApp el ranking se ve en Telegram, para llevar gente ahí.
        if ($command === 'ranking' && $inbound->channel === 'whatsapp' && $this->telegram->invites()) {
            $command = 'telegram_ranking';
        }

        return $this->router->dispatch($user, $command);
    }

    /** Nunca jugó por WhatsApp: se juega en Telegram. El link es personal, así queda con la misma cuenta y quién lo invitó. */
    private function telegramOnly(User $user, Inbound $inbound): BotReply
    {
        $this->onboarding->saveReferrer($user, $inbound->input);

        $key = 'bocho:telegram-only:'.$user->id.':'.$this->clock->gameDay();
        Cache::add($key, 0, now()->addHours(36));
        if (Cache::increment($key) > self::TELEGRAM_ONLY_REPLIES) {
            return BotReply::none('telegram_only_quiet');
        }

        return BotReply::text($user->telegram_id
            ? $this->texts->get('telegram_already', ['link' => $this->telegram->link()])
            : $this->texts->get('telegram_only', ['link' => $this->telegram->personalLink($user)]), 'telegram_only');
    }

    /** @param  string  $game  lo que devuelve extraGame() */
    private function playExtra(User $user, string $game, string $input = ''): BotReply
    {
        if ($game === 'today') {
            $this->extra->today();
            [$game, $input] = [$this->extra->code(), ''];
        }

        return match ($game) {
            'photo' => $this->photos->handle($user, $input),
            'mines' => $this->mines->handle($user, $input),
            'lights' => $this->lights->handle($user, $input),
            'tubes' => $this->tubes->handle($user, $input),
            'common' => $this->common->handle($user, $input),
            'liar' => $this->liar->handle($user, $input),
            'zoom' => $this->zoom->handle($user, $input),
            'path' => $this->path->handle($user, $input),
        };
    }

    /** Un código de DailyExtra::GAMES, 'today' (EXTRA: el que toque hoy) o null si no pide un juego extra. */
    private function extraGame(string $input): ?string
    {
        return match (true) {
            CloseUp::matches($input) => 'zoom', // antes que Foto flash: "foto de cerca" también empieza con foto
            CommonWord::matches($input) => 'common',
            WhoLies::matches($input) => 'liar',
            PhotoFlash::matches($input) => 'photo',
            Minesweeper::matches($input) => 'mines',
            LightsOut::matches($input) => 'lights',
            ColorTubes::matches($input) => 'tubes',
            LittlePath::matches($input) => 'path',
            mb_strtoupper(trim($input)) === 'EXTRA' => 'today',
            default => null,
        };
    }

    /**
     * Ya terminó el juego de hoy: el bot contesta hasta after_game_replies mensajes más, después avisa una vez
     * que se queda callado hasta el próximo juego y deja de responder (el mensaje igual llega a Conversaciones).
     */
    private function afterGameLimit(User $user): ?BotReply
    {
        $limit = (int) $this->settings->get('after_game_replies', 3);
        $day = $this->clock->gameDay();
        if ($limit <= 0 || $user->last_played_day?->toDateString() !== $day) {
            return null;
        }

        $key = self::afterGameKey($user->id, $day);
        Cache::add($key, 0, now()->addHours(36));
        $count = Cache::increment($key);

        if ($count <= $limit) {
            return null;
        }
        if ($count === $limit + 1) {
            return BotReply::text($this->texts->get('quiet_until_next', ['next_in' => $this->clock->timeToNext()]), 'quiet_notice');
        }

        return BotReply::none('quiet');
    }

    public static function afterGameKey(int $userId, string $day): string
    {
        return 'bocho:after-game:'.$userId.':'.$day;
    }

    /** Más de N mensajes por minuto del mismo usuario: se ignoran por 60 s. */
    private function isSpamming(User $user): bool
    {
        $blockKey = 'bocho:spam-block:'.$user->id;
        if (Cache::has($blockKey)) {
            return true;
        }

        $key = 'bocho:inbound:'.$user->id;
        RateLimiter::hit($key, 60);

        if (RateLimiter::attempts($key) > config('whatsapp.spam_max_per_minute')) {
            Cache::put($blockKey, true, config('whatsapp.spam_block_seconds'));
            RateLimiter::clear($key);

            return true;
        }

        return false;
    }
}

<?php

namespace App\Telegram;

use App\Bot\BotReply;
use App\Bot\OutboundMessage;
use App\Models\LightsGame;
use App\Models\MinesGame;
use App\Models\PhotoGame;
use App\Models\User;
use App\Support\BotTexts;
use App\Support\GameClock;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Qué juego extra hay hoy en Telegram: uno por día, por turnos, en el orden de GAMES. Foto flash se saltea si no hay
 * fotos en la fila; los otros se arman solos. Queda fijado la primera vez que alguien lo pide o se le ofrece.
 *
 * Para sumar un juego: agregarlo en GAMES, NAMES y COMMANDS, sus textos (btn_ y extra_tagline.), crear su tablero en today() y atenderlo en BotKernel.
 */
class DailyExtra
{
    /** @var array<string,class-string> modelo con game_day y plays() */
    public const GAMES = ['photo' => PhotoGame::class, 'mines' => MinesGame::class, 'lights' => LightsGame::class];

    /** Para el admin. */
    public const NAMES = ['photo' => '📸 Foto flash', 'mines' => '💣 Buscaminas', 'lights' => '💡 Apagá las luces'];

    private const COMMANDS = ['photo' => 'FOTO', 'mines' => 'BUSCAMINAS', 'lights' => 'LUCES'];

    public function __construct(private BotTexts $texts, private GameClock $clock) {}

    /** El de hoy. Si todavía no hay, lo fija. */
    public function today(): PhotoGame|MinesGame|LightsGame
    {
        if ($game = $this->fixed()) {
            return $game;
        }

        $day = $this->clock->gameDay();
        try {
            switch ($this->next()) {
                case 'photo':
                    $this->queuedPhoto()?->update(['game_day' => $day]);
                    break;
                case 'mines':
                    $board = MinesBoard::generate();
                    MinesGame::create(['game_day' => $day, 'mines' => $board->mines, 'start' => $board->start]);
                    break;
                case 'lights':
                    [$start, $min] = LightsBoard::generate();
                    LightsGame::create(['game_day' => $day, 'start' => $start, 'min_taps' => $min]);
                    break;
            }
        } catch (UniqueConstraintViolationException) {
            // otro pedido en paralelo ya lo fijó
        }

        return $this->fixed();
    }

    /** El de hoy si ya se fijó, o null. */
    public function fixed(): PhotoGame|MinesGame|LightsGame|null
    {
        foreach (self::GAMES as $model) {
            if ($game = $model::whereDate('game_day', $this->clock->gameDay())->first()) {
                return $game;
            }
        }

        return null;
    }

    /** El de hoy, o el que saldría. Solo mira: no fija nada. */
    public function code(): string
    {
        $game = $this->fixed();

        return $game ? array_search($game::class, self::GAMES, true) : $this->next();
    }

    /** Botón para jugarlo: solo a quien está en Telegram y todavía no lo terminó. */
    public function button(User $user): array
    {
        if ($user->channel() !== 'telegram') {
            return [];
        }
        $game = $this->today();

        return $game->plays()->where('user_id', $user->id)->whereNotNull('finished_at')->exists() ? [] : $this->playButton();
    }

    public function playButton(): array
    {
        $code = $this->code();

        return [self::COMMANDS[$code] => $this->texts->get('btn_'.$code)];
    }

    /** "¿Otro juego? Hoy en Telegram: 💣 Buscaminas. Encontrá las minas...". */
    public function invite(): string
    {
        $code = $this->code();

        return $this->texts->get('extra_invite', [
            'game' => $this->texts->get('btn_'.$code), 'tagline' => $this->texts->get('extra_tagline.'.$code),
        ]);
    }

    /** Pidió un juego que hoy no toca: se le ofrece el que sí. */
    public function notToday(User $user, string $code): BotReply
    {
        $button = $this->button($user);
        $text = $this->texts->get($code.'_none');

        return new BotReply([$button ? OutboundMessage::buttons($text, $button) : OutboundMessage::text($text)], $code.'_none');
    }

    /** El que sigue al último que salió. */
    private function next(): string
    {
        $last = [];
        foreach (self::GAMES as $code => $model) {
            $last[$code] = (string) $model::whereDate('game_day', '<', $this->clock->gameDay())->max('game_day');
        }
        $codes = array_keys(self::GAMES);
        $previous = max($last) === '' ? null : array_search(max($last), $last, true);
        $next = $previous === null ? 'photo' : $codes[(array_search($previous, $codes, true) + 1) % count($codes)];

        return $next === 'photo' && ! $this->queuedPhoto() ? 'mines' : $next;
    }

    private function queuedPhoto(): ?PhotoGame
    {
        return PhotoGame::whereNull('game_day')->orderBy('id')->first();
    }
}

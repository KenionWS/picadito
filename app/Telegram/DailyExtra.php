<?php

namespace App\Telegram;

use App\Models\MinesGame;
use App\Models\PhotoGame;
use App\Models\User;
use App\Support\BotTexts;
use App\Support\GameClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Qué juego extra hay hoy en Telegram: uno por día. Si hay fotos en la fila, se turnan Foto flash y Buscaminas;
 * si no, sale Buscaminas, que se arma solo. Queda fijado la primera vez que alguien lo pide o se le ofrece.
 */
class DailyExtra
{
    public function __construct(private BotTexts $texts, private GameClock $clock) {}

    /** El de hoy. Si todavía no hay, lo fija. */
    public function today(): PhotoGame|MinesGame
    {
        if ($game = $this->fixed()) {
            return $game;
        }

        $day = $this->clock->gameDay();
        try {
            if ($photo = $this->nextPhoto()) {
                PhotoGame::whereKey($photo->id)->whereNull('game_day')->update(['game_day' => $day]);
            } else {
                $board = MinesBoard::generate();
                MinesGame::create(['game_day' => $day, 'mines' => $board->mines, 'start' => $board->start]);
            }
        } catch (UniqueConstraintViolationException) {
            // otro pedido en paralelo ya lo fijó
        }

        return $this->fixed();
    }

    /** El de hoy si ya se fijó, o null. */
    public function fixed(): PhotoGame|MinesGame|null
    {
        $day = $this->clock->gameDay();

        return PhotoGame::whereDate('game_day', $day)->first() ?? MinesGame::whereDate('game_day', $day)->first();
    }

    /** 'photo' o 'mines': el de hoy, o el que saldría. Solo mira: no fija nada. */
    public function code(): string
    {
        $game = $this->fixed() ?? $this->nextPhoto();

        return $game instanceof PhotoGame ? 'photo' : 'mines';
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
        return $this->code() === 'photo'
            ? ['FOTO' => $this->texts->get('btn_photo')]
            : ['BUSCAMINAS' => $this->texts->get('btn_mines')];
    }

    /** La foto que le tocaría a hoy: ninguna si ayer ya hubo foto. */
    private function nextPhoto(): ?PhotoGame
    {
        $yesterday = CarbonImmutable::parse($this->clock->gameDay())->subDay()->toDateString();

        return PhotoGame::whereDate('game_day', $yesterday)->exists() ? null : PhotoGame::whereNull('game_day')->orderBy('id')->first();
    }
}

<?php

namespace App\Http\Controllers;

use App\Admin\Sources;
use App\Bot\BotUi;
use App\Games\ChallengePublisher;
use App\Models\DailyChallenge;
use App\Models\GameType;
use App\Support\BotTexts;
use App\Support\GameClock;
use App\Telegram\TelegramBot;
use Illuminate\View\View;

/** Páginas públicas: portada con los links para jugar, términos y política de privacidad. */
class PublicPageController extends Controller
{
    public function __construct(private Sources $sources) {}

    /** Portada: el juego de hoy y la lista de juegos (sin días fijos: el admin puede cambiar el de cada día). */
    public function home(GameClock $clock, ChallengePublisher $publisher, BotTexts $texts, TelegramBot $telegram): View
    {
        $today = $clock->gameDay();
        $todayGame = DailyChallenge::with('gameType')->whereDate('game_day', $today)->where('status', '!=', 'voided')->first()?->gameType
            ?? $publisher->gameTypeFor($today);

        $games = GameType::where('is_active', true)->orderBy('id')->get()->map(function (GameType $game) use ($texts) {
            $tagline = $texts->get('game_tagline.'.$game->code);

            return [
                'code' => $game->code,
                'name' => $game->name,
                'emoji' => $game->emoji,
                'tagline' => $tagline === 'game_tagline.'.$game->code ? '' : mb_strtoupper(mb_substr($tagline, 0, 1)).mb_substr($tagline, 1).'.',
            ];
        });

        return view('public.home', [
            'games' => $games,
            'todayGame' => $todayGame?->is_active ? $todayGame : null,
        ] + $this->links($telegram));
    }

    public function terms(TelegramBot $telegram): View
    {
        return view('public.terms', [
            'contactEmail' => config('bocho.contact_email'),
        ] + $this->links($telegram));
    }

    public function privacy(TelegramBot $telegram): View
    {
        return view('public.privacy', [
            'contactEmail' => config('bocho.contact_email'),
        ] + $this->links($telegram));
    }

    /** Los botones para jugar. */
    private function links(TelegramBot $telegram): array
    {
        return [
            'playUrl' => BotUi::waLink(),
            'telegramUrl' => $telegram->enabled() ? $telegram->playLink($this->sources->current(request())) : null,
            'telegramOnly' => $telegram->onlyForNewPlayers(),
        ];
    }
}

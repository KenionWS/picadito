<?php

namespace App\Http\Controllers;

use App\Bot\BotUi;
use App\Games\ChallengePublisher;
use App\Models\DailyChallenge;
use App\Models\GameType;
use App\Support\BotTexts;
use App\Support\GameClock;
use Illuminate\View\View;

/** Páginas públicas: portada con el link a WhatsApp, términos y política de privacidad. */
class PublicPageController extends Controller
{
    /** Portada: el juego de hoy y la lista de juegos (sin días fijos: el admin puede cambiar el de cada día). */
    public function home(GameClock $clock, ChallengePublisher $publisher, BotTexts $texts): View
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
            'playUrl' => BotUi::waLink(),
        ]);
    }

    public function terms(): View
    {
        return view('public.terms', [
            'contactEmail' => config('bocho.contact_email'),
            'playUrl' => BotUi::waLink(),
        ]);
    }

    public function privacy(): View
    {
        return view('public.privacy', [
            'contactEmail' => config('bocho.contact_email'),
            'playUrl' => BotUi::waLink(),
        ]);
    }
}

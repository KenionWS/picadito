<?php

namespace App\Http\Controllers;

use App\Admin\Invitations;
use App\Bot\BotUi;
use App\Games\ChallengePublisher;
use App\Models\DailyChallenge;
use App\Models\League;
use App\Models\Play;
use App\Models\User;
use App\Support\BotTexts;
use App\Support\GameClock;
use App\Telegram\TelegramBot;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Las páginas que abre quien recibe una invitación por WhatsApp: el desafío de un jugador (/d/<código>/<número>), la
 * invitación sin desafío (/d/<código>) y la de una liga (/liga/<código>). Muestran quién invita y llevan a jugar.
 */
class InvitationController extends Controller
{
    public function __construct(private TelegramBot $telegram, private Invitations $invitations) {}

    public function challenge(Request $request, GameClock $clock, ChallengePublisher $publisher, BotTexts $texts, string $code, ?int $number = null): View|RedirectResponse
    {
        $user = User::where('referral_code', strtoupper($code))->where('status', '!=', 'blocked')->first();
        if (! $user) {
            return redirect()->route('home');
        }

        $today = $clock->gameDay();
        $play = $number === null ? null : Play::with('challenge.gameType')->where('user_id', $user->id)->whereIn('status', ['won', 'lost'])
            ->whereHas('challenge', fn ($q) => $q->where('number', $number)->where('status', '!=', 'voided'))->first();
        $todayGame = DailyChallenge::with('gameType')->whereDate('game_day', $today)->where('status', '!=', 'voided')->first()?->gameType
            ?? $publisher->gameTypeFor($today);
        $game = $play?->challenge->gameType ?? $todayGame;
        $tagline = $game ? $texts->get('game_tagline.'.$game->code) : '';

        $isToday = $play?->challenge->game_day->toDateString() === $today;

        $this->invitations->opened($request, 'challenge');

        return view('public.challenge', [
            'name' => $user->alias ?? 'Un amigo', // nunca el teléfono, ni enmascarado
            'play' => $play,
            'isToday' => $isToday,
            'game' => $game,
            'todayGame' => $todayGame,
            'tagline' => $tagline === 'game_tagline.'.$game?->code ? '' : $tagline,
            'kind' => 'challenge',
            // Siempre a Telegram si está conectado: cada charla por WhatsApp se puede cobrar.
            'onTelegram' => $this->telegram->enabled(),
            'playUrl' => $this->telegram->enabled()
                ? $this->telegram->referralLink($user, $isToday ? $number : null)
                : BotUi::waLink('JUGAR '.$user->referral_code),
        ]);
    }

    public function league(Request $request, string $code): View|RedirectResponse
    {
        $league = League::where('code', strtoupper($code))->where('status', 'active')->first();
        if (! $league || ! $this->telegram->enabled()) {
            return redirect()->route('home');
        }

        $this->invitations->opened($request, 'league');

        return view('public.league', [
            'league' => $league,
            'members' => $league->members()->count(),
            'kind' => 'league',
            'telegramUrl' => $this->telegram->leagueLink($league),
        ]);
    }

    /** Lo avisa la página (sendBeacon) cuando tocan el botón para jugar. */
    public function clicked(Request $request, string $kind): Response
    {
        $this->invitations->clicked($request, $kind);

        return response()->noContent();
    }
}

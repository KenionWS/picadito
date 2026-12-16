<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Telegram\TelegramBot;
use Illuminate\Http\RedirectResponse;

/** /t/<token>: el botón "Jugar en Telegram" de la plantilla. Lleva al link personal, o al bot si ya lo usó. */
class TelegramJoinController extends Controller
{
    public function __invoke(string $token, TelegramBot $telegram): RedirectResponse
    {
        if (! $telegram->enabled()) {
            return redirect()->route('home');
        }
        $user = User::where('telegram_link_token', $token)->first();

        return redirect()->away($user ? $telegram->personalLink($user) : $telegram->link('jugar'))
            ->header('Cache-Control', 'no-store');
    }
}

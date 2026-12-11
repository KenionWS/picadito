<?php

namespace App\Http\Controllers;

use App\Bot\BotUi;
use App\Models\ScheduleWeekly;
use Illuminate\View\View;

/** Páginas públicas: portada con el link a WhatsApp, términos y política de privacidad. */
class PublicPageController extends Controller
{
    public function home(): View
    {
        $games = ScheduleWeekly::query()
            ->join('game_types', 'game_types.id', '=', 'schedule_weekly.game_type_id')
            ->orderBy('weekday')
            ->get(['weekday', 'name', 'emoji'])
            ->map(fn ($row) => ['day' => BotUi::WEEKDAYS[$row->weekday] ?? '', 'name' => $row->name, 'emoji' => $row->emoji]);

        return view('public.home', [
            'games' => $games,
            'playUrl' => 'https://wa.me/'.config('whatsapp.public_number').'?text=JUGAR',
        ]);
    }

    public function terms(): View
    {
        return view('public.terms', [
            'contactEmail' => config('bocho.contact_email'),
            'playUrl' => 'https://wa.me/'.config('whatsapp.public_number').'?text=JUGAR',
        ]);
    }

    public function privacy(): View
    {
        return view('public.privacy', [
            'contactEmail' => config('bocho.contact_email'),
            'playUrl' => 'https://wa.me/'.config('whatsapp.public_number').'?text=JUGAR',
        ]);
    }
}

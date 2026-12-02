<?php

namespace App\Bot;

use App\Models\ScheduleWeekly;
use App\Models\User;
use App\Support\BotTexts;

/** Piezas de interfaz reutilizadas: menú, calendario, link para compartir. */
class BotUi
{
    private const WEEKDAYS = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'];

    public function __construct(private BotTexts $texts) {}

    public function menu(?string $body = null): OutboundMessage
    {
        return OutboundMessage::buttons($body ?? $this->texts->get('menu'), [
            'JUGAR' => $this->texts->get('btn_play'),
            'RANKING' => $this->texts->get('btn_ranking'),
            'AYUDA' => $this->texts->get('btn_help'),
        ]);
    }

    public function schedule(): string
    {
        $lines = [$this->texts->get('schedule_header')];
        foreach (ScheduleWeekly::query()->join('game_types', 'game_types.id', '=', 'schedule_weekly.game_type_id')
            ->orderBy('weekday')->get(['weekday', 'name', 'emoji']) as $row) {
            $lines[] = self::WEEKDAYS[$row->weekday].': '.$row->name.' '.$row->emoji;
        }

        return implode("\n", $lines);
    }

    /** https://wa.me/<NUMERO>?text=JUGAR%20<referral_code> */
    public function shareLink(User $user): string
    {
        return 'https://wa.me/'.config('whatsapp.public_number').'?text='.rawurlencode('JUGAR '.$user->referral_code);
    }

    public static function days(int $n): string
    {
        return $n === 1 ? 'día' : 'días';
    }
}

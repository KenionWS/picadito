<?php

namespace App\Bot;

use App\Models\ScheduleWeekly;
use App\Models\User;
use App\Support\BotTexts;
use App\Support\Settings;
use App\Telegram\DailyExtra;
use App\Telegram\TelegramBot;
use Illuminate\Support\Collection;

/** Piezas de interfaz reutilizadas: menú, calendario, link para compartir. */
class BotUi
{
    public const WEEKDAYS = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'];

    private const MEDALS = [1 => '🥇', 2 => '🥈', 3 => '🥉'];

    public function __construct(private BotTexts $texts, private Settings $settings, private TelegramBot $telegram, private DailyExtra $extra) {}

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

    /** "Cómo funciona": las reglas generales y una línea por juego de la semana. */
    public function howItWorks(): string
    {
        return $this->texts->get('how_it_works', [
            'release_hour' => $this->settings->get('release_hour'),
            'schedule' => $this->schedule(),
            'games' => $this->games(),
        ]);
    }

    /** "🔤 *Palabra oculta* (lunes): pedí letras y descubrí la palabra en 4 jugadas", una línea por día. */
    public function games(): string
    {
        $lines = [];
        foreach (ScheduleWeekly::query()->join('game_types', 'game_types.id', '=', 'schedule_weekly.game_type_id')
            ->orderBy('weekday')->get(['weekday', 'code', 'name', 'emoji']) as $row) {
            $tagline = $this->texts->get('game_tagline.'.$row->code);
            $lines[] = trim($row->emoji.' *'.$row->name.'* ('.mb_strtolower(self::WEEKDAYS[$row->weekday]).')')
                .($tagline !== 'game_tagline.'.$row->code ? ': '.$tagline : '');
        }

        return implode("\n", $lines);
    }

    /** Filas de ranking: "🥇 Ana · 100", "4. Juan · 80 👈". */
    public function rankingRows(Collection $rows, string $field, ?User $viewer = null): string
    {
        return self::rows($this->texts, $rows, $field, $viewer);
    }

    public static function rows(BotTexts $texts, Collection $rows, string $field, ?User $viewer = null): string
    {
        return $rows->map(fn ($row) => $texts->get('ranking_row', [
            'medal' => self::MEDALS[$row->position] ?? $row->position.'.',
            'alias' => $row->alias,
            'score' => $row->{$field},
        ]).($viewer && $row->user_id === $viewer->id ? ' 👈' : ''))->implode("\n");
    }

    /** https://wa.me/<NUMERO>?text=<texto> */
    public static function waLink(string $text = 'JUGAR'): string
    {
        return 'https://wa.me/'.preg_replace('/\D/', '', (string) config('whatsapp.public_number')).'?text='.rawurlencode($text);
    }

    /** Link para invitar: el de Telegram si juega ahí o si los nuevos entran solo por ahí; si no, https://wa.me/<NUMERO>?text=JUGAR%20<referral_code> */
    public function shareLink(User $user): string
    {
        if ($this->telegram->onlyForNewPlayers() || ($user->channel() === 'telegram' && $this->telegram->enabled())) {
            return $this->telegram->referralLink($user);
        }

        return self::waLink('JUGAR '.$user->referral_code);
    }

    /** Botón para seguir en Telegram, o nada si no corresponde ofrecerlo. */
    public function telegramButton(User $user): array
    {
        return $this->telegram->shouldInvite($user) ? ['TELEGRAM' => $this->texts->get('btn_telegram')] : [];
    }

    /** Botón del juego extra de hoy, para quien está en Telegram y todavía no lo terminó. */
    public function extraButton(User $user): array
    {
        return $this->extra->button($user);
    }

    /**
     * Invitación a seguir con el juego extra de hoy, para el final del juego del día: a quien todavía no lo terminó,
     * y a quien juega por WhatsApp y no tiene Telegram (el botón le da el link que entra directo a ese juego).
     *
     * @return array{0:string,1:array<string,string>} el texto y el botón, o vacíos si no corresponde
     */
    public function extraInvite(User $user): array
    {
        $button = $this->telegram->shouldInvite($user)
            ? ['TELEGRAM EXTRA' => $this->texts->get('btn_extra_telegram')]
            : $this->extraButton($user);

        return $button ? [$this->extra->invite(), $button] : ['', []];
    }

    /** "En Telegram hay más juegos", para quien juega por WhatsApp y todavía no tiene Telegram. */
    public function telegramTeaser(User $user): string
    {
        return $this->telegram->shouldInvite($user) ? "\n\n".$this->texts->get('telegram_teaser') : '';
    }

    /** Botón de ranking. A quien juega por WhatsApp y todavía no tiene Telegram, lo lleva a verlo allá. */
    public function rankingButton(User $user): array
    {
        return $this->telegram->shouldInvite($user)
            ? ['TELEGRAM RANKING' => $this->texts->get('btn_ranking_telegram')]
            : ['RANKING' => $this->texts->get('btn_ranking')];
    }

    public static function days(int $n): string
    {
        return $n === 1 ? 'día' : 'días';
    }
}

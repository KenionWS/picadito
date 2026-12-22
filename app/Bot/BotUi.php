<?php

namespace App\Bot;

use App\Models\DailyChallenge;
use App\Models\Play;
use App\Models\ScheduleWeekly;
use App\Models\User;
use App\Support\BotTexts;
use App\Support\Settings;
use App\Telegram\DailyExtra;
use App\Telegram\DuelTable;
use App\Telegram\TelegramBot;
use Illuminate\Support\Collection;

/** Piezas de interfaz reutilizadas: menú, calendario, link para compartir. */
class BotUi
{
    public const WEEKDAYS = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'];

    /** Hasta dónde llega el link de un botón. */
    private const MAX_URL = 2000;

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

    /** Abre WhatsApp con el texto escrito para elegir a quién mandárselo. Lo manda la persona, no el bot: Meta no lo cobra. */
    public static function waShareUrl(string $text): string
    {
        // No https://wa.me/?text=: al redirigir acá, rompe los emojis (llegan como �).
        return 'https://api.whatsapp.com/send?text='.rawurlencode($text);
    }

    /**
     * Link para invitar: la página con su resultado en ese desafío (o sin resultado), que lleva a Telegram. Si juega por
     * WhatsApp y los nuevos también pueden, https://wa.me/<NUMERO>?text=JUGAR%20<referral_code>
     */
    public function shareLink(User $user, ?DailyChallenge $challenge = null): string
    {
        if ($this->telegram->onlyForNewPlayers() || ($user->channel() === 'telegram' && $this->telegram->enabled())) {
            return route('invitation.challenge', array_filter(['code' => $user->referral_code, 'number' => $challenge?->number]));
        }

        return self::waLink('JUGAR '.$user->referral_code);
    }

    /**
     * El botón de Telegram que abre WhatsApp con el desafío escrito.
     *
     * @param  string  $result  el resultado sin spoilers (GameModule::shareText)
     * @return array{title:string,url:string}
     */
    public function challengeButton(User $user, Play $play, DailyChallenge $challenge, string $result): array
    {
        $text = fn (string $result) => trim($this->texts->get($play->status === 'won' ? 'challenge_won' : 'challenge_lost', [
            'score' => $play->score,
            'game' => $challenge->gameType->name,
            'result' => $result,
            'link' => $this->shareLink($user, $challenge),
        ]));
        $url = self::waShareUrl($text($result));

        // Cada emoji ocupa 12 caracteres en el link: si quedara demasiado largo para un botón, va sin el dibujo.
        return ['title' => $this->texts->get('btn_challenge_whatsapp'),
            'url' => strlen($url) <= self::MAX_URL ? $url : self::waShareUrl($text(''))];
    }

    /** INVITAR. En Telegram, con el botón para mandarlo por WhatsApp. */
    public function invitation(User $user): OutboundMessage
    {
        $link = $this->shareLink($user);

        return OutboundMessage::textWithLink($this->texts->get('invite', ['link' => $link]),
            $this->texts->get('btn_share_whatsapp'), self::waShareUrl($this->texts->get('invite_message', ['link' => $link])),
            DuelTable::buttons($this->texts));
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

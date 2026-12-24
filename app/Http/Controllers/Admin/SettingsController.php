<?php

namespace App\Http\Controllers\Admin;

use App\Bot\BotUi;
use App\Bot\Stickers;
use App\Games\DifficultyCurve;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Support\Settings;
use App\Telegram\TelegramBot;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

/** Configuración del bot: stickers de reacción, curva de dificultad semanal y respuestas después de jugar. */
class SettingsController extends Controller
{
    public function show(Settings $settings, DifficultyCurve $curve, TelegramBot $telegram): View
    {
        return view('admin.settings', [
            'releaseHour' => (string) $settings->get('release_hour', '08:00'),
            'sends' => [
                ['icon' => '🔔', 'name' => 'Aviso del juego', 'text' => 'daily_notice', 'on' => 'daily_notice_enabled', 'whatsapp' => 'daily_notice_whatsapp', 'hour' => null,
                    'note' => 'Todos los días, cuando sale el juego. Les llega a los que todavía no jugaron.'],
                ['icon' => '📊', 'name' => 'Ranking del día', 'text' => 'results_summary', 'on' => 'results_auto', 'whatsapp' => 'results_whatsapp', 'hour' => 'results_hour',
                    'note' => 'Todos los días, a los que jugaron: top 5, su puesto, su racha y sus ligas.'],
                ['icon' => '🏆', 'name' => 'Ranking de la semana', 'text' => 'weekly_summary', 'on' => 'weekly_auto', 'whatsapp' => 'weekly_whatsapp', 'hour' => 'weekly_hour',
                    'note' => 'Los domingos, a los que sumaron en la semana: top 10, su puesto, sus ligas y los juegos de Telegram.'],
            ],
            'values' => collect(['daily_notice_enabled', 'daily_notice_whatsapp', 'results_auto', 'results_whatsapp', 'results_hour', 'weekly_auto', 'weekly_whatsapp', 'weekly_hour'])
                ->mapWithKeys(fn ($key) => [$key => $settings->get($key)])->all(),
            'cronLastRun' => ($ts = Cache::get('bocho:cron-last-run')) ? Carbon::createFromTimestamp($ts, config('app.timezone')) : null,
            'telegram' => [
                'token' => TelegramBot::hasToken(),
                'username' => $telegram->enabled() ? $telegram->username() : null,
                'invite' => (bool) $settings->get('telegram_invite_enabled', true),
                'new_on_whatsapp' => (bool) $settings->get('whatsapp_new_players', false),
            ],
            'weekdays' => BotUi::WEEKDAYS,
            'curve' => $curve->all(),
            'afterGameReplies' => (int) $settings->get('after_game_replies', 3),
            'shareMessage' => (bool) $settings->get('share_message_enabled', false),
            'enabled' => (bool) $settings->get('stickers_enabled', true),
            'stickers' => collect(Stickers::NAMES)->mapWithKeys(fn ($name) => [$name => [
                'ref' => (string) $settings->get('sticker_'.$name),
                'preview' => Stickers::previewUrl($name),
            ]]),
        ]);
    }

    public function update(Request $request, Settings $settings): RedirectResponse
    {
        $rules = ['stickers_enabled' => ['nullable', 'boolean']];
        foreach (Stickers::NAMES as $name) {
            $rules['sticker_'.$name] = ['nullable', 'string', 'max:500', 'regex:/^(https:\/\/\S+|http:\/\/localhost\S*|\d+)$/'];
        }
        $data = $request->validate($rules, [
            'regex' => 'Cada sticker es una URL HTTPS del .webp o un media_id (solo números).',
        ]);

        $settings->set('stickers_enabled', $request->boolean('stickers_enabled'));
        foreach (Stickers::NAMES as $name) {
            $settings->set('sticker_'.$name, trim((string) ($data['sticker_'.$name] ?? '')));
        }
        AuditLog::record('settings.stickers_updated', 'setting', 'stickers', ['enabled' => $request->boolean('stickers_enabled')]);

        return back()->with('status', 'Configuración guardada.');
    }

    /** Hora de salida del juego. */
    public function updateRelease(Request $request, Settings $settings): RedirectResponse
    {
        $first = min((string) $settings->get('results_hour', '21:00'), (string) $settings->get('weekly_hour', '20:00'));
        $data = $request->validate([
            'release_hour' => ['required', 'date_format:H:i', function ($attribute, $value, $fail) use ($first) {
                if ($value >= $first) {
                    $fail("Tiene que ser antes de las $first, cuando sale el primer ranking.");
                }
            }],
        ], ['release_hour.date_format' => 'Poné la hora como 10:00.']);

        $this->save($settings, $data, 'settings.release_updated', 'release_hour');

        return back()->with('status', 'Guardado: el juego sale a las '.$data['release_hour'].'.');
    }

    /** Envíos automáticos: aviso del juego, resumen del día y ranking de la semana. */
    public function updateSends(Request $request, Settings $settings): RedirectResponse
    {
        $release = (string) $settings->get('release_hour', '08:00');
        $hour = ['required', 'date_format:H:i', function ($attribute, $value, $fail) use ($release) {
            if ($value <= $release) {
                $fail("Tiene que ser después de las $release, cuando sale el juego.");
            }
        }];
        $data = $request->validate(['results_hour' => $hour, 'weekly_hour' => $hour], ['*.required' => 'Poné la hora.', '*.date_format' => 'Poné la hora como 21:00.']);

        foreach (['daily_notice_enabled', 'daily_notice_whatsapp', 'results_auto', 'results_whatsapp', 'weekly_auto', 'weekly_whatsapp'] as $key) {
            $data[$key] = $request->boolean($key);
        }
        $this->save($settings, $data, 'settings.sends_updated', 'daily_notice_enabled');

        return back()->with('status', 'Envíos automáticos guardados.');
    }

    private function save(Settings $settings, array $after, string $action, string $id): void
    {
        $before = [];
        foreach ($after as $key => $value) {
            $before[$key] = $settings->get($key);
            $settings->set($key, $value);
        }
        AuditLog::record($action, 'setting', $id, ['before' => $before, 'after' => $after]);
    }

    /** Botón para seguir en Telegram en los mensajes de WhatsApp, y si entran jugadores nuevos por WhatsApp. */
    public function updateTelegram(Request $request, Settings $settings): RedirectResponse
    {
        $after = [
            'telegram_invite_enabled' => $request->boolean('telegram_invite_enabled'),
            'whatsapp_new_players' => ! $request->boolean('new_only_telegram'),
        ];
        foreach ($after as $key => $value) {
            $settings->set($key, $value);
        }
        AuditLog::record('settings.telegram_updated', 'setting', 'telegram_invite_enabled', ['after' => $after]);

        return back()->with('status', 'Guardado.');
    }

    public function updateDifficulty(Request $request, Settings $settings, DifficultyCurve $curve): RedirectResponse
    {
        $data = $request->validate([
            'difficulty' => ['required', 'array'],
            'difficulty.*' => ['required', 'integer', 'in:'.implode(',', DifficultyCurve::LEVELS)],
        ]);

        $before = $curve->all();
        $after = [];
        foreach (range(1, 7) as $weekday) {
            $after[(string) $weekday] = (int) ($data['difficulty'][$weekday] ?? $before[$weekday]);
        }

        $settings->set('difficulty_by_weekday', $after);
        AuditLog::record('settings.difficulty_updated', 'setting', 'difficulty_by_weekday', ['before' => $before, 'after' => $after]);

        return back()->with('status', 'Curva de dificultad guardada.');
    }

    public function updateAfterGame(Request $request, Settings $settings): RedirectResponse
    {
        $data = $request->validate([
            'after_game_replies' => ['required', 'integer', 'min:0', 'max:50'],
            'share_message_enabled' => ['nullable', 'boolean'],
        ], [
            'after_game_replies.*' => 'Poné un número de 0 a 50 (0 = sin límite).',
        ]);

        $after = ['after_game_replies' => (int) $data['after_game_replies'], 'share_message_enabled' => $request->boolean('share_message_enabled')];
        $before = [];
        foreach ($after as $key => $value) {
            $before[$key] = $settings->get($key);
            $settings->set($key, $value);
        }
        AuditLog::record('settings.after_game_updated', 'setting', 'after_game_replies', ['before' => $before, 'after' => $after]);

        return back()->with('status', 'Guardado.');
    }
}

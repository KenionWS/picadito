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
            'dailyNotice' => (bool) $settings->get('daily_notice_enabled', true),
            'whatsappAuto' => (bool) $settings->get('whatsapp_auto_messages', false),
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

    /** Hora de salida del juego y aviso diario. */
    public function updateRelease(Request $request, Settings $settings): RedirectResponse
    {
        $resultsHour = (string) $settings->get('results_hour', '21:00');
        $data = $request->validate([
            'release_hour' => ['required', 'date_format:H:i', function ($attribute, $value, $fail) use ($resultsHour) {
                if ($value >= $resultsHour) {
                    $fail("Tiene que ser antes de las $resultsHour, cuando sale el resumen de resultados.");
                }
            }],
            'daily_notice_enabled' => ['nullable', 'boolean'],
            'whatsapp_auto_messages' => ['nullable', 'boolean'],
        ], ['release_hour.date_format' => 'Poné la hora como 10:00.']);

        $after = ['release_hour' => $data['release_hour'], 'daily_notice_enabled' => (bool) ($data['daily_notice_enabled'] ?? false),
            'whatsapp_auto_messages' => (bool) ($data['whatsapp_auto_messages'] ?? false)];
        $before = [];
        foreach ($after as $key => $value) {
            $before[$key] = $settings->get($key);
            $settings->set($key, $value);
        }
        AuditLog::record('settings.release_updated', 'setting', 'release_hour', ['before' => $before, 'after' => $after]);

        return back()->with('status', 'Guardado: el juego sale a las '.$data['release_hour'].'.');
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

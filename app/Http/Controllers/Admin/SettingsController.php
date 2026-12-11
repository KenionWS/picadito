<?php

namespace App\Http\Controllers\Admin;

use App\Bot\BotUi;
use App\Bot\Stickers;
use App\Games\DifficultyCurve;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Configuración del bot: stickers de reacción, curva de dificultad semanal y respuestas después de jugar. */
class SettingsController extends Controller
{
    public function show(Settings $settings, DifficultyCurve $curve): View
    {
        return view('admin.settings', [
            'weekdays' => BotUi::WEEKDAYS,
            'curve' => $curve->all(),
            'afterGameReplies' => (int) $settings->get('after_game_replies', 3),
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
        $data = $request->validate(['after_game_replies' => ['required', 'integer', 'min:0', 'max:50']], [
            'after_game_replies.*' => 'Poné un número de 0 a 50 (0 = sin límite).',
        ]);

        $before = (int) $settings->get('after_game_replies', 3);
        $settings->set('after_game_replies', (int) $data['after_game_replies']);
        AuditLog::record('settings.after_game_updated', 'setting', 'after_game_replies', ['before' => $before, 'after' => (int) $data['after_game_replies']]);

        return back()->with('status', 'Guardado.');
    }
}

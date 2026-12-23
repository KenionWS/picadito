<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\BotText;
use App\Models\GameType;
use App\Support\BotTexts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Textos del bot editables sin deploy. Lo que se guarda va a bot_texts; si un texto vuelve a quedar igual
 * al de config/bot_texts.php se borra la fila, así le llegan las mejoras futuras del texto por defecto.
 */
class BotTextController extends Controller
{
    /** WhatsApp corta los mensajes de texto en 4096 caracteres. */
    private const MAX = 4096;

    public function index(): View
    {
        $defaults = config('bot_texts');
        $stored = BotText::query()->pluck('text', 'key')->all();
        $games = GameType::query()->pluck('name', 'code')->all();

        $groups = [];
        foreach ($defaults as $key => $default) {
            $current = $stored[$key] ?? $default;
            $groups[$this->group($key, $games)][] = [
                'key' => $key,
                'text' => $current,
                'default' => $default,
                'edited' => $current !== $default,
                'vars' => self::vars($default),
            ];
        }

        return view('admin.texts.index', ['groups' => $groups]);
    }

    public function update(Request $request, BotTexts $texts): RedirectResponse
    {
        $defaults = config('bot_texts');
        $data = $request->validate([
            'texts' => ['required', 'array'],
            'texts.*' => ['required', 'string', 'max:'.self::MAX],
        ], [
            'texts.*.required' => 'Un texto no puede quedar vacío (para volver al original usá "Restablecer").',
            'texts.*.max' => 'Un texto supera los '.self::MAX.' caracteres que permite WhatsApp.',
        ]);

        $stored = BotText::query()->pluck('text', 'key')->all();
        $changed = [];
        $missingVars = [];

        foreach ($data['texts'] as $key => $text) {
            if (! array_key_exists($key, $defaults)) {
                continue;
            }
            $text = str_replace("\r\n", "\n", $text);
            if ($text === ($stored[$key] ?? $defaults[$key])) {
                continue;
            }

            if ($text === $defaults[$key]) {
                BotText::query()->whereKey($key)->delete();
            } else {
                BotText::query()->updateOrCreate(['key' => $key], ['text' => $text]);
            }
            $changed[$key] = ['before' => $stored[$key] ?? $defaults[$key], 'after' => $text];

            $lost = array_diff(self::vars($defaults[$key]), self::vars($text));
            if ($lost) {
                $missingVars[] = $key.' (sin '.implode(', ', $lost).')';
            }
        }

        if (! $changed) {
            return back()->with('status', 'No había cambios para guardar.');
        }

        $texts->flush();
        AuditLog::record('bot_texts.updated', 'bot_texts', mb_substr(implode(',', array_keys($changed)), 0, 40), $changed);

        $status = count($changed) === 1 ? 'Texto guardado.' : count($changed).' textos guardados.';
        if ($missingVars) {
            $status .= ' Ojo: '.implode('; ', $missingVars).'. Esa parte ya no se va a mostrar.';
        }

        return back()->with('status', $status);
    }

    public function reset(string $key, BotTexts $texts): RedirectResponse
    {
        abort_unless(array_key_exists($key, config('bot_texts')), 404);

        $before = BotText::query()->whereKey($key)->value('text');
        BotText::query()->whereKey($key)->delete();
        $texts->flush();
        AuditLog::record('bot_texts.reset', 'bot_texts', $key, ['before' => $before]);

        return redirect()->route('admin.texts')->with('status', 'Se restableció el texto original de '.$key.'.');
    }

    /** @return list<string> las {variables} de un texto */
    public static function vars(string $text): array
    {
        preg_match_all('/\{([a-z_]+)\}/', $text, $m);

        return array_values(array_unique($m[1]));
    }

    private function group(string $key, array $games): string
    {
        if (str_starts_with($key, 'game_tagline.') || in_array($key, ['welcome', 'how_it_works', 'welcome_nudge'], true)) {
            return 'Bienvenida y Cómo funciona';
        }
        if (str_starts_with($key, 'extra_tagline.')) {
            return 'Extras de Telegram';
        }
        if (str_contains($key, '.')) {
            $code = strtok($key, '.');

            return 'Juego: '.($games[$code] ?? $code);
        }
        if (Str::startsWith($key, ['photo_', 'mines_', 'lights_', 'tubes_', 'common_', 'liar_', 'zoom_', 'path_', 'extra_', 'extras_'])) {
            return 'Extras de Telegram';
        }
        if (str_starts_with($key, 'duel')) {
            return 'Duelos';
        }
        if (str_starts_with($key, 'league')) {
            return 'Ligas';
        }
        if (str_starts_with($key, 'telegram_')) {
            return 'Pasar a Telegram';
        }
        if (str_starts_with($key, 'btn_')) {
            return 'Botones';
        }
        if (str_starts_with($key, 'alias_') || str_starts_with($key, 'ask_alias')) {
            return 'Nombre en el ranking';
        }
        if (str_starts_with($key, 'ranking') || str_starts_with($key, 'results_') || str_starts_with($key, 'weekly')) {
            return 'Ranking y resultados';
        }

        return 'General';
    }
}

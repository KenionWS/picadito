<?php

namespace App\Support;

use App\Models\BotText;

/**
 * Textos del bot: salen de bot_texts (editables desde el admin) y, si falta una clave,
 * del texto por defecto en config/bot_texts.php. Reemplaza {variables}.
 */
class BotTexts
{
    private ?array $cache = null;

    public function __construct(private bool $useDatabase = true) {}

    public function get(string $key, array $vars = []): string
    {
        if ($this->cache === null) {
            $this->cache = $this->useDatabase ? BotText::query()->pluck('text', 'key')->all() : [];
        }

        // Las claves llevan puntos (hangman.board), así que se busca en el array y no con config("a.b").
        $text = $this->cache[$key] ?? config('bot_texts')[$key] ?? $key;

        return $this->fill($text, $vars);
    }

    public function fill(string $text, array $vars): string
    {
        $replace = [];
        foreach ($vars as $name => $value) {
            $replace['{'.$name.'}'] = (string) $value;
        }

        return strtr($text, $replace);
    }

    public function flush(): void
    {
        $this->cache = null;
    }
}

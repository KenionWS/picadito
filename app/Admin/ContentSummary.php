<?php

namespace App\Admin;

use App\Models\ContentItem;
use Illuminate\Support\Str;

/** Una línea legible de cada contenido para el listado. */
class ContentSummary
{
    public static function of(ContentItem $item): string
    {
        $p = $item->payload ?? [];

        $text = match ($item->gameType?->code) {
            'hangman' => ($p['word'] ?? '').' · '.($p['category'] ?? ''),
            'order' => $p['instruction'] ?? '',
            'code' => ($p['secret'] ?? '') !== '' ? 'Código '.$p['secret'] : 'Código al azar',
            'whois' => ($p['answer'] ?? '').' · '.($p['category'] ?? ''),
            'emoji' => ($p['emojis'] ?? '').' '.($p['answer'] ?? ''),
            'price' => implode(', ', array_column($p['products'] ?? [], 'name')),
            'series' => implode(' / ', array_column($p['series'] ?? [], 'sequence')),
            'connections' => implode(' / ', array_column($p['groups'] ?? [], 'name')),
            'proverb' => $p['answer'] ?? '',
            'lies' => implode(' / ', array_map(fn ($r) => $r['facts'][($r['lie'] ?? 1) - 1] ?? '', $p['rounds'] ?? [])),
            'where' => ($p['country'] ?? '').' · '.($p['hint'] ?? ''),
            default => json_encode($p, JSON_UNESCAPED_UNICODE),
        };

        return Str::limit($text, 90);
    }
}

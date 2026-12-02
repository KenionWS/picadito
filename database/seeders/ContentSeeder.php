<?php

namespace Database\Seeders;

use App\Games\ContentFingerprint;
use App\Games\GameRegistry;
use App\Models\ContentItem;
use App\Models\GameType;
use Illuminate\Database\Seeder;
use RuntimeException;

/** 2 semanas de contenido de ejemplo, aprobado. Valida con el módulo cuando el juego ya lo tiene. */
class ContentSeeder extends Seeder
{
    public function run(ContentFingerprint $fingerprints, GameRegistry $registry): void
    {
        foreach (require __DIR__.'/data/content.php' as $code => $items) {
            $game = GameType::where('code', $code)->firstOrFail();

            foreach ($items as $item) {
                if ($registry->has($code)) {
                    $validation = $registry->get($code)->validateContent($item['payload']);
                    if (! $validation->passes()) {
                        throw new RuntimeException("Contenido inválido para $code: ".json_encode($validation->errors, JSON_UNESCAPED_UNICODE));
                    }
                }

                ContentItem::firstOrCreate(
                    ['game_type_id' => $game->id, 'fingerprint' => $fingerprints->for($code, $item['payload'])],
                    [
                        'payload' => $item['payload'],
                        'difficulty' => $item['difficulty'],
                        'tags' => $item['tags'] ?: null,
                        'status' => 'approved',
                    ],
                );
            }
        }
    }
}

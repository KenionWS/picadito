<?php

namespace App\Console\Commands;

use App\Games\ContentFingerprint;
use App\Models\ContentItem;
use Illuminate\Console\Command;

/** Recalcula las huellas del banco de contenido (útil después de sumar el módulo de un juego). */
class RefingerprintContent extends Command
{
    protected $signature = 'content:refingerprint';

    protected $description = 'Recalcula content_items.fingerprint con el módulo de cada juego';

    public function handle(ContentFingerprint $fingerprints): int
    {
        $changed = 0;

        ContentItem::with('gameType')->chunkById(200, function ($items) use ($fingerprints, &$changed) {
            foreach ($items as $item) {
                $fp = $fingerprints->for($item->gameType->code, $item->payload);
                if ($fp !== $item->fingerprint) {
                    $item->update(['fingerprint' => $fp]);
                    $changed++;
                }
            }
        });

        $this->info("Huellas actualizadas: $changed.");

        return self::SUCCESS;
    }
}

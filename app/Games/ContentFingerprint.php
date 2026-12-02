<?php

namespace App\Games;

use App\Support\TextNormalizer;

/**
 * Huella de un contenido para detectar repetidos. Usa la del módulo si existe; para juegos
 * que todavía no tienen módulo usa una genérica (payload normalizado). Cuando se sume el módulo,
 * `php artisan content:refingerprint` las recalcula.
 */
class ContentFingerprint
{
    public function __construct(private GameRegistry $registry) {}

    public function for(string $gameCode, array $payload): string
    {
        if ($this->registry->has($gameCode)) {
            return $this->registry->get($gameCode)->fingerprint($payload);
        }

        return hash('sha256', $gameCode.'|generic|'.TextNormalizer::normalize(json_encode($payload, JSON_UNESCAPED_UNICODE)));
    }
}

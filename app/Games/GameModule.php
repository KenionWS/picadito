<?php

namespace App\Games;

use App\Bot\OutboundMessage;

/**
 * Interfaz común de los juegos (sección 5). El GameEngine no conoce reglas de ningún juego:
 * todo lo específico vive en el módulo, que nunca toca la base.
 */
interface GameModule
{
    public function code(): string;

    /** Valida un payload del banco de contenido. Lo usa el admin al guardar. */
    public function validateContent(array $payload): ValidationResult;

    /** Texto normalizado para detectar contenido repetido. */
    public function fingerprint(array $payload): string;

    /** Snapshot que se congela en daily_challenges al publicar. */
    public function buildChallenge(array $payload, array $config): array;

    /** Estado inicial de la partida. */
    public function initialState(array $challenge): array;

    /**
     * Mensajes de arranque: reglas en 2 líneas + primer tablero.
     *
     * @return OutboundMessage[]
     */
    public function intro(array $challenge, array $state): array;

    /** Procesa una jugada. No toca la base: devuelve el nuevo estado. */
    public function handleInput(array $challenge, array $state, string $input): MoveResult;

    /** Puntaje 0-100 de una partida terminada. */
    public function score(array $challenge, array $state, string $outcome): int;

    /** Texto para compartir (sin spoilers). */
    public function shareText(array $challenge, array $state, int $number, int $score): string;

    /** HTML de vista previa para el admin, simulando la burbuja de WhatsApp. */
    public function adminPreview(array $payload): string;
}

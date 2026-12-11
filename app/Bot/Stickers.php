<?php

namespace App\Bot;

use App\Support\Settings;

/**
 * Stickers de reacción con la cara de la cabecita. La referencia de cada uno está en settings
 * (sticker_ganaste, ...): vacía usa public/stickers/cara-<nombre>.webp desde APP_URL; si no, otra
 * URL pública HTTPS o un media_id de la API de Media.
 */
class Stickers
{
    public const NAMES = ['pensando', 'ganaste', 'casi', 'perdiste'];

    public function __construct(private Settings $settings) {}

    /** El sticker listo para mandar, o null si están apagados. */
    public function message(string $name): ?OutboundMessage
    {
        if (! $this->settings->get('stickers_enabled', true)) {
            return null;
        }

        $ref = trim((string) $this->settings->get('sticker_'.$name));

        return OutboundMessage::sticker($name, $ref !== '' ? $ref : self::previewUrl($name));
    }

    /**
     * Cara según el resultado de la partida:
     * ganó con 80 o más → ganaste; ganó con menos de 80, o ¿Cuánto sale? con promedio 40-59 → casi; perdió → perdiste.
     */
    public static function forResult(string $game, string $outcome, int $score): string
    {
        if ($outcome === 'won') {
            return $score >= 80 ? 'ganaste' : 'casi';
        }

        return $game === 'price' && $score >= 40 && $score <= 59 ? 'casi' : 'perdiste';
    }

    /** 'ganaste' a partir del cuerpo logueado en messages ("[sticker: ganaste]"). */
    public static function nameFromBody(?string $body): string
    {
        return preg_match('/\[sticker: ([a-z]+)\]/', (string) $body, $m) ? $m[1] : 'pensando';
    }

    /** El .webp de public/stickers: referencia por defecto y vista previa en el admin. */
    public static function previewUrl(string $name): string
    {
        return asset('stickers/cara-'.$name.'.webp');
    }
}

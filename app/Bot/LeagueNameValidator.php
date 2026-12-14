<?php

namespace App\Bot;

/** Nombre de liga de 3 a 30 caracteres, con emojis pero sin malas palabras (la misma lista que los alias). */
class LeagueNameValidator
{
    public function __construct(private AliasValidator $aliases) {}

    /** @return string|null clave de bot_texts con el error, o null si es válido */
    public function error(string $name): ?string
    {
        $length = mb_strlen($name);
        if ($length < 3 || $length > 30) {
            return 'league_name_length';
        }
        // Sin puntos ni barras (links) ni los signos del formato de los mensajes.
        if (! preg_match('/^[\p{L}\p{N}\p{M}\p{So}\x{1F3FB}-\x{1F3FF}\x{200D} ,&\'!¡¿?()+-]+$/u', $name) || ! preg_match('/[\p{L}\p{N}]/u', $name)) {
            return 'league_name_chars';
        }

        return $this->aliases->isBlacklisted($name) ? 'alias_blacklisted' : null;
    }
}

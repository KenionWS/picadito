<?php

namespace App\Bot;

use App\Models\User;
use App\Support\Settings;
use App\Support\TextNormalizer;

/** Alias de 3 a 20 caracteres, único y sin malas palabras (lista negra editable en settings). */
class AliasValidator
{
    public function __construct(private Settings $settings) {}

    /** @return string|null clave de bot_texts con el error, o null si es válido */
    public function error(string $alias, ?User $user = null): ?string
    {
        $length = mb_strlen($alias);
        if ($length < 3 || $length > 20) {
            return 'alias_invalid_length';
        }

        if (! preg_match('/^[\p{L}\p{N} ._-]+$/u', $alias)) {
            return 'alias_invalid_chars';
        }

        if ($this->isBlacklisted($alias)) {
            return 'alias_blacklisted';
        }

        $taken = User::where('alias', $alias)->when($user, fn ($q) => $q->where('id', '!=', $user->id))->exists();

        return $taken ? 'alias_taken' : null;
    }

    public function isBlacklisted(string $text): bool
    {
        $normalized = str_replace(' ', '', TextNormalizer::normalize($text));
        foreach ((array) $this->settings->get('alias_blacklist', []) as $word) {
            $word = str_replace(' ', '', TextNormalizer::normalize((string) $word));
            if ($word !== '' && str_contains($normalized, $word)) {
                return true;
            }
        }

        return false;
    }
}

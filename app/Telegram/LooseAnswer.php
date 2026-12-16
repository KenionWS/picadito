<?php

namespace App\Telegram;

use App\Support\TextNormalizer;

/**
 * Compara una respuesta corta escrita a mano con las que valen, sin exigir la forma exacta: "eran tres", "3" y "Tres" son
 * lo mismo, igual que "roja" y "rojos". También deja pasar algún error de tipeo en las largas.
 */
final class LooseAnswer
{
    private const NUMBERS = ['cero' => '0', 'un' => '1', 'uno' => '1', 'una' => '1', 'dos' => '2', 'tres' => '3', 'cuatro' => '4', 'cinco' => '5',
        'seis' => '6', 'siete' => '7', 'ocho' => '8', 'nueve' => '9', 'diez' => '10', 'once' => '11', 'doce' => '12', 'trece' => '13',
        'catorce' => '14', 'quince' => '15', 'dieciseis' => '16', 'diecisiete' => '17', 'dieciocho' => '18', 'diecinueve' => '19',
        'veinte' => '20', 'ninguno' => '0', 'ninguna' => '0'];

    /** Palabras que se sacan si queda algo más. */
    private const FILLER = ['el', 'la', 'los', 'las', 'de', 'del', 'color', 'en', 'era', 'eran', 'es', 'son', 'habia', 'hay', 'creo', 'que'];

    /** @param  string[]  $valid */
    public static function matches(string $input, array $valid): bool
    {
        $words = self::withoutArticle(self::words($input));
        if ($words === []) {
            return false;
        }
        foreach ($valid as $answer) {
            $expected = self::withoutArticle(self::words($answer));
            if ($words === $expected) {
                return true;
            }
            // Los números no admiten error de tipeo: 12 no es 13.
            if (! preg_match('/\d/', implode('', [...$words, ...$expected]))
                && TextNormalizer::matchAnswer(implode(' ', $words), implode(' ', $expected)) !== null) {
                return true;
            }
        }

        return false;
    }

    /** "un perro" y "perro" son lo mismo, pero "un" solo es el número. */
    private static function withoutArticle(array $words): array
    {
        return count($words) > 1 && $words[0] === '1' ? array_slice($words, 1) : $words;
    }

    /** @return string[] */
    private static function words(string $text): array
    {
        $words = array_values(array_filter(explode(' ', TextNormalizer::normalize($text)), fn ($word) => $word !== ''));
        $useful = array_values(array_diff($words, self::FILLER));

        return array_map(function (string $word) {
            if (isset(self::NUMBERS[$word])) {
                return self::NUMBERS[$word];
            }
            // Singular o plural y terminado en a o en o dan igual.
            $stem = mb_strlen($word) > 4 ? preg_replace('/(?<=[^aeiou])es$|s$/u', '', $word) : $word;

            return mb_strlen($stem) > 3 ? preg_replace('/[aoe]$/u', '', $stem) : $stem;
        }, $useful ?: $words);
    }
}

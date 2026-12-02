<?php

namespace App\Support;

/**
 * Normalización compartida (sección 5): minúsculas, sin tildes (conserva ñ),
 * sin signos y sin espacios dobles. También resuelve el matching de respuestas libres.
 */
class TextNormalizer
{
    private const ACCENTS = [
        'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a', 'ã' => 'a',
        'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e',
        'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i',
        'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o', 'õ' => 'o',
        'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u',
        'ç' => 'c',
    ];

    public static function normalize(string $text): string
    {
        $text = mb_strtolower(trim($text), 'UTF-8');
        $text = strtr($text, self::ACCENTS);
        $text = preg_replace('/[^a-z0-9ñ ]+/u', ' ', $text);

        return trim(preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * Compara una respuesta libre contra la respuesta y sus alias.
     * Devuelve 'exact', 'fuzzy' (Levenshtein ≤ 2 si la respuesta tiene 8+ letras) o null.
     */
    public static function matchAnswer(string $input, string $answer, array $aliases = []): ?string
    {
        $in = self::normalize($input);
        if ($in === '') {
            return null;
        }

        $candidates = array_map([self::class, 'normalize'], array_merge([$answer], $aliases));
        if (in_array($in, $candidates, true)) {
            return 'exact';
        }

        foreach ($candidates as $candidate) {
            $letters = mb_strlen(str_replace(' ', '', $candidate));
            if ($letters >= 8 && self::levenshtein($in, $candidate) <= 2) {
                return 'fuzzy';
            }
        }

        return null;
    }

    /** Levenshtein multibyte (la ñ cuenta como una letra). */
    public static function levenshtein(string $a, string $b): int
    {
        $a = mb_str_split($a);
        $b = mb_str_split($b);
        $prev = range(0, count($b));

        foreach ($a as $i => $ca) {
            $curr = [$i + 1];
            foreach ($b as $j => $cb) {
                $curr[] = min($prev[$j + 1] + 1, $curr[$j] + 1, $prev[$j] + ($ca === $cb ? 0 : 1));
            }
            $prev = $curr;
        }

        return $prev[count($b)];
    }
}

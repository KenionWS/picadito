<?php

namespace Tests\Unit;

use App\Support\TextNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TextNormalizerTest extends TestCase
{
    #[DataProvider('cases')]
    public function test_normalize(string $input, string $expected): void
    {
        $this->assertSame($expected, TextNormalizer::normalize($input));
    }

    public static function cases(): array
    {
        return [
            'mayúsculas y tildes' => ['ÁRBOL Canción', 'arbol cancion'],
            'conserva ñ' => ['Ñandú', 'ñandu'],
            'diéresis' => ['Pingüino', 'pinguino'],
            'signos y espacios dobles' => ['  ¡Hola,   che!!  ', 'hola che'],
            'emojis afuera' => ['jugar 🎉', 'jugar'],
            'números' => ['$12.500', '12 500'],
        ];
    }

    public function test_exact_match_with_answer_or_alias(): void
    {
        $this->assertSame('exact', TextNormalizer::matchAnswer('manu ginóbili', 'Manu Ginóbili'));
        $this->assertSame('exact', TextNormalizer::matchAnswer('GINOBILI', 'Manu Ginóbili', ['Ginobili']));
    }

    public function test_fuzzy_only_for_long_answers(): void
    {
        // 12 letras: acepta hasta 2 errores de tipeo.
        $this->assertSame('fuzzy', TextNormalizer::matchAnswer('mercedes sossa', 'Mercedes Sosa'));
        $this->assertSame('fuzzy', TextNormalizer::matchAnswer('mersedes soza', 'Mercedes Sosa'));
        $this->assertNull(TextNormalizer::matchAnswer('mersedes zoza x', 'Mercedes Sosa'));
        // Menos de 8 letras: solo exacto.
        $this->assertNull(TextNormalizer::matchAnswer('mesi', 'Messi'));
    }

    public function test_levenshtein_counts_enie_as_one_letter(): void
    {
        $this->assertSame(1, TextNormalizer::levenshtein('ñandu', 'nandu'));
        $this->assertSame(0, TextNormalizer::levenshtein('ñandu', 'ñandu'));
    }
}

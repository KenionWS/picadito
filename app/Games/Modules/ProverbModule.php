<?php

namespace App\Games\Modules;

use App\Games\ValidationResult;
use App\Support\TextNormalizer;

/**
 * Refrán roto: un refrán dicho en difícil, con 2 pistas. Hay una respuesta por etapa (sin pistas, con 1, con 2).
 * Puntaje: 100 / 70 / 40; 0 si pierde.
 *
 * Nadie escribe un refrán exacto: alcanza con la mitad de sus palabras importantes (y al menos 2), con algún error de tipeo.
 */
class ProverbModule extends RevealGuessModule
{
    public const DEFAULT_CONFIG = ['extra_hints' => 2, 'points' => [100, 70, 40]];

    /** Palabras que no dicen de qué refrán se trata. */
    private const FILLER = ['a', 'al', 'ante', 'aunque', 'con', 'como', 'cuando', 'de', 'del', 'donde', 'el', 'ella', 'en', 'es', 'esta', 'la', 'las', 'le',
        'les', 'lo', 'los', 'mas', 'me', 'mi', 'ni', 'no', 'nos', 'o', 'para', 'pero', 'por', 'que', 'quien', 'se', 'si', 'sin', 'su', 'sus', 'te', 'tu',
        'un', 'una', 'y', 'ya'];

    public function code(): string
    {
        return 'proverb';
    }

    public function validateContent(array $payload): ValidationResult
    {
        $errors = $this->validateAnswer(['category' => 'Refrán'] + $payload);
        $warnings = [];

        $phrase = trim((string) ($payload['phrase'] ?? ''));
        if ($phrase === '') {
            $errors['phrase'] = 'Falta el refrán dicho en difícil.';
        }

        $hints = $payload['hints'] ?? null;
        if (! is_array($hints) || count($hints) !== 2 || in_array('', array_map('trim', array_map('strval', $hints)), true)) {
            $errors['hints'] = 'Tiene que haber exactamente 2 pistas.';
        }

        if ($errors === []) {
            $keywords = self::keywords($payload['answer']);
            if (count($keywords) < 2) {
                $errors['answer'] = 'El refrán tiene que tener al menos 2 palabras importantes.';
            } elseif ($given = array_intersect($keywords, self::keywords($phrase))) {
                $warnings['phrase'] = 'La frase usa palabras del refrán: '.implode(', ', $given).'.';
            }
        }

        return new ValidationResult($errors, $warnings);
    }

    public function buildChallenge(array $payload, array $config): array
    {
        return $this->baseChallenge(['category' => 'Refrán'] + $payload, $config, self::DEFAULT_CONFIG) + [
            'phrase' => trim($payload['phrase']),
            'hints' => array_map('trim', array_values($payload['hints'])),
        ];
    }

    public function shareText(array $challenge, array $state, int $number, int $score): string
    {
        $hints = match ($state['stage']) {
            0 => 'sin pistas',
            1 => '1 pista',
            default => $state['stage'].' pistas',
        };

        $text = $this->texts->get('proverb.share', [
            'number' => $number,
            'hints' => $state['solved'] ? $hints : '',
            'mark' => $state['solved'] ? '✅' : '❌',
        ]);

        return $this->withBrand(preg_replace('/ {2,}/', ' ', $text));
    }

    public function adminPreview(array $payload): string
    {
        $challenge = $this->buildChallenge($payload, []);

        return '<div class="wa-bubble"><i>“'.e($challenge['phrase']).'”</i>'
            .'<br><small>Pistas: '.e(implode(' · ', $challenge['hints'])).'</small>'
            .'<br><small>Respuesta: <b>'.e($challenge['answer']).'</b></small></div>';
    }

    protected function match(string $input, array $challenge): ?string
    {
        if ($match = parent::match($input, $challenge)) {
            return $match;
        }

        $said = self::keywords($input);
        foreach ([$challenge['answer'], ...$challenge['aliases']] as $valid) {
            $keywords = self::keywords($valid);
            $hits = count(array_filter($keywords, fn ($word) => self::said($word, $said)));
            if ($hits >= max(2, (int) ceil(count($keywords) / 2))) {
                return 'fuzzy';
            }
        }

        return null;
    }

    protected function stages(array $challenge): int
    {
        return count($challenge['hints']) + 1;
    }

    protected function board(array $challenge, array $state): string
    {
        $hints = array_map(fn ($hint) => '💡 '.$hint, array_slice($challenge['hints'], 0, $state['stage']));

        return $this->texts->get('proverb.board', [
            'phrase' => $challenge['phrase'],
            'hints' => $hints ? "\n\n".implode("\n", $hints) : '',
            'left' => count($challenge['hints']) - $state['stage'],
        ]);
    }

    /** @return string[] las palabras importantes, sin repetir */
    private static function keywords(string $text): array
    {
        return array_values(array_unique(array_diff(array_filter(explode(' ', TextNormalizer::normalize($text))), self::FILLER)));
    }

    /** Si dijo esa palabra. Desde 5 letras se deja pasar una de diferencia: "miran" y "mira", "diente" y "dientes". */
    private static function said(string $word, array $said): bool
    {
        if (in_array($word, $said, true)) {
            return true;
        }
        if (mb_strlen($word) < 5) {
            return false;
        }
        foreach ($said as $other) {
            if (TextNormalizer::levenshtein($word, $other) <= 1) {
                return true;
            }
        }

        return false;
    }
}

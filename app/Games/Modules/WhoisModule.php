<?php

namespace App\Games\Modules;

use App\Games\ValidationResult;

/**
 * Jueves: Adiviná quién. Hasta 5 pistas que se destapan, 1 respuesta por pista.
 * Puntaje: 100 / 80 / 60 / 40 / 20 según la pista en la que acierta; 0 si pierde.
 */
class WhoisModule extends RevealGuessModule
{
    public const DEFAULT_CONFIG = ['clues' => 5, 'points' => [100, 80, 60, 40, 20]];

    public function code(): string
    {
        return 'whois';
    }

    public function validateContent(array $payload): ValidationResult
    {
        $errors = $this->validateAnswer($payload);
        $clues = $payload['clues'] ?? null;

        if (! is_array($clues) || count($clues) !== 5) {
            $errors['clues'] = 'Tiene que haber exactamente 5 pistas, de la más difícil a la más fácil.';
        } else {
            foreach ($clues as $i => $clue) {
                if (trim((string) $clue) === '') {
                    $errors["clues.$i"] = 'La pista '.($i + 1).' está vacía.';
                }
            }
        }

        return new ValidationResult($errors);
    }

    public function buildChallenge(array $payload, array $config): array
    {
        return $this->baseChallenge($payload, $config, self::DEFAULT_CONFIG)
            + ['clues' => array_map('trim', array_values($payload['clues']))];
    }

    public function shareText(array $challenge, array $state, int $number, int $score): string
    {
        return $this->withBrand($this->texts->get('whois.share', [
            'number' => $number,
            'clue' => $state['stage'] + 1,
            'total' => count($challenge['clues']),
            'mark' => $state['solved'] ? '✅' : '❌',
        ]));
    }

    public function adminPreview(array $payload): string
    {
        $challenge = $this->buildChallenge($payload, []);
        $clues = implode('<br>', array_map(fn ($c, $i) => ($i + 1).'. '.e($c), $challenge['clues'], array_keys($challenge['clues'])));

        return '<div class="wa-bubble">🕵️ '.e($challenge['category']).'<br>'.$clues
            .'<br><small>Respuesta: <b>'.e($challenge['answer']).'</b></small></div>';
    }

    protected function stages(array $challenge): int
    {
        return count($challenge['clues']);
    }

    protected function board(array $challenge, array $state): string
    {
        $lines = [];
        for ($i = 0; $i <= $state['stage']; $i++) {
            $lines[] = '🔎 Pista '.($i + 1).': '.$challenge['clues'][$i];
        }

        return $this->texts->get('whois.board', [
            'category' => $challenge['category'],
            'clues' => implode("\n", $lines),
            'left' => count($challenge['clues']) - $state['stage'] - 1,
        ]);
    }
}

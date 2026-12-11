<?php

namespace App\Games\Modules;

use App\Games\ValidationResult;

/**
 * Viernes: Emojis. Película o canción en emojis, con 2 pistas extra.
 * Una respuesta por etapa (sin pistas, con 1, con 2). Puntaje: 100 / 70 / 40; 0 si pierde.
 */
class EmojiModule extends RevealGuessModule
{
    public const DEFAULT_CONFIG = ['extra_hints' => 2, 'points' => [100, 70, 40]];

    public function code(): string
    {
        return 'emoji';
    }

    public function validateContent(array $payload): ValidationResult
    {
        $errors = $this->validateAnswer($payload);

        if (trim((string) ($payload['emojis'] ?? '')) === '') {
            $errors['emojis'] = 'Faltan los emojis.';
        }

        $hints = $payload['hints'] ?? null;
        if (! is_array($hints) || count($hints) !== 2 || in_array('', array_map('trim', array_map('strval', $hints)), true)) {
            $errors['hints'] = 'Tiene que haber exactamente 2 pistas.';
        }

        return new ValidationResult($errors);
    }

    public function buildChallenge(array $payload, array $config): array
    {
        return $this->baseChallenge($payload, $config, self::DEFAULT_CONFIG) + [
            'emojis' => trim($payload['emojis']),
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

        $text = $this->texts->get('emoji.share', [
            'number' => $number,
            'hints' => $state['solved'] ? $hints : '',
            'mark' => $state['solved'] ? '✅' : '❌',
        ]);

        return $this->withBrand(preg_replace('/ {2,}/', ' ', $text));
    }

    public function adminPreview(array $payload): string
    {
        $challenge = $this->buildChallenge($payload, []);

        return '<div class="wa-bubble"><span style="font-size:28px">'.e($challenge['emojis']).'</span><br>'
            .e($challenge['category']).'<br><small>Pistas: '.e(implode(' · ', $challenge['hints'])).'</small>'
            .'<br><small>Respuesta: <b>'.e($challenge['answer']).'</b></small></div>';
    }

    protected function stages(array $challenge): int
    {
        return count($challenge['hints']) + 1;
    }

    protected function board(array $challenge, array $state): string
    {
        $hints = [];
        for ($i = 0; $i < $state['stage']; $i++) {
            $hints[] = '💡 '.$challenge['hints'][$i];
        }

        return $this->texts->get('emoji.board', [
            'emojis' => $challenge['emojis'],
            'category' => $challenge['category'],
            'hints' => $hints ? "\n".implode("\n", $hints) : '',
            'left' => count($challenge['hints']) - $state['stage'],
        ]);
    }
}

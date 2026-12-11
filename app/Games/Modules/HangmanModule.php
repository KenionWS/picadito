<?php

namespace App\Games\Modules;

use App\Bot\OutboundMessage;
use App\Games\GameModule;
use App\Games\MoveResult;
use App\Games\SharesBrand;
use App\Games\ValidationResult;
use App\Support\BotTexts;
use App\Support\TextNormalizer;

/**
 * Lunes: Palabra oculta. Adivinar letras con 6 errores permitidos (el séptimo pierde).
 * Arriesgar la palabra mal cuenta 2 errores. Puntaje: 100 − 10 × errores (mínimo 40), 0 si pierde.
 */
class HangmanModule implements GameModule
{
    use SharesBrand;

    public const DEFAULT_CONFIG = [
        'max_errors' => 6,
        'points_per_error' => 10,
        'min_win_score' => 40,
        'word_miss_errors' => 2,
        'hint_cost' => 1,
    ];

    public function __construct(private BotTexts $texts) {}

    public function code(): string
    {
        return 'hangman';
    }

    public function validateContent(array $payload): ValidationResult
    {
        $errors = [];
        $word = trim((string) ($payload['word'] ?? ''));
        $letters = mb_strlen(str_replace(' ', '', $word));

        if ($word === '') {
            $errors['word'] = 'Falta la palabra.';
        } elseif (! preg_match('/^[\p{L} ]+$/u', $word)) {
            $errors['word'] = 'La palabra solo puede tener letras y espacios.';
        } elseif ($letters < 4 || $letters > 20) {
            $errors['word'] = 'La palabra tiene que tener entre 4 y 20 letras.';
        }

        if (trim((string) ($payload['category'] ?? '')) === '') {
            $errors['category'] = 'Falta la categoría.';
        }

        if (isset($payload['hint']) && mb_strlen((string) $payload['hint']) > 200) {
            $errors['hint'] = 'La pista no puede superar los 200 caracteres.';
        }

        return new ValidationResult($errors);
    }

    public function fingerprint(array $payload): string
    {
        return hash('sha256', 'hangman|'.TextNormalizer::normalize((string) ($payload['word'] ?? '')));
    }

    public function buildChallenge(array $payload, array $config): array
    {
        return [
            'word' => mb_strtoupper(trim(preg_replace('/\s+/u', ' ', $payload['word']))),
            'category' => trim($payload['category']),
            'hint' => isset($payload['hint']) && trim($payload['hint']) !== '' ? trim($payload['hint']) : null,
            'rules_text' => $config['rules_text'] ?? '',
            'config' => array_merge(self::DEFAULT_CONFIG, array_intersect_key($config, self::DEFAULT_CONFIG)),
        ];
    }

    public function initialState(array $challenge): array
    {
        return ['guessed' => [], 'wrong' => [], 'words' => [], 'errors' => 0, 'moves' => 0, 'hint_used' => false, 'solved' => false];
    }

    public function intro(array $challenge, array $state): array
    {
        $parts = array_filter([$challenge['rules_text'] ?? '', $this->board($challenge, $state)]);

        return [OutboundMessage::text(implode("\n\n", $parts))];
    }

    public function handleInput(array $challenge, array $state, string $input): MoveResult
    {
        $cfg = $challenge['config'];
        $normalized = TextNormalizer::normalize($input);
        $compact = str_replace(' ', '', $normalized);

        if ($normalized === 'pista') {
            return $this->hint($challenge, $state);
        }

        if ($compact === '' || ! preg_match('/^[a-zñ]+$/u', $compact)) {
            return $this->invalid($state, $this->texts->get('hangman.invalid'), 'format');
        }

        $target = $this->targetLetters($challenge);
        $state['moves']++;

        if (mb_strlen($compact) === 1) {
            $letter = $compact;
            $shown = mb_strtoupper($letter);
            if (in_array($letter, $state['guessed'], true) || in_array($letter, $state['wrong'], true)) {
                $state['moves']--;

                return $this->invalid($state, $this->texts->get('hangman.repeated', ['letter' => $shown]), 'repeated');
            }

            if (in_array($letter, $target, true)) {
                $state['guessed'][] = $letter;
                $state['solved'] = array_diff(array_unique($target), $state['guessed']) === [];
                $feedback = $this->texts->get('hangman.hit', ['letter' => $shown]);
                $correct = true;
            } else {
                $state['wrong'][] = $letter;
                $state['errors']++;
                $feedback = $this->texts->get('hangman.miss', ['letter' => $shown]);
                $correct = false;
            }
            $detail = ['kind' => 'letter', 'correct' => $correct];
        } else {
            $state['words'][] = $compact;
            if ($compact === implode('', $target)) {
                $state['solved'] = true;
                $correct = true;
                $feedback = '';
            } else {
                $state['errors'] += $cfg['word_miss_errors'];
                $correct = false;
                $feedback = $this->texts->get('hangman.word_miss', ['guess' => mb_strtoupper($normalized)]);
            }
            $detail = ['kind' => 'word', 'correct' => $correct];
        }

        return $this->afterMove($challenge, $state, $feedback, $detail);
    }

    public function score(array $challenge, array $state, string $outcome): int
    {
        if ($outcome !== 'won') {
            return 0;
        }
        $cfg = $challenge['config'];

        return max($cfg['min_win_score'], 100 - $cfg['points_per_error'] * $state['errors']);
    }

    public function shareText(array $challenge, array $state, int $number, int $score): string
    {
        $won = $state['solved'];
        $text = $this->texts->get('hangman.share', [
            'number' => $number,
            'errors' => $won ? $state['errors'] : '',
            'errors_word' => $won ? ($state['errors'] === 1 ? 'error' : 'errores') : '',
            'mark' => $won ? '✅' : '❌',
        ]);

        return $this->withBrand(preg_replace('/ {2,}/', ' ', $text));
    }

    public function adminPreview(array $payload): string
    {
        $challenge = $this->buildChallenge($payload, []);
        $board = e($this->board($challenge, $this->initialState($challenge)));
        $hint = $challenge['hint'] ? '<br><small>💡 '.e($challenge['hint']).'</small>' : '';

        return '<div class="wa-bubble">'.nl2br($board).$hint.'<br><small>Respuesta: <b>'.e($challenge['word']).'</b></small></div>';
    }

    // --- internos ---------------------------------------------------------------------------

    private function afterMove(array $challenge, array $state, string $feedback, array $detail): MoveResult
    {
        $cfg = $challenge['config'];
        $lost = ! $state['solved'] && $state['errors'] > $cfg['max_errors'];

        if ($state['solved'] || $lost) {
            $text = $this->texts->get($state['solved'] ? 'hangman.won' : 'hangman.lost', ['word' => $challenge['word']]);
            $body = trim($feedback."\n\n".$text);

            return new MoveResult($state, [OutboundMessage::text($body)], true, true,
                $state['solved'] ? 'won' : 'lost', $state['moves'], $state['hint_used'] ? 1 : 0, $detail);
        }

        $body = trim($feedback."\n\n".$this->board($challenge, $state));

        return new MoveResult($state, [OutboundMessage::text($body)], true, false, null,
            $state['moves'], $state['hint_used'] ? 1 : 0, $detail);
    }

    private function hint(array $challenge, array $state): MoveResult
    {
        $cfg = $challenge['config'];

        if ($challenge['hint'] === null) {
            return $this->invalid($state, $this->texts->get('hangman.no_hint'), 'no_hint');
        }
        if ($state['hint_used']) {
            return $this->invalid($state, $this->texts->get('hangman.hint_used', ['hint' => $challenge['hint']]), 'hint_repeated');
        }
        if ($cfg['max_errors'] < $state['errors'] + $cfg['hint_cost']) {
            return $this->invalid($state, $this->texts->get('hangman.hint_no_lives'), 'hint_no_lives');
        }

        $state['hint_used'] = true;
        $state['errors'] += $cfg['hint_cost'];
        $state['moves']++;
        $feedback = $this->texts->get('hangman.hint', ['hint' => $challenge['hint'], 'cost' => $cfg['hint_cost']]);

        return $this->afterMove($challenge, $state, $feedback, ['kind' => 'hint']);
    }

    private function invalid(array $state, string $text, string $reason): MoveResult
    {
        return new MoveResult($state, [OutboundMessage::text($text)], false,
            attempts: $state['moves'], hintsUsed: $state['hint_used'] ? 1 : 0, detail: ['reason' => $reason]);
    }

    /** Letras normalizadas de la palabra, sin espacios (Á => a, conserva Ñ). */
    private function targetLetters(array $challenge): array
    {
        return mb_str_split(str_replace(' ', '', TextNormalizer::normalize($challenge['word'])));
    }

    private function board(array $challenge, array $state): string
    {
        $cells = [];
        foreach (mb_str_split($challenge['word']) as $char) {
            if ($char === ' ') {
                $cells[] = ' ';

                continue;
            }
            $letter = TextNormalizer::normalize($char);
            $cells[] = ($state['solved'] || in_array($letter, $state['guessed'], true)) ? $char : '_';
        }

        $wrong = $state['wrong'] ? implode(', ', array_map('mb_strtoupper', $state['wrong'])) : '—';
        $lives = max(0, $challenge['config']['max_errors'] - $state['errors']);

        return $this->texts->get('hangman.board', [
            'board' => implode(' ', $cells),
            'category' => $challenge['category'],
            'wrong' => $wrong,
            'lives' => $lives,
        ]);
    }
}

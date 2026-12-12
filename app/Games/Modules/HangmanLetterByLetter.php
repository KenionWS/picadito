<?php

namespace App\Games\Modules;

use App\Bot\OutboundMessage;
use App\Games\MoveResult;
use App\Games\SharesBrand;
use App\Support\BotTexts;
use App\Support\TextNormalizer;

/**
 * Palabra oculta de a una letra por mensaje, como se jugaba hasta diciembre de 2026: 6 errores permitidos.
 * Solo termina de jugar los desafíos que se publicaron con esas reglas (su snapshot no tiene max_moves).
 */
class HangmanLetterByLetter
{
    use SharesBrand;

    private const TEXTS = [
        'board' => "{board}\n\n🔤 Categoría: {category}\n❌ Letras usadas: {wrong}\n❤️ Errores restantes: {lives}",
        'invalid' => 'Mandá *una letra* o arriesgá la palabra completa. Si querés una ayuda, escribí *PISTA*.',
        'repeated' => 'Ya probaste la *{letter}*. Elegí otra.',
        'hit' => '✅ ¡Sí! La *{letter}* está.',
        'miss' => '❌ La *{letter}* no está.',
        'word_miss' => '❌ No es *{guess}*. Arriesgar mal cuenta doble.',
        'hint' => '💡 Pista: {hint} (te cuesta {cost} error)',
        'no_hint' => 'Este desafío no tiene pista 🤷',
        'hint_no_lives' => 'No te quedan errores para pagar la pista. ¡A jugársela! 💪',
        'hint_used' => '💡 La pista era: {hint}',
        'won' => '🎉 ¡La palabra era *{word}*!',
        'lost' => '💀 Te quedaste sin intentos. La palabra era *{word}*.',
        'share' => 'Palabra oculta #{number} 🔤 {errors} {errors_word} {mark}',
    ];

    public function __construct(private BotTexts $texts) {}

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
            return $this->invalid($state, $this->text('invalid'), 'format');
        }

        $target = $this->targetLetters($challenge);
        $state['moves']++;

        if (mb_strlen($compact) === 1) {
            $letter = $compact;
            $shown = mb_strtoupper($letter);
            if (in_array($letter, $state['guessed'], true) || in_array($letter, $state['wrong'], true)) {
                $state['moves']--;

                return $this->invalid($state, $this->text('repeated', ['letter' => $shown]), 'repeated');
            }

            if (in_array($letter, $target, true)) {
                $state['guessed'][] = $letter;
                $state['solved'] = array_diff(array_unique($target), $state['guessed']) === [];
                $feedback = $this->text('hit', ['letter' => $shown]);
                $correct = true;
            } else {
                $state['wrong'][] = $letter;
                $state['errors']++;
                $feedback = $this->text('miss', ['letter' => $shown]);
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
                $feedback = $this->text('word_miss', ['guess' => mb_strtoupper($normalized)]);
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
        $text = $this->text('share', [
            'number' => $number,
            'errors' => $won ? $state['errors'] : '',
            'errors_word' => $won ? ($state['errors'] === 1 ? 'error' : 'errores') : '',
            'mark' => $won ? '✅' : '❌',
        ]);

        return $this->withBrand(preg_replace('/ {2,}/', ' ', $text));
    }

    // --- internos ---------------------------------------------------------------------------

    private function text(string $key, array $vars = []): string
    {
        return $this->texts->fill(self::TEXTS[$key], $vars);
    }

    private function afterMove(array $challenge, array $state, string $feedback, array $detail): MoveResult
    {
        $cfg = $challenge['config'];
        $lost = ! $state['solved'] && $state['errors'] > $cfg['max_errors'];

        if ($state['solved'] || $lost) {
            $text = $this->text($state['solved'] ? 'won' : 'lost', ['word' => $challenge['word']]);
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
            return $this->invalid($state, $this->text('no_hint'), 'no_hint');
        }
        if ($state['hint_used']) {
            return $this->invalid($state, $this->text('hint_used', ['hint' => $challenge['hint']]), 'hint_repeated');
        }
        if ($cfg['max_errors'] < $state['errors'] + $cfg['hint_cost']) {
            return $this->invalid($state, $this->text('hint_no_lives'), 'hint_no_lives');
        }

        $state['hint_used'] = true;
        $state['errors'] += $cfg['hint_cost'];
        $state['moves']++;
        $feedback = $this->text('hint', ['hint' => $challenge['hint'], 'cost' => $cfg['hint_cost']]);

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

        return $this->text('board', [
            'board' => implode(' ', $cells),
            'category' => $challenge['category'],
            'wrong' => $wrong,
            'lives' => $lives,
        ]);
    }
}

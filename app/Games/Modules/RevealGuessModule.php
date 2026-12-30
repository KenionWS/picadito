<?php

namespace App\Games\Modules;

use App\Bot\OutboundMessage;
use App\Games\GameModule;
use App\Games\MoveResult;
use App\Games\SharesBrand;
use App\Support\BotTexts;
use App\Support\TextNormalizer;

/**
 * Base de los juegos de respuesta libre que destapan pistas (Adiviná quién, Emojis, Refrán roto).
 * Hay una respuesta por etapa: una respuesta mal o PISTA destapan la siguiente; errar en la última pierde.
 * El puntaje depende de la etapa en la que acierta (config.points).
 * Se acepta la respuesta exacta, un alias o un typo leve (Levenshtein ≤ 2 con 8+ letras); el fuzzy queda marcado.
 */
abstract class RevealGuessModule implements GameModule
{
    use SharesBrand;

    public function __construct(protected BotTexts $texts) {}

    /** Cuántas etapas tiene (la primera es sin pistas extra). */
    abstract protected function stages(array $challenge): int;

    /** Lo que ve el jugador en la etapa actual. */
    abstract protected function board(array $challenge, array $state): string;

    public function fingerprint(array $payload): string
    {
        return hash('sha256', $this->code().'|'.TextNormalizer::normalize((string) ($payload['answer'] ?? '')));
    }

    public function initialState(array $challenge): array
    {
        return ['stage' => 0, 'guesses' => [], 'solved' => false, 'fuzzy' => false];
    }

    public function intro(array $challenge, array $state): array
    {
        return [OutboundMessage::text(trim(($challenge['rules_text'] ?? '')."\n\n".$this->board($challenge, $state)))];
    }

    public function handleInput(array $challenge, array $state, string $input): MoveResult
    {
        $normalized = TextNormalizer::normalize($input);
        $last = $this->stages($challenge) - 1;

        if ($normalized === '') {
            return $this->invalid($state, $this->texts->get($this->code().'.invalid'), 'format');
        }

        if ($normalized === 'pista') {
            if ($state['stage'] >= $last) {
                return $this->invalid($state, $this->texts->get($this->code().'.no_more_hints'), 'no_more_hints');
            }
            $state['stage']++;

            return new MoveResult($state, [OutboundMessage::text($this->board($challenge, $state))], true,
                attempts: count($state['guesses']), hintsUsed: $state['stage'], detail: ['kind' => 'hint']);
        }

        $match = $this->match($input, $challenge);
        $state['guesses'][] = mb_substr(trim($input), 0, 100);

        if ($match !== null) {
            $state['solved'] = true;
            $state['fuzzy'] = $match === 'fuzzy';
            $text = $this->texts->get($this->code().'.won', ['answer' => $challenge['answer']]);

            return new MoveResult($state, [OutboundMessage::text($text)], true, true, 'won',
                count($state['guesses']), $state['stage'], ['correct' => true, 'fuzzy' => $match === 'fuzzy']);
        }

        if ($state['stage'] >= $last) {
            $text = $this->texts->get($this->code().'.lost', ['answer' => $challenge['answer']]);

            return new MoveResult($state, [OutboundMessage::text($text)], true, true, 'lost',
                count($state['guesses']), $state['stage'], ['correct' => false]);
        }

        $state['stage']++;
        $body = $this->texts->get($this->code().'.miss')."\n\n".$this->board($challenge, $state);

        return new MoveResult($state, [OutboundMessage::text($body)], true, false, null,
            count($state['guesses']), $state['stage'], ['correct' => false]);
    }

    public function score(array $challenge, array $state, string $outcome): int
    {
        return $outcome === 'won' ? (int) ($challenge['config']['points'][$state['stage']] ?? 0) : 0;
    }

    /** 'exact', 'fuzzy' (vale, pero queda marcada para revisarla) o null si no es. */
    protected function match(string $input, array $challenge): ?string
    {
        return TextNormalizer::matchAnswer($input, $challenge['answer'], $challenge['aliases']);
    }

    protected function invalid(array $state, string $text, string $reason): MoveResult
    {
        return new MoveResult($state, [OutboundMessage::text($text)], false,
            attempts: count($state['guesses']), hintsUsed: $state['stage'], detail: ['reason' => $reason]);
    }

    /** Valida answer, aliases y category (comunes a estos juegos). */
    protected function validateAnswer(array $payload): array
    {
        $errors = [];
        if (trim((string) ($payload['answer'] ?? '')) === '') {
            $errors['answer'] = 'Falta la respuesta.';
        }
        if (isset($payload['aliases']) && ! is_array($payload['aliases'])) {
            $errors['aliases'] = 'Los alias tienen que ser una lista.';
        }
        if (trim((string) ($payload['category'] ?? '')) === '') {
            $errors['category'] = 'Falta la categoría.';
        }

        return $errors;
    }

    protected function baseChallenge(array $payload, array $config, array $defaults): array
    {
        return [
            'answer' => trim($payload['answer']),
            'aliases' => array_values(array_filter(array_map('trim', $payload['aliases'] ?? []))),
            'category' => trim($payload['category']),
            'rules_text' => $config['rules_text'] ?? '',
            'config' => array_merge($defaults, array_intersect_key($config, $defaults)),
        ];
    }
}

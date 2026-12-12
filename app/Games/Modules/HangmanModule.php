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
 * Lunes: Palabra oculta, en pocas jugadas para gastar pocos mensajes. La primera son 5 letras juntas, gratis.
 * Después, en cada jugada se arriesga la palabra, se piden más letras (separadas por espacios) o la pista.
 * La última jugada es solo para arriesgar. Se puede arriesgar desde el principio.
 * Puntaje: 100 − 10 por letra extra − 10 por la pista − 20 por palabra errada (mínimo 10); 0 si pierde.
 *
 * Los desafíos publicados con las reglas anteriores (sin max_moves) siguen en HangmanLetterByLetter.
 */
class HangmanModule implements GameModule
{
    use SharesBrand;

    public const DEFAULT_CONFIG = [
        'max_moves' => 4,
        'first_letters' => 5,
        'points_per_letter' => 10,
        'points_hint' => 10,
        'points_word_miss' => 20,
        'min_win_score' => 10,
    ];

    private HangmanLetterByLetter $previous;

    public function __construct(private BotTexts $texts)
    {
        $this->previous = new HangmanLetterByLetter($texts);
    }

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
        if (self::isPrevious($challenge)) {
            return $this->previous->initialState($challenge);
        }

        return ['asked' => [], 'extra' => 0, 'words' => [], 'hint_used' => false, 'moves' => 0, 'solved' => false];
    }

    public function intro(array $challenge, array $state): array
    {
        if (self::isPrevious($challenge)) {
            return $this->previous->intro($challenge, $state);
        }

        return [OutboundMessage::text(implode("\n\n", array_filter([$challenge['rules_text'] ?? '', $this->board($challenge, $state)])))];
    }

    public function handleInput(array $challenge, array $state, string $input): MoveResult
    {
        if (self::isPrevious($challenge)) {
            return $this->previous->handleInput($challenge, $state, $input);
        }

        $normalized = TextNormalizer::normalize($input);
        $compact = str_replace(' ', '', $normalized);
        $target = $this->targetLetters($challenge);

        if ($compact === implode('', $target)) {
            $state['words'][] = $compact;
            $state['solved'] = true;

            return $this->afterMove($challenge, $state, '', ['kind' => 'word', 'correct' => true]);
        }

        if ($normalized !== 'pista' && ! preg_match('/^[a-zñ]+$/u', $compact)) {
            return $this->invalid($state, $this->texts->get($state['asked'] === [] ? 'hangman.first_invalid' : 'hangman.format'), 'format');
        }

        $letters = mb_str_split($compact);
        $separated = ! preg_match('/[^ ]{2}/u', $normalized);
        $last = $this->movesLeft($challenge, $state) === 1;

        // Primera tanda: 5 letras, juntas o separadas. En la última jugada ya no hay letras para pedir.
        if ($state['asked'] === [] && ! $last) {
            $first = $challenge['config']['first_letters'];
            if (count($letters) === $first && count(array_unique($letters)) === $first && $normalized !== 'pista') {
                return $this->letters($challenge, $state, $letters, false);
            }
            if ($separated || $normalized === 'pista' || count($letters) !== count($target)) {
                return $this->invalid($state, $this->texts->get('hangman.first_invalid'), 'first_letters');
            }
        }

        if ($normalized === 'pista') {
            return $this->hint($challenge, $state, $last);
        }

        if ($separated) {
            if ($last) {
                return $this->invalid($state, $this->texts->get('hangman.only_word'), 'only_word');
            }
            $fresh = array_values(array_unique(array_diff($letters, $state['asked'])));

            return $fresh === []
                ? $this->invalid($state, $this->texts->get('hangman.asked_before'), 'repeated')
                : $this->letters($challenge, $state, $fresh, true);
        }

        if (count($letters) !== count($target)) {
            return $this->invalid($state, $this->texts->get('hangman.word_length', [
                'guess' => mb_strtoupper($normalized), 'letters' => count($letters), 'total' => count($target),
            ]), 'word_length');
        }
        if (in_array($compact, $state['words'], true)) {
            return $this->invalid($state, $this->texts->get('hangman.word_before', ['guess' => mb_strtoupper($normalized)]), 'repeated');
        }

        $state['words'][] = $compact;

        return $this->afterMove($challenge, $state, $this->texts->get('hangman.word_wrong', ['guess' => mb_strtoupper($normalized)]),
            ['kind' => 'word', 'correct' => false]);
    }

    public function score(array $challenge, array $state, string $outcome): int
    {
        if (self::isPrevious($challenge)) {
            return $this->previous->score($challenge, $state, $outcome);
        }

        return $outcome === 'won' ? $this->points($challenge, $state) : 0;
    }

    public function shareText(array $challenge, array $state, int $number, int $score): string
    {
        if (self::isPrevious($challenge)) {
            return $this->previous->shareText($challenge, $state, $number, $score);
        }

        return $this->withBrand($this->texts->get('hangman.share_moves', [
            'number' => $number,
            'result' => ($state['solved'] ? $state['moves'] : 'X').'/'.$challenge['config']['max_moves'],
            'mark' => $state['solved'] ? '✅' : '❌',
        ]));
    }

    public function adminPreview(array $payload): string
    {
        $challenge = $this->buildChallenge($payload, []);
        $board = e($this->board($challenge, $this->initialState($challenge)));
        $hint = $challenge['hint'] ? '<br><small>💡 '.e($challenge['hint']).'</small>' : '';

        return '<div class="wa-bubble">'.nl2br($board).$hint.'<br><small>Respuesta: <b>'.e($challenge['word']).'</b></small></div>';
    }

    // --- internos ---------------------------------------------------------------------------

    private static function isPrevious(array $challenge): bool
    {
        return ! isset($challenge['config']['max_moves']);
    }

    /** @param  string[]  $letters  letras nuevas, sin repetir */
    private function letters(array $challenge, array $state, array $letters, bool $paid): MoveResult
    {
        $target = $this->targetLetters($challenge);
        $state['asked'] = [...$state['asked'], ...$letters];
        $state['extra'] += $paid ? count($letters) : 0;
        $state['solved'] = array_diff($target, $state['asked']) === [];

        $found = array_intersect($letters, $target);
        $missing = array_diff($letters, $target);
        $feedback = implode("\n", array_filter([
            $found ? $this->texts->get('hangman.found', ['letters' => self::show($found)]) : '',
            $missing ? $this->texts->get('hangman.missing', ['letters' => self::show($missing)]) : '',
        ]));

        return $this->afterMove($challenge, $state, $feedback, ['kind' => 'letters', 'found' => count($found), 'missing' => count($missing)]);
    }

    private function hint(array $challenge, array $state, bool $last): MoveResult
    {
        if ($challenge['hint'] === null) {
            return $this->invalid($state, $this->texts->get('hangman.no_hint'), 'no_hint');
        }
        if ($state['hint_used']) {
            return $this->invalid($state, $this->texts->get('hangman.hint_used', ['hint' => $challenge['hint']]), 'hint_repeated');
        }
        if ($last) {
            return $this->invalid($state, $this->texts->get('hangman.only_word'), 'only_word');
        }

        $state['hint_used'] = true;

        return $this->afterMove($challenge, $state, $this->texts->get('hangman.clue', ['hint' => $challenge['hint']]), ['kind' => 'hint']);
    }

    private function afterMove(array $challenge, array $state, string $feedback, array $detail): MoveResult
    {
        $state['moves']++;
        $finished = $state['solved'] || $this->movesLeft($challenge, $state) === 0;
        $text = $finished
            ? $this->texts->get($state['solved'] ? 'hangman.won' : 'hangman.lost', ['word' => $challenge['word']])
            : $this->board($challenge, $state);

        return new MoveResult($state, [OutboundMessage::text(trim($feedback."\n\n".$text))], true, $finished,
            $finished ? ($state['solved'] ? 'won' : 'lost') : null, $state['moves'], $state['hint_used'] ? 1 : 0, $detail);
    }

    private function invalid(array $state, string $text, string $reason): MoveResult
    {
        return new MoveResult($state, [OutboundMessage::text($text)], false,
            attempts: $state['moves'], hintsUsed: $state['hint_used'] ? 1 : 0, detail: ['reason' => $reason]);
    }

    private function movesLeft(array $challenge, array $state): int
    {
        return $challenge['config']['max_moves'] - $state['moves'];
    }

    /** Los puntos que se lleva si la saca ahora. */
    private function points(array $challenge, array $state): int
    {
        $cfg = $challenge['config'];
        $misses = count($state['words']) - ($state['solved'] && $this->lastWordHit($challenge, $state) ? 1 : 0);

        return max($cfg['min_win_score'], 100
            - $cfg['points_per_letter'] * $state['extra']
            - ($state['hint_used'] ? $cfg['points_hint'] : 0)
            - $cfg['points_word_miss'] * $misses);
    }

    private function lastWordHit(array $challenge, array $state): bool
    {
        return end($state['words']) === implode('', $this->targetLetters($challenge));
    }

    /** Letras normalizadas de la palabra, sin espacios (Á => a, conserva Ñ). */
    private function targetLetters(array $challenge): array
    {
        return mb_str_split(str_replace(' ', '', TextNormalizer::normalize($challenge['word'])));
    }

    private static function show(array $letters): string
    {
        return implode(' ', array_map('mb_strtoupper', $letters));
    }

    private function board(array $challenge, array $state): string
    {
        $cells = [];
        foreach (mb_str_split($challenge['word']) as $char) {
            $cells[] = $char === ' ' || in_array(TextNormalizer::normalize($char), $state['asked'], true) ? $char : '_';
        }

        $left = $this->movesLeft($challenge, $state);
        $next = match (true) {
            $left === 1 => 'hangman.next_last',
            $state['asked'] === [] => 'hangman.next_first',
            $challenge['hint'] !== null && ! $state['hint_used'] => 'hangman.next_hint',
            default => 'hangman.next',
        };

        return $this->texts->get('hangman.word', [
            'board' => implode(' ', $cells),
            'category' => $challenge['category'],
            'letters' => count($this->targetLetters($challenge)),
            'asked' => $state['asked'] ? "\n".$this->texts->get('hangman.asked', ['letters' => self::show($state['asked'])]) : '',
        ])."\n\n".$this->texts->get($next, ['left' => $left, 'points' => $this->points($challenge, $state)]);
    }
}

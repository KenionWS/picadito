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
 * Sábado: ¿Qué sigue? 3 series (números, letras, palabras): hay que descubrir la regla y mandar lo que sigue.
 * Dos intentos por serie: el primero vale 100; si erra o pide PISTA, se destapa la pista y el segundo vale 50.
 * Puntaje: promedio de las 3. Gana si el promedio es ≥ 50 (el puntaje cuenta igual si no llega).
 */
class SeriesModule implements GameModule
{
    use SharesBrand;

    public const DEFAULT_CONFIG = ['series' => 3, 'points' => [100, 50], 'win_threshold' => 50];

    public function __construct(private BotTexts $texts) {}

    public function code(): string
    {
        return 'series';
    }

    public function validateContent(array $payload): ValidationResult
    {
        $series = $payload['series'] ?? null;
        if (! is_array($series) || count($series) !== self::DEFAULT_CONFIG['series']) {
            return new ValidationResult(['series' => 'Tiene que haber exactamente 3 series.']);
        }

        $errors = [];
        $labels = ['sequence' => 'la serie', 'answer' => 'la respuesta', 'hint' => 'la pista', 'explanation' => 'la explicación'];
        foreach (array_values($series) as $i => $s) {
            foreach ($labels as $field => $label) {
                if (trim((string) ($s[$field] ?? '')) === '') {
                    $errors["series.$i.$field"] = 'Falta '.$label.' de la número '.($i + 1).'.';
                }
            }
            if (isset($s['aliases']) && ! is_array($s['aliases'])) {
                $errors["series.$i.aliases"] = 'Las otras respuestas válidas tienen que ser una lista.';
            }
        }

        return new ValidationResult($errors);
    }

    public function fingerprint(array $payload): string
    {
        $series = array_map(fn ($s) => TextNormalizer::normalize((string) ($s['sequence'] ?? '')), $payload['series'] ?? []);
        sort($series);

        return hash('sha256', 'series|'.implode('|', $series));
    }

    public function buildChallenge(array $payload, array $config): array
    {
        return [
            'series' => array_map(fn ($s) => [
                'sequence' => trim($s['sequence']),
                'answer' => trim((string) $s['answer']),
                'aliases' => array_values(array_filter(array_map('trim', $s['aliases'] ?? []), fn ($a) => $a !== '')),
                'hint' => trim($s['hint']),
                'explanation' => trim($s['explanation']),
            ], array_values($payload['series'])),
            'rules_text' => $config['rules_text'] ?? '',
            'config' => array_merge(self::DEFAULT_CONFIG, array_intersect_key($config, self::DEFAULT_CONFIG)),
        ];
    }

    /** done: los puntos de cada serie terminada. hinted: si en la actual ya se destapó la pista. */
    public function initialState(array $challenge): array
    {
        return ['done' => [], 'hinted' => false, 'guesses' => 0, 'hints' => 0];
    }

    public function intro(array $challenge, array $state): array
    {
        return [OutboundMessage::text(trim(($challenge['rules_text'] ?? '')."\n\n".$this->board($challenge, $state)))];
    }

    public function handleInput(array $challenge, array $state, string $input): MoveResult
    {
        $normalized = TextNormalizer::normalize($input);
        if ($normalized === '') {
            return $this->invalid($state, 'series.invalid', 'format');
        }

        if ($normalized === 'pista') {
            if ($state['hinted']) {
                return $this->invalid($state, 'series.no_more_hints', 'no_more_hints');
            }
            $state['hinted'] = true;
            $state['hints']++;

            return $this->result($state, $this->board($challenge, $state), ['kind' => 'hint']);
        }

        $n = count($state['done']);
        $current = $challenge['series'][$n];
        $right = self::matches($input, $current);
        $state['guesses']++;
        $detail = ['series' => $n + 1, 'correct' => $right];

        if (! $right && ! $state['hinted']) {
            $state['hinted'] = true;

            return $this->result($state, $this->texts->get('series.miss')."\n\n".$this->board($challenge, $state), $detail);
        }

        $points = $right ? (int) $challenge['config']['points'][$state['hinted'] ? 1 : 0] : 0;
        $state['done'][] = $points;
        $state['hinted'] = false;
        $feedback = $this->texts->get($right ? 'series.right' : 'series.wrong', [
            'answer' => $current['answer'], 'explanation' => $current['explanation'], 'points' => $points,
        ]);

        if (count($state['done']) < count($challenge['series'])) {
            return $this->result($state, $feedback."\n\n".$this->board($challenge, $state), $detail);
        }

        $average = $this->average($state);
        $won = $average >= $challenge['config']['win_threshold'];
        $end = $this->texts->get($won ? 'series.won' : 'series.lost', [
            'hits' => count(array_filter($state['done'])), 'total' => count($state['done']), 'threshold' => $challenge['config']['win_threshold'],
        ]);

        return new MoveResult($state, [OutboundMessage::text($feedback."\n\n".$end)], true, true,
            $won ? 'won' : 'lost', $state['guesses'], $state['hints'], $detail);
    }

    public function score(array $challenge, array $state, string $outcome): int
    {
        return $this->average($state);
    }

    public function shareText(array $challenge, array $state, int $number, int $score): string
    {
        $full = $challenge['config']['points'][0];
        $marks = implode('', array_map(fn ($p) => $p >= $full ? '🟩' : ($p > 0 ? '🟨' : '🟥'), $state['done']));

        return $this->withBrand($this->texts->get('series.share', ['number' => $number, 'marks' => $marks]));
    }

    public function adminPreview(array $payload): string
    {
        $html = '';
        foreach ($this->buildChallenge($payload, [])['series'] as $s) {
            $also = $s['aliases'] ? ' (también '.implode(', ', $s['aliases']).')' : '';
            $html .= '<div class="wa-bubble"><b>'.e($s['sequence']).'</b><br><small>Respuesta: <b>'.e($s['answer']).'</b>'.e($also)
                .'<br>Pista: '.e($s['hint']).'<br>Explicación: '.e($s['explanation']).'</small></div>';
        }

        return $html;
    }

    /**
     * Los números tienen que ser exactos, pero se aceptan con algo de texto alrededor ("es 42") o con punto de miles.
     * El resto, como en los otros juegos de respuesta libre.
     */
    public static function matches(string $input, array $series): bool
    {
        $words = [];
        foreach ([$series['answer'], ...$series['aliases']] as $valid) {
            if (! preg_match('/^\d+$/', $valid)) {
                $words[] = $valid;
            } elseif (preg_match_all('/\d+/', preg_replace('/(?<=\d)[.,](?=\d{3}(\D|$))/', '', $input), $m) === 1 && ltrim($m[0][0], '0') === ltrim($valid, '0')) {
                return true;
            }
        }

        return $words !== [] && TextNormalizer::matchAnswer($input, $words[0], array_slice($words, 1)) !== null;
    }

    private function board(array $challenge, array $state): string
    {
        $n = count($state['done']);
        $current = $challenge['series'][$n];
        $points = $challenge['config']['points'];

        return $this->texts->get($state['hinted'] ? 'series.board_hint' : 'series.board', [
            'n' => $n + 1, 'total' => count($challenge['series']), 'sequence' => $current['sequence'], 'hint' => $current['hint'],
            'points' => $points[$state['hinted'] ? 1 : 0],
        ]);
    }

    private function average(array $state): int
    {
        return $state['done'] ? (int) round(array_sum($state['done']) / count($state['done'])) : 0;
    }

    private function result(array $state, string $text, array $detail): MoveResult
    {
        return new MoveResult($state, [OutboundMessage::text($text)], true, attempts: $state['guesses'], hintsUsed: $state['hints'], detail: $detail);
    }

    private function invalid(array $state, string $key, string $reason): MoveResult
    {
        return new MoveResult($state, [OutboundMessage::text($this->texts->get($key))], false,
            attempts: $state['guesses'], hintsUsed: $state['hints'], detail: ['reason' => $reason]);
    }
}

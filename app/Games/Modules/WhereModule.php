<?php

namespace App\Games\Modules;

use App\Bot\OutboundMessage;
use App\Games\Countries;
use App\Games\GameModule;
use App\Games\MoveResult;
use App\Games\SharesBrand;
use App\Games\ValidationResult;
use App\Support\BotTexts;
use App\Support\TextNormalizer;

/**
 * ¿Dónde queda?: hay un país secreto y 6 intentos. Cada país errado dice a cuántos km está el secreto y para qué lado.
 * Con PISTA se destapa una ayuda escrita, que no gasta intento. Un país que no se reconoce o repetido tampoco.
 * Puntaje: 100 − 15 × (intentos − 1) − 15 por la pista (mínimo 10); 0 si pierde.
 */
class WhereModule implements GameModule
{
    use SharesBrand;

    public const DEFAULT_CONFIG = ['max_attempts' => 6, 'points_step' => 15, 'points_hint' => 15, 'min_win_score' => 10];

    public function __construct(private BotTexts $texts) {}

    public function code(): string
    {
        return 'where';
    }

    public function validateContent(array $payload): ValidationResult
    {
        $errors = [];
        if (Countries::find((string) ($payload['country'] ?? '')) === null) {
            $errors['country'] = 'Elegí un país de la lista.';
        }
        if (trim((string) ($payload['hint'] ?? '')) === '') {
            $errors['hint'] = 'Falta la pista.';
        }

        return new ValidationResult($errors);
    }

    /** Un país secreto no se repite, aunque cambie la pista. */
    public function fingerprint(array $payload): string
    {
        $country = (string) ($payload['country'] ?? '');

        return hash('sha256', 'where|'.TextNormalizer::normalize(Countries::find($country) ?? $country));
    }

    public function buildChallenge(array $payload, array $config): array
    {
        return [
            'country' => Countries::find($payload['country']),
            'hint' => trim($payload['hint']),
            'rules_text' => $config['rules_text'] ?? '',
            'config' => array_merge(self::DEFAULT_CONFIG, array_intersect_key($config, self::DEFAULT_CONFIG)),
        ];
    }

    /** guesses: [{country, km, arrow}] de cada país errado; el acertado va con km 0. */
    public function initialState(array $challenge): array
    {
        return ['guesses' => [], 'hinted' => false, 'solved' => false];
    }

    public function intro(array $challenge, array $state): array
    {
        return [OutboundMessage::text(trim(($challenge['rules_text'] ?? '')."\n\n".$this->board($challenge, $state)))];
    }

    public function handleInput(array $challenge, array $state, string $input): MoveResult
    {
        if (TextNormalizer::normalize($input) === 'pista') {
            if ($state['hinted']) {
                return $this->invalid($state, $this->texts->get('where.no_more_hints'), 'no_more_hints');
            }
            $state['hinted'] = true;

            return $this->result($state, $this->board($challenge, $state), ['kind' => 'hint']);
        }

        $country = Countries::find($input);
        if ($country === null) {
            return $this->invalid($state, $this->texts->get('where.unknown'), 'format');
        }
        if (in_array($country, array_column($state['guesses'], 'country'), true)) {
            return $this->invalid($state, $this->texts->get('where.repeated', ['country' => $country]), 'repeated');
        }

        $right = $country === $challenge['country'];
        $state['guesses'][] = ['country' => $country, 'km' => $right ? 0 : Countries::distance($country, $challenge['country']),
            'arrow' => $right ? '' : Countries::arrow($country, $challenge['country'])];
        $attempts = count($state['guesses']);

        if ($right) {
            $state['solved'] = true;
            $text = $this->texts->get('where.won', ['country' => $country, 'attempts' => $attempts, 'tries' => $attempts === 1 ? 'intento' : 'intentos']);

            return $this->result($state, $text, ['correct' => true], 'won');
        }
        if ($attempts >= $challenge['config']['max_attempts']) {
            $text = $this->rows($state)."\n\n".$this->texts->get('where.lost', ['country' => $challenge['country']]);

            return $this->result($state, $text, ['correct' => false], 'lost');
        }

        return $this->result($state, $this->board($challenge, $state), ['correct' => false]);
    }

    public function score(array $challenge, array $state, string $outcome): int
    {
        if ($outcome !== 'won') {
            return 0;
        }
        $config = $challenge['config'];

        return max($config['min_win_score'], 100 - $config['points_step'] * (count($state['guesses']) - 1) - ($state['hinted'] ? $config['points_hint'] : 0));
    }

    public function shareText(array $challenge, array $state, int $number, int $score): string
    {
        $marks = implode('', array_map(fn ($g) => match (true) {
            $g['country'] === $challenge['country'] => '✅',
            $g['km'] < 1000 => '🟩',
            $g['km'] < 2500 => '🟨',
            $g['km'] < 5000 => '🟧',
            default => '🟥',
        }, $state['guesses']));

        return $this->withBrand($this->texts->get('where.share', [
            'number' => $number,
            'attempts' => $state['solved'] ? count($state['guesses']) : 'X',
            'max' => $challenge['config']['max_attempts'],
            'hint' => $state['hinted'] ? ' 💡' : '',
            'marks' => $marks,
        ]));
    }

    public function adminPreview(array $payload): string
    {
        $challenge = $this->buildChallenge($payload, []);
        $html = '<div class="wa-bubble">Respuesta: <b>'.e($challenge['country']).'</b><br>💡 '.e($challenge['hint']).'<br><small>Si dicen…';
        foreach (['Argentina', 'España', 'China'] as $guess) {
            if ($guess !== $challenge['country']) {
                $html .= '<br>'.e($this->row(['country' => $guess, 'km' => Countries::distance($guess, $challenge['country']), 'arrow' => Countries::arrow($guess, $challenge['country'])]));
            }
        }

        return $html.'</small></div>';
    }

    private function board(array $challenge, array $state): string
    {
        $left = $challenge['config']['max_attempts'] - count($state['guesses']);
        $parts = [
            $this->rows($state),
            $state['hinted'] ? '💡 '.$challenge['hint'] : '',
            $this->texts->get($state['guesses'] === [] ? 'where.first' : ($left === 1 ? 'where.last' : 'where.next'), ['left' => $left]),
            $state['hinted'] ? '' : $this->texts->get('where.hint_offer', ['points' => $challenge['config']['points_hint']]),
        ];

        return implode("\n\n", array_filter($parts, fn ($p) => $p !== ''));
    }

    private function rows(array $state): string
    {
        return implode("\n", array_map($this->row(...), $state['guesses']));
    }

    private function row(array $guess): string
    {
        return $this->texts->get('where.row', ['country' => $guess['country'], 'km' => number_format($guess['km'], 0, ',', '.'), 'arrow' => $guess['arrow']]);
    }

    private function result(array $state, string $text, array $detail, ?string $outcome = null): MoveResult
    {
        return new MoveResult($state, [OutboundMessage::text($text)], true, $outcome !== null, $outcome,
            count($state['guesses']), (int) $state['hinted'], $detail);
    }

    private function invalid(array $state, string $text, string $reason): MoveResult
    {
        return new MoveResult($state, [OutboundMessage::text($text)], false,
            attempts: count($state['guesses']), hintsUsed: (int) $state['hinted'], detail: ['reason' => $reason]);
    }
}

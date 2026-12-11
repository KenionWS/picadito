<?php

namespace App\Games\Modules;

use App\Bot\OutboundMessage;
use App\Games\GameModule;
use App\Games\MoveResult;
use App\Games\SharesBrand;
use App\Games\ValidationResult;
use App\Support\BotTexts;

/**
 * Miércoles: Código oculto. 4 dígitos sin repetir, 8 intentos.
 * Por cada dígito: 🟢 lugar correcto, 🟡 está en otro lugar, ⚫ no está.
 * Puntaje: 100 − 10 × (intentos − 1); 0 si pierde.
 */
class CodeModule implements GameModule
{
    use SharesBrand;

    public const DEFAULT_CONFIG = ['digits' => 4, 'attempts' => 8, 'points_per_attempt' => 10];

    public function __construct(private BotTexts $texts) {}

    public function code(): string
    {
        return 'code';
    }

    public function validateContent(array $payload): ValidationResult
    {
        $secret = $payload['secret'] ?? null;
        if ($secret === null || $secret === '') {
            return ValidationResult::ok(); // se genera al azar al publicar
        }

        $secret = (string) $secret;
        if (! preg_match('/^\d{4}$/', $secret) || count(array_unique(str_split($secret))) !== 4) {
            return new ValidationResult(['secret' => 'El código tiene que ser de 4 dígitos sin repetir (o vacío para generarlo al azar).']);
        }

        return ValidationResult::ok();
    }

    public function fingerprint(array $payload): string
    {
        $secret = (string) ($payload['secret'] ?? '');

        // Los códigos al azar nunca se consideran repetidos entre sí.
        return hash('sha256', 'code|'.($secret !== '' ? $secret : 'random|'.bin2hex(random_bytes(8))));
    }

    public function buildChallenge(array $payload, array $config): array
    {
        $secret = (string) ($payload['secret'] ?? '');
        if ($secret === '') {
            $digits = range(0, 9);
            shuffle($digits);
            $secret = implode('', array_slice($digits, 0, 4));
        }

        return [
            'secret' => $secret,
            'rules_text' => $config['rules_text'] ?? '',
            'config' => array_merge(self::DEFAULT_CONFIG, array_intersect_key($config, self::DEFAULT_CONFIG)),
        ];
    }

    public function initialState(array $challenge): array
    {
        return ['attempts' => [], 'solved' => false];
    }

    public function intro(array $challenge, array $state): array
    {
        return [OutboundMessage::text(trim(($challenge['rules_text'] ?? '')."\n\n".$this->board($challenge, $state)))];
    }

    public function handleInput(array $challenge, array $state, string $input): MoveResult
    {
        $guess = preg_replace('/\s+/', '', $input);

        if (! preg_match('/^\d{4}$/', $guess) || count(array_unique(str_split($guess))) !== 4) {
            return new MoveResult($state, [OutboundMessage::text($this->texts->get('code.invalid'))], false,
                attempts: count($state['attempts']), detail: ['reason' => 'format']);
        }

        if (in_array($guess, array_column($state['attempts'], 'guess'), true)) {
            return new MoveResult($state, [OutboundMessage::text($this->texts->get('code.repeated', ['guess' => $guess]))], false,
                attempts: count($state['attempts']), detail: ['reason' => 'repeated']);
        }

        $row = '';
        foreach (str_split($guess) as $i => $digit) {
            $row .= match (true) {
                $challenge['secret'][$i] === $digit => '🟢',
                str_contains($challenge['secret'], $digit) => '🟡',
                default => '⚫',
            };
        }

        $state['attempts'][] = ['guess' => $guess, 'row' => $row];
        $state['solved'] = $guess === $challenge['secret'];
        $used = count($state['attempts']);
        $detail = ['correct' => $state['solved']];

        if ($state['solved'] || $used >= $challenge['config']['attempts']) {
            $end = $this->texts->get($state['solved'] ? 'code.won' : 'code.lost', ['secret' => $challenge['secret']]);

            return new MoveResult($state, [OutboundMessage::text($this->history($state)."\n\n".$end)], true, true,
                $state['solved'] ? 'won' : 'lost', $used, 0, $detail);
        }

        return new MoveResult($state, [OutboundMessage::text($this->board($challenge, $state))], true, false, null, $used, 0, $detail);
    }

    public function score(array $challenge, array $state, string $outcome): int
    {
        if ($outcome !== 'won') {
            return 0;
        }

        return max(0, 100 - $challenge['config']['points_per_attempt'] * (count($state['attempts']) - 1));
    }

    public function shareText(array $challenge, array $state, int $number, int $score): string
    {
        $result = ($state['solved'] ? count($state['attempts']) : 'X').'/'.$challenge['config']['attempts'];

        return $this->withBrand($this->texts->get('code.share', ['number' => $number, 'result' => $result])
            ."\n".implode("\n", array_column($state['attempts'], 'row')));
    }

    public function adminPreview(array $payload): string
    {
        $secret = (string) ($payload['secret'] ?? '');

        return '<div class="wa-bubble">🔐 Código: <b>'.e($secret !== '' ? $secret : 'al azar al publicar').'</b></div>';
    }

    private function board(array $challenge, array $state): string
    {
        $history = $state['attempts'] ? $this->history($state)."\n\n" : '';

        return $history.$this->texts->get('code.status', [
            'used' => count($state['attempts']),
            'max' => $challenge['config']['attempts'],
        ]);
    }

    private function history(array $state): string
    {
        return implode("\n", array_map(fn ($a) => '`'.implode(' ', str_split($a['guess'])).'`  '.$a['row'], $state['attempts']));
    }
}

<?php

namespace App\Games\Modules;

use App\Bot\OutboundMessage;
use App\Games\GameModule;
use App\Games\MoveResult;
use App\Games\SharesBrand;
use App\Games\ValidationResult;
use App\Support\BotTexts;

/**
 * Miércoles: Código oculto. 4 dígitos (se pueden repetir), 6 intentos.
 * Feedback con regla Mastermind: cada dígito del secreto cuenta una sola vez.
 * 🟢 lugar correcto, 🟡 está en otro lugar, ⚫ no está (o ya se usaron todos los que había).
 * Puntaje: 100 − 15 × (intentos − 1); 0 si pierde.
 *
 * La config sale de game_types.config (max_attempts, allow_repeats, points_step). Los desafíos publicados
 * antes del cambio tienen en el snapshot las claves viejas (attempts, points_per_attempt, sin allow_repeats)
 * y se siguen jugando con esas reglas.
 */
class CodeModule implements GameModule
{
    use SharesBrand;

    public const DEFAULT_CONFIG = ['digits' => 4, 'max_attempts' => 6, 'allow_repeats' => true, 'points_step' => 15];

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

        if (! preg_match('/^\d{4}$/', (string) $secret)) {
            return new ValidationResult(['secret' => 'El código tiene que ser de 4 dígitos, del 0 al 9 (o vacío para generarlo al azar).']);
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
        $rules = $config['rules_text'] ?? '';
        $config = array_merge(self::DEFAULT_CONFIG, array_intersect_key($config, self::DEFAULT_CONFIG));

        $secret = (string) ($payload['secret'] ?? '');
        if ($secret === '') {
            if ($config['allow_repeats']) {
                $secret = implode('', array_map(fn () => (string) random_int(0, 9), range(1, 4)));
            } else {
                $digits = range(0, 9);
                shuffle($digits);
                $secret = implode('', array_slice($digits, 0, 4));
            }
        }

        return [
            'secret' => $secret,
            'rules_text' => $rules,
            'config' => $config,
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

        $repeats = self::allowRepeats($challenge);
        if (! preg_match('/^\d{4}$/', $guess) || (! $repeats && count(array_unique(str_split($guess))) !== 4)) {
            return new MoveResult($state, [OutboundMessage::text($this->texts->get($repeats ? 'code.invalid' : 'code.invalid_unique'))], false,
                attempts: count($state['attempts']), detail: ['reason' => 'format']);
        }

        if (in_array($guess, array_column($state['attempts'], 'guess'), true)) {
            return new MoveResult($state, [OutboundMessage::text($this->texts->get('code.repeated', ['guess' => $guess]))], false,
                attempts: count($state['attempts']), detail: ['reason' => 'repeated']);
        }

        $row = self::feedback($challenge['secret'], $guess);

        $state['attempts'][] = ['guess' => $guess, 'row' => $row];
        $state['solved'] = $guess === $challenge['secret'];
        $used = count($state['attempts']);
        $detail = ['correct' => $state['solved']];

        if ($state['solved'] || $used >= self::maxAttempts($challenge)) {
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

        $step = (int) ($challenge['config']['points_step'] ?? $challenge['config']['points_per_attempt'] ?? self::DEFAULT_CONFIG['points_step']);

        return max(0, 100 - $step * (count($state['attempts']) - 1));
    }

    public function shareText(array $challenge, array $state, int $number, int $score): string
    {
        $result = ($state['solved'] ? count($state['attempts']) : 'X').'/'.self::maxAttempts($challenge);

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

        return $history.$this->texts->get(self::allowRepeats($challenge) ? 'code.status' : 'code.status_unique', [
            'used' => count($state['attempts']),
            'max' => self::maxAttempts($challenge),
        ]);
    }

    private function history(array $state): string
    {
        return implode("\n", array_map(fn ($a) => '`'.implode(' ', str_split($a['guess'])).'`  '.$a['row'], $state['attempts']));
    }

    /**
     * Feedback con regla Mastermind: primero las posiciones exactas (🟢), que se descuentan del secreto y del
     * intento; después, cada dígito restante del intento es 🟡 si queda uno igual sin usar en el secreto.
     * El resto es ⚫. Con dígitos sin repetir da lo mismo que la regla simple.
     */
    public static function feedback(string $secret, string $guess): string
    {
        $marks = array_fill(0, strlen($guess), '⚫');
        $left = [];   // dígitos del secreto que no acertaron posición, con su cantidad
        $pending = [];

        foreach (str_split($guess) as $i => $digit) {
            if (($secret[$i] ?? null) === $digit) {
                $marks[$i] = '🟢';
            } else {
                $left[$secret[$i]] = ($left[$secret[$i]] ?? 0) + 1;
                $pending[] = $i;
            }
        }

        foreach ($pending as $i) {
            $digit = $guess[$i];
            if (($left[$digit] ?? 0) > 0) {
                $marks[$i] = '🟡';
                $left[$digit]--;
            }
        }

        return implode('', $marks);
    }

    private static function maxAttempts(array $challenge): int
    {
        return (int) ($challenge['config']['max_attempts'] ?? $challenge['config']['attempts'] ?? self::DEFAULT_CONFIG['max_attempts']);
    }

    /** Los snapshots anteriores al cambio no traen allow_repeats: se jugaban sin repetir. */
    private static function allowRepeats(array $challenge): bool
    {
        return (bool) ($challenge['config']['allow_repeats'] ?? false);
    }
}

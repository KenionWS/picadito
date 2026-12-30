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
 * Dos verdades y un verso: 3 rondas de 3 datos; en cada una hay que encontrar el falso. Se contestan las tres juntas, en
 * un solo mensaje ("2 1 3"), y hay un solo intento. Al final se explica cada verso.
 * Puntaje: 100 × aciertos / rondas. Gana con 2 o más.
 */
class LiesModule implements GameModule
{
    use SharesBrand;

    public const DEFAULT_CONFIG = ['rounds' => 3, 'win_hits' => 2];

    private const FACTS = 3;

    /** El ejemplo de las reglas y del tablero: si es la respuesta, la regala. */
    private const EXAMPLE = [2, 1, 3];

    public function __construct(private BotTexts $texts) {}

    public function code(): string
    {
        return 'lies';
    }

    public function validateContent(array $payload): ValidationResult
    {
        $rounds = $payload['rounds'] ?? null;
        if (! is_array($rounds) || count($rounds) !== self::DEFAULT_CONFIG['rounds']) {
            return new ValidationResult(['rounds' => 'Tiene que haber exactamente 3 rondas.']);
        }

        $errors = [];
        foreach (array_values($rounds) as $i => $round) {
            $n = $i + 1;
            $facts = $round['facts'] ?? null;
            if (! is_array($facts) || count(array_filter(array_map(fn ($f) => trim((string) $f), $facts), fn ($f) => $f !== '')) !== self::FACTS || count($facts) !== self::FACTS) {
                $errors["rounds.$i.facts"] = "La ronda $n tiene que tener 3 datos.";
            }
            if (! in_array((string) ($round['lie'] ?? ''), ['1', '2', '3'], true)) {
                $errors["rounds.$i.lie"] = "Falta marcar cuál es el verso de la ronda $n.";
            }
            if (trim((string) ($round['explanation'] ?? '')) === '') {
                $errors["rounds.$i.explanation"] = "Falta la explicación de la ronda $n.";
            }
        }

        $warnings = $errors === [] && array_map('intval', array_column($rounds, 'lie')) === self::EXAMPLE
            ? ['rounds' => 'La respuesta es 2 1 3, igual que el ejemplo de las instrucciones. Cambiá de lugar algún verso.'] : [];

        return new ValidationResult($errors, $warnings);
    }

    public function fingerprint(array $payload): string
    {
        $facts = array_map(fn ($f) => TextNormalizer::normalize((string) $f), array_merge(...array_map(fn ($r) => array_values((array) ($r['facts'] ?? [])), array_values($payload['rounds'] ?? []))));
        sort($facts);

        return hash('sha256', 'lies|'.implode('|', $facts));
    }

    public function buildChallenge(array $payload, array $config): array
    {
        return [
            'rounds' => array_map(fn ($r) => [
                'facts' => array_map('trim', array_values($r['facts'])),
                'lie' => (int) $r['lie'],
                'explanation' => trim($r['explanation']),
            ], array_values($payload['rounds'])),
            'rules_text' => $config['rules_text'] ?? '',
            'config' => array_merge(self::DEFAULT_CONFIG, array_intersect_key($config, self::DEFAULT_CONFIG)),
        ];
    }

    /** answers: el dato elegido en cada ronda (1 a 3). */
    public function initialState(array $challenge): array
    {
        return ['answers' => []];
    }

    public function intro(array $challenge, array $state): array
    {
        $rounds = [];
        foreach ($challenge['rounds'] as $i => $round) {
            $facts = array_map(fn ($n, $fact) => ($n + 1).'. '.$fact, array_keys($round['facts']), $round['facts']);
            $rounds[] = $this->texts->get('lies.round', ['n' => $i + 1, 'facts' => implode("\n", $facts)]);
        }
        $board = $this->texts->get('lies.board', ['rounds' => implode("\n\n", $rounds)]);

        return [OutboundMessage::text(trim(($challenge['rules_text'] ?? '')."\n\n".$board))];
    }

    public function handleInput(array $challenge, array $state, string $input): MoveResult
    {
        $answers = self::parse($input, count($challenge['rounds']));
        if ($answers === null) {
            return new MoveResult($state, [OutboundMessage::text($this->texts->get('lies.invalid'))], false, detail: ['reason' => 'format']);
        }

        $state['answers'] = $answers;
        $lines = [];
        foreach ($challenge['rounds'] as $i => $round) {
            $lines[] = $this->texts->get($answers[$i] === $round['lie'] ? 'lies.right' : 'lies.wrong', [
                'n' => $i + 1, 'lie' => $round['facts'][$round['lie'] - 1], 'explanation' => $round['explanation'],
            ]);
        }

        $hits = $this->hits($challenge, $state);
        $won = $hits >= $challenge['config']['win_hits'];
        $lines[] = $this->texts->get($won ? 'lies.won' : 'lies.lost', ['hits' => $hits, 'total' => count($challenge['rounds']), 'threshold' => $challenge['config']['win_hits']]);

        return new MoveResult($state, [OutboundMessage::text(implode("\n\n", $lines))], true, true,
            $won ? 'won' : 'lost', 1, 0, ['hits' => $hits]);
    }

    public function score(array $challenge, array $state, string $outcome): int
    {
        return (int) round(100 * $this->hits($challenge, $state) / count($challenge['rounds']));
    }

    public function shareText(array $challenge, array $state, int $number, int $score): string
    {
        $marks = '';
        foreach ($challenge['rounds'] as $i => $round) {
            $marks .= ($state['answers'][$i] ?? null) === $round['lie'] ? '🟩' : '🟥';
        }

        return $this->withBrand($this->texts->get('lies.share', ['number' => $number, 'marks' => $marks]));
    }

    public function adminPreview(array $payload): string
    {
        $html = '';
        foreach ($this->buildChallenge($payload, [])['rounds'] as $i => $round) {
            $html .= '<div class="wa-bubble"><b>Ronda '.($i + 1).'</b>';
            foreach ($round['facts'] as $n => $fact) {
                $line = ($n + 1).'. '.e($fact);
                $html .= '<br>'.($n + 1 === $round['lie'] ? '<b>'.$line.' 🤥</b>' : $line);
            }
            $html .= '<br><small>'.e($round['explanation']).'</small></div>';
        }

        return $html;
    }

    /** "2 1 3", "213" o "2, 1 y 3". Null si no son justo esa cantidad de números del 1 al 3. */
    public static function parse(string $input, int $rounds): ?array
    {
        preg_match_all('/\d/', $input, $m);
        $answers = array_map('intval', $m[0]);

        return count($answers) === $rounds && array_diff($answers, range(1, self::FACTS)) === [] ? $answers : null;
    }

    private function hits(array $challenge, array $state): int
    {
        return count(array_filter($challenge['rounds'], fn ($round, $i) => ($state['answers'][$i] ?? null) === $round['lie'], ARRAY_FILTER_USE_BOTH));
    }
}

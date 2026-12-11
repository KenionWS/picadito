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
 * Martes: Ordená. 5 ítems para ordenar por un criterio, 3 intentos con feedback por posición.
 * Puntaje: 100 / 70 / 40 según el intento; si no lo resuelve, 10 por posición correcta en el último intento.
 *
 * El orden correcto sale de ordenar los ítems por `value` (ascendente, o descendente con direction = desc).
 * Los ítems se muestran en un orden mezclado fijo, igual para todos (queda en el snapshot).
 */
class OrderModule implements GameModule
{
    use SharesBrand;

    public const DEFAULT_CONFIG = ['attempts' => 3, 'points' => [100, 70, 40], 'partial_per_position' => 10];

    private const ITEMS = 5;

    public function __construct(private BotTexts $texts) {}

    public function code(): string
    {
        return 'order';
    }

    public function validateContent(array $payload): ValidationResult
    {
        $errors = [];

        if (trim((string) ($payload['instruction'] ?? '')) === '') {
            $errors['instruction'] = 'Falta la consigna (por ejemplo: "Ordená estos mundiales del más viejo al más nuevo").';
        }

        $items = $payload['items'] ?? null;
        if (! is_array($items) || count($items) !== self::ITEMS) {
            $errors['items'] = 'Tiene que haber exactamente 5 ítems.';
        } else {
            foreach ($items as $i => $item) {
                $n = $i + 1;
                if (trim((string) ($item['label'] ?? '')) === '') {
                    $errors["items.$i.label"] = "Al ítem $n le falta el texto.";
                } elseif (mb_strlen($item['label']) > 80) {
                    $errors["items.$i.label"] = "El ítem $n supera los 80 caracteres.";
                }
                if (! is_numeric($item['value'] ?? null)) {
                    $errors["items.$i.value"] = "Al ítem $n le falta el valor numérico para ordenar.";
                }
            }
            $values = array_map(fn ($item) => (string) ($item['value'] ?? ''), $items);
            if (! isset($errors['items']) && count(array_unique($values)) !== self::ITEMS) {
                $errors['items'] = 'Los valores no se pueden repetir: si no, hay más de un orden correcto.';
            }
        }

        if (isset($payload['direction']) && ! in_array($payload['direction'], ['asc', 'desc'], true)) {
            $errors['direction'] = 'La dirección tiene que ser asc o desc.';
        }

        return new ValidationResult($errors);
    }

    public function fingerprint(array $payload): string
    {
        $labels = array_map(fn ($item) => TextNormalizer::normalize((string) ($item['label'] ?? '')), $payload['items'] ?? []);
        sort($labels);

        return hash('sha256', 'order|'.TextNormalizer::normalize((string) ($payload['instruction'] ?? '')).'|'.implode('|', $labels));
    }

    public function buildChallenge(array $payload, array $config): array
    {
        $items = array_values($payload['items']);

        // Orden mezclado fijo, distinto del correcto.
        $correctIdx = array_keys($items);
        usort($correctIdx, fn ($a, $b) => $items[$a]['value'] <=> $items[$b]['value']);
        if (($payload['direction'] ?? 'asc') === 'desc') {
            $correctIdx = array_reverse($correctIdx);
        }
        do {
            $shown = array_keys($items);
            shuffle($shown);
        } while ($shown === $correctIdx);

        $displayed = array_map(fn ($idx) => [
            'label' => $items[$idx]['label'],
            'value_display' => (string) ($items[$idx]['value_display'] ?? $items[$idx]['value']),
        ], $shown);

        // correct[i] = número mostrado (1 a 5) que va en la posición i.
        $correct = array_map(fn ($idx) => array_search($idx, $shown, true) + 1, $correctIdx);

        return [
            'instruction' => trim($payload['instruction']),
            'items' => $displayed,
            'correct' => $correct,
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
        $digits = preg_replace('/\D+/', '', $input);
        $guess = $digits === '' ? [] : array_map('intval', str_split($digits));
        $sorted = $guess;
        sort($sorted);

        if ($sorted !== range(1, self::ITEMS)) {
            return new MoveResult($state, [OutboundMessage::text($this->texts->get('order.invalid'))], false,
                attempts: count($state['attempts']), detail: ['reason' => 'format']);
        }

        $row = [];
        $hits = 0;
        foreach ($guess as $i => $n) {
            $ok = $challenge['correct'][$i] === $n;
            $hits += $ok ? 1 : 0;
            $row[] = $ok ? '🟩' : '⬜';
        }

        $state['attempts'][] = ['guess' => implode('', $guess), 'row' => implode('', $row), 'hits' => $hits];
        $state['solved'] = $hits === self::ITEMS;
        $used = count($state['attempts']);
        $max = $challenge['config']['attempts'];
        $detail = ['correct' => $state['solved'], 'hits' => $hits];

        if ($state['solved'] || $used >= $max) {
            $end = $this->texts->get($state['solved'] ? 'order.won' : 'order.lost', ['attempt' => $used]);
            $body = $this->history($state)."\n\n".$end."\n\n".$this->solution($challenge);

            return new MoveResult($state, [OutboundMessage::text($body)], true, true,
                $state['solved'] ? 'won' : 'lost', $used, 0, $detail);
        }

        $body = $this->board($challenge, $state)."\n\n".$this->texts->get('order.remaining', ['left' => $max - $used]);

        return new MoveResult($state, [OutboundMessage::text($body)], true, false, null, $used, 0, $detail);
    }

    public function score(array $challenge, array $state, string $outcome): int
    {
        $cfg = $challenge['config'];
        $used = count($state['attempts']);

        if ($outcome === 'won') {
            return (int) ($cfg['points'][$used - 1] ?? end($cfg['points']));
        }

        $last = end($state['attempts']);

        return $last ? $cfg['partial_per_position'] * $last['hits'] : 0;
    }

    public function shareText(array $challenge, array $state, int $number, int $score): string
    {
        $result = ($state['solved'] ? count($state['attempts']) : 'X').'/'.$challenge['config']['attempts'];
        $rows = array_column($state['attempts'], 'row');

        return $this->withBrand($this->texts->get('order.share', ['number' => $number, 'result' => $result])."\n".implode("\n", $rows));
    }

    public function adminPreview(array $payload): string
    {
        $challenge = $this->buildChallenge($payload, []);
        $solution = e($this->solution($challenge));

        return '<div class="wa-bubble">'.nl2br(e($this->board($challenge, $this->initialState($challenge))))
            .'<br><br><small>'.nl2br($solution).'</small></div>';
    }

    // --- internos ---------------------------------------------------------------------------

    private function board(array $challenge, array $state): string
    {
        $items = [];
        foreach ($challenge['items'] as $i => $item) {
            $items[] = ($i + 1).'. '.$item['label'];
        }

        $text = '*'.$challenge['instruction']."*\n\n".implode("\n", $items);
        if ($state['attempts']) {
            $text .= "\n\n".$this->history($state);
        }

        return $text;
    }

    private function history(array $state): string
    {
        return implode("\n", array_map(fn ($a) => $a['guess'].'  '.$a['row'], $state['attempts']));
    }

    private function solution(array $challenge): string
    {
        $lines = [];
        foreach ($challenge['correct'] as $pos => $n) {
            $item = $challenge['items'][$n - 1];
            $lines[] = ($pos + 1).'. '.$item['label'].' ('.$item['value_display'].')';
        }

        return $this->texts->get('order.solution', ['solution' => implode("\n", $lines)]);
    }
}

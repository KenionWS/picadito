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
 * Domingo: Conexiones. 16 palabras para armar 4 grupos de 4; 3 errores permitidos, el cuarto pierde.
 * Con 3 grupos resueltos, el cuarto se completa solo. Repetir una combinación ya probada no cuenta.
 * Se puede mandar un grupo por mensaje o varios juntos, uno por renglón.
 * Puntaje: 100 − 25 × errores; 0 si pierde.
 *
 * Los desafíos publicados antes del cambio (3 grupos) se siguen jugando con su snapshot: el tablero, el
 * autocompletado y los colores salen de la cantidad de grupos del propio desafío.
 */
class ConnectionsModule implements GameModule
{
    use SharesBrand;

    public const DEFAULT_CONFIG = ['groups' => 4, 'max_errors' => 3, 'points_per_error' => 25];

    public const GROUPS = 4;

    public const LEVEL_COLORS = [1 => '🟨', 2 => '🟩', 3 => '🟦', 4 => '🟪'];

    /** Colores de los desafíos de 3 grupos, publicados antes del cambio. */
    private const LEGACY_LEVEL_COLORS = [1 => '🟨', 2 => '🟩', 3 => '🟪'];

    private const MAX_WORD_LENGTH = 14;

    public function __construct(private BotTexts $texts) {}

    public function code(): string
    {
        return 'connections';
    }

    public function validateContent(array $payload): ValidationResult
    {
        $errors = [];
        $warnings = [];
        $groups = $payload['groups'] ?? null;

        if (! is_array($groups) || count($groups) !== self::GROUPS) {
            return new ValidationResult(['groups' => 'Tiene que haber exactamente 4 grupos de 4 palabras.']);
        }

        $normalized = [];
        $levels = [];
        foreach (array_values($groups) as $i => $group) {
            $n = $i + 1;
            if (trim((string) ($group['name'] ?? '')) === '') {
                $errors["groups.$i.name"] = "Al grupo $n le falta el nombre.";
            }
            $level = $group['level'] ?? null;
            if (! in_array($level, range(1, self::GROUPS), true)) {
                $errors["groups.$i.level"] = "El nivel del grupo $n tiene que ser del 1 al 4.";
            }
            $levels[] = $level;

            $words = $group['words'] ?? null;
            if (! is_array($words) || count($words) !== 4) {
                $errors["groups.$i.words"] = "El grupo $n tiene que tener 4 palabras.";

                continue;
            }
            foreach ($words as $word) {
                $word = trim((string) $word);
                if ($word === '') {
                    $errors["groups.$i.words"] = "El grupo $n tiene una palabra vacía.";
                } elseif (mb_strlen($word) > self::MAX_WORD_LENGTH) {
                    $errors["groups.$i.words"] = "«{$word}» supera los 14 caracteres y no entra bien en el celular.";
                }
                $normalized[] = TextNormalizer::normalize($word);
            }
        }

        if (! isset($errors['groups']) && count(array_unique($levels)) !== self::GROUPS) {
            $errors['levels'] = 'Cada grupo tiene que tener un nivel distinto (1 fácil, 2 medio, 3 difícil, 4 muy difícil).';
        }
        $total = self::GROUPS * 4;
        if (count($normalized) === $total && count(array_unique($normalized)) !== $total) {
            $errors['words'] = "Las $total palabras tienen que ser distintas (sin contar tildes ni mayúsculas).";
        }
        if (trim((string) ($payload['trap_note'] ?? '')) === '') {
            $errors['trap_note'] = 'Falta la nota de las trampas: tiene que haber al menos 2 palabras que parezcan de otro grupo.';
        }

        return new ValidationResult($errors, $warnings);
    }

    public function fingerprint(array $payload): string
    {
        $words = [];
        foreach ($payload['groups'] ?? [] as $group) {
            foreach ($group['words'] ?? [] as $word) {
                $words[] = TextNormalizer::normalize((string) $word);
            }
        }
        sort($words);

        return hash('sha256', 'connections|'.implode('|', $words));
    }

    public function buildChallenge(array $payload, array $config): array
    {
        $groups = [];
        $words = [];
        foreach (array_values($payload['groups']) as $g => $group) {
            $groups[] = ['name' => trim($group['name']), 'level' => (int) $group['level'], 'words' => array_map('trim', $group['words'])];
            foreach ($group['words'] as $word) {
                $words[] = ['word' => trim($word), 'group' => $g];
            }
        }
        shuffle($words); // orden mezclado fijo, igual para todos

        return [
            'groups' => $groups,
            'words' => $words,
            'rules_text' => $config['rules_text'] ?? '',
            'config' => array_merge(self::DEFAULT_CONFIG, array_intersect_key($config, self::DEFAULT_CONFIG), ['groups' => count($groups)]),
        ];
    }

    public function initialState(array $challenge): array
    {
        return ['solved' => [], 'errors' => 0, 'attempts' => [], 'tried' => []];
    }

    public function intro(array $challenge, array $state): array
    {
        return [OutboundMessage::text(trim(($challenge['rules_text'] ?? '')."\n\n".$this->board($challenge, $state)))];
    }

    /** Uno o varios grupos por mensaje. Se juegan en orden, igual que si llegaran de a uno. */
    public function handleInput(array $challenge, array $state, string $input): MoveResult
    {
        $picks = $this->parseGroups($input, $this->availableNumbers($challenge, $state));
        if ($picks === null) {
            $example = implode(' ', array_slice($this->availableNumbers($challenge, $state), 0, 4));

            return $this->invalid($state, $this->texts->get('connections.invalid', ['example' => $example])."\n\n".$this->board($challenge, $state), 'format');
        }

        if (array_filter($picks, fn ($p) => ! in_array(self::key($p), $state['tried'], true)) === []) {
            return $this->invalid($state, $this->texts->get('connections.repeated'), 'repeated');
        }

        $several = count($picks) > 1;
        $free = $this->impliedMiss($challenge, $state, $picks);
        $lines = [];
        $results = [];

        foreach ($picks as $i => $numbers) {
            $label = $several ? '*'.implode(' ', $numbers).'* → ' : '';
            $key = self::key($numbers);
            if (in_array($key, $state['tried'], true)) {
                $lines[] = $label.$this->texts->get('connections.repeated');
                $results[] = ['result' => 'repeated'];

                continue;
            }

            $state['tried'][] = $key;
            if ($i === $free) {
                $lines[] = $label.$this->texts->get('connections.implied');
                $results[] = ['result' => 'implied'];

                continue;
            }

            $groupsPicked = $this->groupsOf($challenge, $numbers);
            $state['attempts'][] = $groupsPicked;
            $best = max(array_count_values($groupsPicked));

            if ($best === 4) {
                $g = $groupsPicked[0];
                $state['solved'][] = $g;
                $lines[] = $this->groupLine($challenge, $g);
                $results[] = ['result' => 'hit', 'group' => $g];

                // Con todos menos uno resueltos, el último se completa solo.
                if (count($state['solved']) === count($challenge['groups']) - 1) {
                    $last = array_values(array_diff(array_keys($challenge['groups']), $state['solved']))[0];
                    $state['solved'][] = $last;
                    $lines[] = $this->groupLine($challenge, $last);
                    $body = implode("\n", $lines)."\n\n"
                        .$this->texts->get('connections.won', ['groups' => count($challenge['groups'])]);

                    return new MoveResult($state, [OutboundMessage::text($body)], true, true, 'won',
                        count($state['attempts']), 0, self::detail($results));
                }

                continue;
            }

            $state['errors']++;
            $lines[] = $label.$this->texts->get($best === 3 ? 'connections.almost' : 'connections.miss');
            $results[] = ['result' => $best === 3 ? 'almost' : 'miss'];

            if ($state['errors'] > $challenge['config']['max_errors']) {
                $all = implode("\n", array_map(fn ($g) => $this->groupLine($challenge, $g), array_keys($challenge['groups'])));
                $body = implode("\n", $lines)."\n\n".$this->texts->get('connections.lost')."\n".$all;

                return new MoveResult($state, [OutboundMessage::text($body)], true, true, 'lost',
                    count($state['attempts']), 0, self::detail($results));
            }
        }

        // Los grupos acertados ya encabezan el tablero: acá solo va lo que falló.
        $misses = array_values(array_filter($lines, fn ($line) => ! str_starts_with($line, '✅')));
        $feedback = $several ? implode("\n", $misses) : $lines[0];

        return new MoveResult($state, [OutboundMessage::text(trim($feedback."\n\n".$this->board($challenge, $state)))], true, false, null,
            count($state['attempts']), 0, self::detail($results));
    }

    public function score(array $challenge, array $state, string $outcome): int
    {
        return $outcome === 'won' ? max(0, 100 - $challenge['config']['points_per_error'] * $state['errors']) : 0;
    }

    public function shareText(array $challenge, array $state, int $number, int $score): string
    {
        $colors = self::colors($challenge);
        $rows = array_map(
            fn ($picked) => implode('', array_map(fn ($g) => $colors[$challenge['groups'][$g]['level']] ?? '⬜', $picked)),
            $state['attempts'],
        );

        return $this->withBrand($this->texts->get('connections.share', ['number' => $number])."\n".implode("\n", $rows));
    }

    public function adminPreview(array $payload): string
    {
        $challenge = $this->buildChallenge($payload, []);
        $colors = self::colors($challenge);
        $groups = implode('<br>', array_map(fn ($g) => ($colors[$g['level']] ?? '').' <b>'.e($g['name']).'</b>: '.e(implode(', ', $g['words'])), $challenge['groups']));
        $trap = ! empty($payload['trap_note']) ? '<br><small>Trampa: '.e($payload['trap_note']).'</small>' : '';

        return '<div class="wa-bubble">'.nl2br(e($this->board($challenge, $this->initialState($challenge)))).'</div>'
            .'<div class="wa-bubble"><small>'.$groups.'</small>'.$trap.'</div>';
    }

    // --- internos ---------------------------------------------------------------------------

    /**
     * Los grupos de 4 números del mensaje, o null si no se entiende. Con varios renglones, cada uno tiene que
     * traer grupos completos: si a uno le falta o le sobra un número, no se adivina (costaría errores).
     *
     * @return array<int, int[]>|null
     */
    private function parseGroups(string $input, array $available): ?array
    {
        $numbers = [];
        $uneven = false;
        foreach (preg_split('/\R/u', trim($input)) as $line) {
            $parts = preg_split('/[\s,;.\/\-]+/', $line, -1, PREG_SPLIT_NO_EMPTY);
            if (array_filter($parts, fn ($p) => ! ctype_digit($p)) !== []) {
                return null;
            }
            $uneven = $uneven || count($parts) % 4 !== 0;
            array_push($numbers, ...array_map('intval', $parts));
        }

        $total = count($numbers);
        if ($total === 0 || $total % 4 !== 0 || ($uneven && $total !== 4)
            || count(array_unique($numbers)) !== $total || array_diff($numbers, $available) !== []) {
            return null;
        }

        return array_chunk($numbers, 4);
    }

    /**
     * Si mandó todos los grupos que faltaban y hay errores, el último fallo es consecuencia de los otros
     * (de a uno nunca lo habría mandado): no cuenta. Devuelve su posición en el mensaje.
     */
    private function impliedMiss(array $challenge, array $state, array $picks): ?int
    {
        if (count($picks) !== count($challenge['groups']) - count($state['solved'])) {
            return null;
        }
        $misses = array_keys(array_filter($picks, fn ($p) => count(array_unique($this->groupsOf($challenge, $p))) > 1));

        return count($misses) > 1 ? end($misses) : null;
    }

    /** @return int[] grupo al que pertenece cada número */
    private function groupsOf(array $challenge, array $numbers): array
    {
        return array_map(fn ($n) => $challenge['words'][$n - 1]['group'], $numbers);
    }

    private static function key(array $numbers): string
    {
        sort($numbers);

        return implode('-', $numbers);
    }

    private static function detail(array $results): array
    {
        return count($results) === 1 ? $results[0] : ['groups' => $results];
    }

    /** @return int[] números (1 a 16) de las palabras que quedan sin resolver */
    private function availableNumbers(array $challenge, array $state): array
    {
        $out = [];
        foreach ($challenge['words'] as $i => $w) {
            if (! in_array($w['group'], $state['solved'], true)) {
                $out[] = $i + 1;
            }
        }

        return $out;
    }

    private function board(array $challenge, array $state): string
    {
        $lines = [];
        foreach ($this->availableNumbers($challenge, $state) as $n) {
            $lines[] = $n.'. '.$challenge['words'][$n - 1]['word'];
        }

        $solved = $state['solved']
            ? implode("\n", array_map(fn ($g) => $this->groupLine($challenge, $g), $state['solved']))."\n\n"
            : '';

        return $solved.implode("\n", $lines)."\n\n".$this->texts->get('connections.lives', [
            'lives' => $challenge['config']['max_errors'] - $state['errors'],
        ]);
    }

    /** @return array<int, string> color por nivel; los desafíos de 3 grupos conservan los colores de entonces */
    private static function colors(array $challenge): array
    {
        return count($challenge['groups']) === 3 ? self::LEGACY_LEVEL_COLORS : self::LEVEL_COLORS;
    }

    private function groupLine(array $challenge, int $g): string
    {
        $group = $challenge['groups'][$g];

        return '✅ *'.$group['name'].'*: '.implode(', ', $group['words']);
    }

    private function invalid(array $state, string $text, string $reason): MoveResult
    {
        return new MoveResult($state, [OutboundMessage::text($text)], false,
            attempts: count($state['attempts']), detail: ['reason' => $reason]);
    }
}

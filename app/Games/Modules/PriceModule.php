<?php

namespace App\Games\Modules;

use App\Bot\OutboundMessage;
use App\Games\GameModule;
use App\Games\MoveResult;
use App\Games\SharesBrand;
use App\Games\ValidationResult;
use App\Support\BotTexts;
use App\Support\TextNormalizer;
use Carbon\CarbonImmutable;

/**
 * Sábado: ¿Cuánto sale? 3 productos con precio real, 1 intento por producto.
 * Cada producto: max(0, 100 − 200 × error%), con error = |respuesta − precio| / precio.
 * Puntaje: promedio de los 3. Gana si el promedio es ≥ 60 (el puntaje cuenta igual si no llega).
 */
class PriceModule implements GameModule
{
    use SharesBrand;

    public const DEFAULT_CONFIG = ['products' => 3, 'error_factor' => 200, 'win_threshold' => 60];

    private const STALE_DAYS = 30;

    public function __construct(private BotTexts $texts) {}

    public function code(): string
    {
        return 'price';
    }

    public function validateContent(array $payload): ValidationResult
    {
        $errors = [];
        $warnings = [];
        $products = $payload['products'] ?? null;

        if (! is_array($products) || count($products) !== self::DEFAULT_CONFIG['products']) {
            return new ValidationResult(['products' => 'Tiene que haber exactamente 3 productos.']);
        }

        foreach (array_values($products) as $i => $p) {
            $n = $i + 1;
            if (trim((string) ($p['name'] ?? '')) === '') {
                $errors["products.$i.name"] = "Al producto $n le falta el nombre.";
            }
            if (! is_numeric($p['price_ars'] ?? null) || $p['price_ars'] <= 0) {
                $errors["products.$i.price_ars"] = "El precio del producto $n tiene que ser un número mayor a 0.";
            }
            if (trim((string) ($p['source'] ?? '')) === '') {
                $errors["products.$i.source"] = "Falta la fuente del precio del producto $n.";
            }

            $date = (string) ($p['source_date'] ?? '');
            $parsed = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? CarbonImmutable::createFromFormat('Y-m-d', $date) : false;
            if (! $parsed || $parsed->format('Y-m-d') !== $date) {
                $errors["products.$i.source_date"] = "Falta la fecha del precio del producto $n (AAAA-MM-DD).";
            } elseif ($parsed->lt(now()->subDays(self::STALE_DAYS)->startOfDay())) {
                $warnings["products.$i.source_date"] = "El precio del producto $n tiene más de 30 días: con la inflación puede estar viejo.";
            }

            if (! empty($p['image_url']) && ! preg_match('#^https://\S+$#', $p['image_url'])) {
                $errors["products.$i.image_url"] = "La foto del producto $n tiene que ser un link https.";
            }
        }

        return new ValidationResult($errors, $warnings);
    }

    public function fingerprint(array $payload): string
    {
        $names = array_map(fn ($p) => TextNormalizer::normalize(($p['name'] ?? '').' '.($p['detail'] ?? '')), $payload['products'] ?? []);
        sort($names);

        return hash('sha256', 'price|'.implode('|', $names));
    }

    public function buildChallenge(array $payload, array $config): array
    {
        return [
            'products' => array_map(fn ($p) => [
                'name' => trim($p['name']),
                'detail' => trim((string) ($p['detail'] ?? '')),
                'price' => (float) $p['price_ars'],
                'image_url' => $p['image_url'] ?? null ?: null,
            ], array_values($payload['products'])),
            'rules_text' => $config['rules_text'] ?? '',
            'config' => array_merge(self::DEFAULT_CONFIG, array_intersect_key($config, self::DEFAULT_CONFIG)),
        ];
    }

    public function initialState(array $challenge): array
    {
        return ['answers' => []];
    }

    public function intro(array $challenge, array $state): array
    {
        $current = count($state['answers']);
        $messages = [];
        if (($challenge['rules_text'] ?? '') !== '') {
            $messages[] = OutboundMessage::text($challenge['rules_text']);
        }

        return [...$messages, ...$this->productMessages($challenge, $current)];
    }

    public function handleInput(array $challenge, array $state, string $input): MoveResult
    {
        $guess = self::parseAmount($input);
        if ($guess === null) {
            return new MoveResult($state, [OutboundMessage::text($this->texts->get('price.invalid'))], false,
                attempts: count($state['answers']), detail: ['reason' => 'format']);
        }

        $i = count($state['answers']);
        $product = $challenge['products'][$i];
        $error = abs($guess - $product['price']) / $product['price'];
        $points = (int) max(0, round(100 - $challenge['config']['error_factor'] * $error));

        $state['answers'][] = ['guess' => $guess, 'error' => $error, 'points' => $points];
        $feedback = $this->texts->get('price.result', [
            'mark' => self::mark($error),
            'price' => self::money($product['price']),
            'guess' => self::money($guess),
            'error' => (int) round($error * 100),
            'points' => $points,
        ]);

        $detail = ['product' => $i + 1, 'error_pct' => round($error * 100, 1), 'points' => $points];
        $done = count($state['answers']) >= count($challenge['products']);

        if (! $done) {
            return new MoveResult($state, [OutboundMessage::text($feedback), ...$this->productMessages($challenge, $i + 1)],
                true, false, null, count($state['answers']), 0, $detail);
        }

        $avg = $this->average($state);
        $won = $avg >= $challenge['config']['win_threshold'];
        $end = $this->texts->get($won ? 'price.won' : 'price.lost', ['score' => $avg, 'threshold' => $challenge['config']['win_threshold']]);

        return new MoveResult($state, [OutboundMessage::text($feedback."\n\n".$end)], true, true,
            $won ? 'won' : 'lost', count($state['answers']), 0, $detail);
    }

    public function score(array $challenge, array $state, string $outcome): int
    {
        return $this->average($state);
    }

    public function shareText(array $challenge, array $state, int $number, int $score): string
    {
        $marks = implode('', array_map(fn ($a) => self::mark($a['error']), $state['answers']));

        return $this->withBrand($this->texts->get('price.share', ['number' => $number, 'score' => $score, 'marks' => $marks]));
    }

    public function adminPreview(array $payload): string
    {
        $challenge = $this->buildChallenge($payload, []);
        $html = '';
        foreach ($challenge['products'] as $p) {
            $img = $p['image_url'] ? '<img src="'.e($p['image_url']).'" alt="" style="max-width:100%;border-radius:6px"><br>' : '';
            $html .= '<div class="wa-bubble">'.$img.'<b>'.e($p['name']).'</b><br>'.e($p['detail'])
                .'<br><small>Precio: '.e(self::money($p['price'])).'</small></div>';
        }

        return $html;
    }

    /**
     * Interpreta un monto en pesos: 12500, 12.500, $12.500, 12,5k, 12 mil, 1.5k.
     * Punto o coma seguidos de grupos de 3 dígitos son separador de miles; si no, decimal.
     */
    public static function parseAmount(string $input): ?float
    {
        $s = mb_strtolower(trim($input));
        $s = str_replace(['$', 'ars', 'pesos', 'peso', ' '], '', $s);

        $multiplier = 1;
        if (str_ends_with($s, 'mil')) {
            [$s, $multiplier] = [substr($s, 0, -3), 1000];
        } elseif (str_ends_with($s, 'k')) {
            [$s, $multiplier] = [substr($s, 0, -1), 1000];
        }

        if ($s === '') {
            return null;
        }

        if ($multiplier === 1 && preg_match('/^\d{1,3}([.,]\d{3})+$/', $s)) {
            $s = str_replace(['.', ','], '', $s);
        } elseif (str_contains($s, '.') && str_contains($s, ',')) {
            $s = str_replace(',', '.', str_replace('.', '', $s));
        } else {
            $s = str_replace(',', '.', $s);
        }

        if (! preg_match('/^\d+(\.\d+)?$/', $s)) {
            return null;
        }

        $value = (float) $s * $multiplier;

        return $value > 0 && $value < 1e10 ? $value : null;
    }

    public static function money(float $amount): string
    {
        return '$'.number_format($amount, $amount == floor($amount) ? 0 : 2, ',', '.');
    }

    /** 🎯 error ≤ 5 %, 🟩 ≤ 15 %, 🟨 ≤ 30 %, 🟥 más. */
    public static function mark(float $error): string
    {
        return match (true) {
            $error <= 0.05 => '🎯',
            $error <= 0.15 => '🟩',
            $error <= 0.30 => '🟨',
            default => '🟥',
        };
    }

    private function average(array $state): int
    {
        $points = array_column($state['answers'], 'points');

        return $points ? (int) round(array_sum($points) / count($points)) : 0;
    }

    /** La foto (si hay) va como mensaje de imagen, con el nombre y el detalle en el epígrafe. */
    private function productMessages(array $challenge, int $i): array
    {
        $p = $challenge['products'][$i];
        $text = $this->texts->get('price.product', [
            'n' => $i + 1,
            'total' => count($challenge['products']),
            'name' => $p['name'],
            'detail' => $p['detail'],
        ]);

        return [$p['image_url'] ? OutboundMessage::image($p['image_url'], $text) : OutboundMessage::text($text)];
    }
}

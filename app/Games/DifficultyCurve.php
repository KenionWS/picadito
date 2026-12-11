<?php

namespace App\Games;

use App\Bot\BotUi;
use App\Support\Settings;

/**
 * Curva de dificultad semanal: qué dificultad de contenido (1 fácil, 2 media, 3 difícil) le toca a cada día
 * de la semana, según settings.difficulty_by_weekday (1 = lunes). La semana arranca accesible y el domingo
 * es "el desafío".
 */
class DifficultyCurve
{
    public const LEVELS = [1, 2, 3];

    public const DEFAULT = ['1' => 1, '2' => 1, '3' => 2, '4' => 2, '5' => 2, '6' => 3, '7' => 3];

    public function __construct(private Settings $settings) {}

    /** @return array<int, int> día de la semana (1 a 7) => dificultad */
    public function all(): array
    {
        $raw = $this->settings->get('difficulty_by_weekday', self::DEFAULT);
        $raw = is_array($raw) ? $raw : self::DEFAULT;

        $out = [];
        foreach (range(1, 7) as $weekday) {
            $level = (int) ($raw[$weekday] ?? $raw[(string) $weekday] ?? self::DEFAULT[(string) $weekday]);
            $out[$weekday] = in_array($level, self::LEVELS, true) ? $level : self::DEFAULT[(string) $weekday];
        }

        return $out;
    }

    public function forWeekday(int $weekday): int
    {
        return $this->all()[$weekday];
    }

    /**
     * Dificultades en el orden en que se buscan: la del día y después la más cercana, primero la menor.
     * Ej.: 2 → [2, 1, 3]; 3 → [3, 2, 1]; 1 → [1, 2, 3].
     *
     * @return int[]
     */
    public static function searchOrder(int $target): array
    {
        $levels = self::LEVELS;
        usort($levels, fn ($a, $b) => [abs($a - $target), $a] <=> [abs($b - $target), $b]);

        return $levels;
    }

    /** Alerta para el admin cuando se usó otra dificultad: "Domingo sin contenido nivel 3, se usó nivel 2". */
    public static function fallbackNote(int $weekday, int $target, int $used): string
    {
        return (BotUi::WEEKDAYS[$weekday] ?? 'Día '.$weekday)." sin contenido nivel $target, se usó nivel $used";
    }
}

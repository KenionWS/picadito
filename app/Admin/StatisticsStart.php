<?php

namespace App\Admin;

use App\Models\AuditLog;
use App\Support\GameClock;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Desde cuándo cuentan las Estadísticas. "Empezar de cero" no borra nada: solo deja de contar lo anterior, así las pruebas
 * no se mezclan con lo que hace la gente, y se puede deshacer. Rankings, rachas y cuentas no cambian.
 *
 * El ajuste stats_start: at (el momento) y visits (las visitas que ya tenía ese día, que se guardan solo como total por día).
 */
class StatisticsStart
{
    private const KEY = 'stats_start';

    public function __construct(private Settings $settings, private GameClock $clock) {}

    public function at(): ?CarbonImmutable
    {
        $start = $this->settings->get(self::KEY);

        return $start ? CarbonImmutable::parse($start['at'])->setTimezone(config('app.timezone')) : null;
    }

    /** El primer día de juego que cuenta. */
    public function day(): ?string
    {
        return ($at = $this->at()) ? $this->clock->gameDay($at) : null;
    }

    /** @return array{opens:int,clicks:int} las visitas de ese primer día que no cuentan */
    public function visitsBefore(): array
    {
        return $this->settings->get(self::KEY)['visits'] ?? ['opens' => 0, 'clicks' => 0];
    }

    public function restart(): void
    {
        $now = $this->clock->now();
        $visits = DB::table('invitation_visits')->where('game_day', $this->clock->gameDay($now))
            ->selectRaw('COALESCE(SUM(opens), 0) AS opens, COALESCE(SUM(clicks), 0) AS clicks')->first();
        $this->change(['at' => $now->toIso8601String(), 'visits' => ['opens' => (int) $visits->opens, 'clicks' => (int) $visits->clicks]]);
    }

    /** Vuelve a contar todo, desde el primer día. */
    public function undo(): void
    {
        $this->change(null);
    }

    private function change(?array $start): void
    {
        AuditLog::record('statistics.start', 'settings', self::KEY, ['from' => $this->settings->get(self::KEY), 'to' => $start]);
        $this->settings->set(self::KEY, $start ?? []); // settings.value no admite null
    }
}

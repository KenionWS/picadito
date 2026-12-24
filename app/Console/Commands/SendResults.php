<?php

namespace App\Console\Commands;

use App\Games\ResultsSummary;
use App\Models\ResultsBroadcast;
use App\Support\GameClock;
use App\Support\Settings;
use Illuminate\Console\Command;

/** Crea un results_broadcasts (triggered_by = cron) para el día de juego en curso y lo encola. */
class SendResults extends Command
{
    protected $signature = 'results:send {--date= : Día de juego (Y-m-d). Por defecto, el actual} {--auto : Lo que corre el cron: solo si está prendido, llegó results_hour y ese día todavía no salió}';

    protected $description = 'Encola el resumen diario de resultados';

    public function handle(ResultsSummary $summary, GameClock $clock, Settings $settings): int
    {
        $day = $this->option('date') ?: $clock->gameDay();
        if ($this->option('auto')) {
            $moment = $settings->get('results_auto', true) ? $clock->dueAt((string) $settings->get('results_hour', '21:00')) : null;
            $day = $moment ? $clock->gameDay($moment) : null;
            if (! $day || ResultsBroadcast::whereDate('game_day', $day)->where('triggered_by', 'cron')->exists()) {
                return self::SUCCESS;
            }
        }

        $broadcast = $summary->start($day, 'cron');
        $this->info("Resumen encolado (broadcast #{$broadcast->id}, {$broadcast->game_day->toDateString()}).");

        return self::SUCCESS;
    }
}

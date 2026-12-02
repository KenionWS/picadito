<?php

namespace App\Console\Commands;

use App\Games\ResultsSummary;
use App\Support\GameClock;
use Illuminate\Console\Command;

/** Crea un results_broadcasts (triggered_by = cron) para el día de juego en curso y lo encola. */
class SendResults extends Command
{
    protected $signature = 'results:send {--date= : Día de juego (Y-m-d). Por defecto, el actual}';

    protected $description = 'Encola el resumen diario de resultados';

    public function handle(ResultsSummary $summary, GameClock $clock): int
    {
        $broadcast = $summary->start($this->option('date') ?: $clock->gameDay(), 'cron');
        $this->info("Resumen encolado (broadcast #{$broadcast->id}, {$broadcast->game_day->toDateString()}).");

        return self::SUCCESS;
    }
}

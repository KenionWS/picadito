<?php

namespace App\Console\Commands;

use App\Games\Streaks;
use Illuminate\Console\Command;

/** Pone current_streak = 0 a quien no terminó el día jugable anterior (un día voided o sin desafío no corta). */
class ReconcileStreaks extends Command
{
    protected $signature = 'streaks:reconcile {--date= : Día de juego (Y-m-d). Por defecto, el actual}';

    protected $description = 'Corta las rachas de quien no jugó el día anterior';

    public function handle(Streaks $streaks): int
    {
        $count = $streaks->reconcile($this->option('date') ?: null);
        $this->info("Rachas cortadas: $count.");

        return self::SUCCESS;
    }
}

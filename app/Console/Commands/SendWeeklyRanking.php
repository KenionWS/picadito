<?php

namespace App\Console\Commands;

use App\Games\WeeklyRankingSender;
use Illuminate\Console\Command;

/** Corre cada minuto; solo manda algo los domingos desde weekly_hour y nunca dos veces a la misma persona. */
class SendWeeklyRanking extends Command
{
    protected $signature = 'weekly:send';

    protected $description = 'Manda el ranking de la semana a quienes sumaron puntos';

    public function handle(WeeklyRankingSender $sender): int
    {
        $counts = $sender->run();
        $this->info("Ranking semanal: {$counts['sent']} enviados, {$counts['failed']} fallidos.");

        return self::SUCCESS;
    }
}

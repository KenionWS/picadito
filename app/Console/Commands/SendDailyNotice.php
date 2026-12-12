<?php

namespace App\Console\Commands;

use App\Games\DailyNoticeSender;
use Illuminate\Console\Command;

/** Corre cada minuto; solo manda algo en la hora siguiente a la salida del juego y nunca dos veces a la misma persona. */
class SendDailyNotice extends Command
{
    protected $signature = 'daily:notify';

    protected $description = 'Avisa que salió el juego del día a quienes escribieron en las últimas 24 h';

    public function handle(DailyNoticeSender $sender): int
    {
        $counts = $sender->run();
        $this->info("Avisos: {$counts['sent']} enviados, {$counts['failed']} fallidos.");

        return self::SUCCESS;
    }
}

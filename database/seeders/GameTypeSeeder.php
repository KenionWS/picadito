<?php

namespace Database\Seeders;

use App\Models\GameType;
use App\Models\ScheduleWeekly;
use Illuminate\Database\Seeder;

/** game_types + schedule_weekly (un juego fijo por día de la semana). */
class GameTypeSeeder extends Seeder
{
    public function run(): void
    {
        foreach (require __DIR__.'/data/game_types.php' as $row) {
            $weekday = $row['weekday'];
            unset($row['weekday']);

            $game = GameType::updateOrCreate(['code' => $row['code']], $row);
            if ($weekday) {
                ScheduleWeekly::updateOrCreate(['weekday' => $weekday], ['game_type_id' => $game->id]);
            }
        }
    }
}

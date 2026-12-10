<?php

namespace App\Console\Commands;

use App\Games\ChallengePublisher;
use App\Models\ContentItem;
use App\Models\DailyChallenge;
use App\Models\GameType;
use App\Models\ScheduleOverride;
use App\Support\GameClock;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Publica el desafío del día (idempotente). Corre cada 5 minutos desde el scheduler: a la hora de salida
 * cierra el anterior y publica el nuevo. Con --game carga un override por fecha (por ejemplo, un especial
 * de feriado o para probar un juego en el simulador) y, si nadie jugó todavía, reemplaza el desafío.
 */
class PublishChallenge extends Command
{
    protected $signature = 'challenge:publish {--date= : Día de juego (Y-m-d). Por defecto, el actual} {--game= : Código del juego para cargar un override}';

    protected $description = 'Publica el desafío del día de juego';

    public function handle(ChallengePublisher $publisher, GameClock $clock): int
    {
        $day = $this->option('date') ?: $clock->gameDay();

        if ($code = $this->option('game')) {
            $game = GameType::where('code', $code)->first();
            if (! $game) {
                $this->error("No existe el juego '$code'.");

                return self::FAILURE;
            }

            $existing = DailyChallenge::whereDate('game_day', $day)->first();
            if ($existing && $existing->game_type_id !== $game->id) {
                if ($existing->plays()->exists()) {
                    $this->error("El desafío del $day ya tiene partidas: no se puede reemplazar.");

                    return self::FAILURE;
                }
                DB::transaction(function () use ($existing) {
                    ContentItem::whereKey($existing->content_item_id)->update(['status' => 'approved']);
                    $existing->delete();
                });
            }

            ScheduleOverride::updateOrCreate(['game_day' => $day], ['game_type_id' => $game->id, 'content_item_id' => null, 'note' => 'challenge:publish --game']);
        }

        $challenge = $publisher->ensureForDay($day);
        if (! $challenge) {
            $game = $publisher->gameTypeFor($day);
            $this->warn("No se pudo publicar el $day (".($game?->code ?? 'sin juego').'): falta el módulo, el juego está inactivo o no hay contenido aprobado.');

            return self::FAILURE;
        }

        $this->info("Desafío #{$challenge->number} del {$day}: {$challenge->snapshot['_meta']['name']} ({$challenge->status}).");

        return self::SUCCESS;
    }
}

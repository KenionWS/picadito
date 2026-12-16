<?php

use App\Games\ContentFingerprint;
use App\Games\GameRegistry;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * ¿Qué sigue? reemplaza a ¿Cuánto sale? en la semana tipo: carga el juego, 10 días de contenido aprobado y lo pone en
 * los días que tenían ¿Cuánto sale?. Ese juego no se borra: se puede seguir eligiendo en el calendario.
 *
 * Si la base todavía no tiene los juegos (instalación nueva antes de los seeders), no hace nada.
 */
return new class extends Migration
{
    public function up(): void
    {
        $priceId = DB::table('game_types')->where('code', 'price')->value('id');
        if (! $priceId || DB::table('game_types')->where('code', 'series')->exists()) {
            return;
        }

        DB::transaction(function () use ($priceId) {
            $game = collect(require database_path('seeders/data/game_types.php'))->firstWhere('code', 'series');
            unset($game['weekday']);
            $gameId = DB::table('game_types')->insertGetId(['config' => json_encode($game['config'], JSON_UNESCAPED_UNICODE)] + $game);

            $module = app(GameRegistry::class)->get('series');
            foreach (require database_path('seeders/data/series.php') as $i => $item) {
                $validation = $module->validateContent($item['payload']);
                if (! $validation->passes()) {
                    throw new RuntimeException("Contenido inválido para series #$i: ".json_encode($validation->errors, JSON_UNESCAPED_UNICODE));
                }
                DB::table('content_items')->insert([
                    'game_type_id' => $gameId,
                    'payload' => json_encode($item['payload'], JSON_UNESCAPED_UNICODE),
                    'difficulty' => $item['difficulty'],
                    'tags' => $item['tags'],
                    'status' => 'approved',
                    'fingerprint' => app(ContentFingerprint::class)->for('series', $item['payload']),
                    'created_at' => now()->addSeconds($i), // para que salgan en este orden
                ]);
            }

            DB::table('schedule_weekly')->where('game_type_id', $priceId)->update(['game_type_id' => $gameId]);
        });
    }

    public function down(): void
    {
        $seriesId = DB::table('game_types')->where('code', 'series')->value('id');
        $priceId = DB::table('game_types')->where('code', 'price')->value('id');
        if (! $seriesId || ! $priceId) {
            return;
        }
        DB::table('schedule_weekly')->where('game_type_id', $seriesId)->update(['game_type_id' => $priceId]);
        // Si ya salió alguna vez, el juego y su contenido quedan: los usan sus desafíos.
        if (! DB::table('daily_challenges')->where('game_type_id', $seriesId)->exists()) {
            DB::table('schedule_overrides')->where('game_type_id', $seriesId)->delete();
            DB::table('content_items')->where('game_type_id', $seriesId)->delete();
            DB::table('game_types')->where('id', $seriesId)->delete();
        }
    }
};

<?php

use App\Games\ContentFingerprint;
use App\Games\GameRegistry;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Suma Refrán roto, Dos verdades y un verso y ¿Dónde queda?, con 5 contenidos aprobados cada uno. No toca la semana
 * tipo: hasta que se los elija en el calendario, no salen.
 *
 * Si la base todavía no tiene los juegos (instalación nueva antes de los seeders), no hace nada.
 */
return new class extends Migration
{
    private const CODES = ['proverb', 'lies', 'where'];

    public function up(): void
    {
        if (! DB::table('game_types')->exists()) {
            return;
        }

        DB::transaction(function () {
            $games = collect(require database_path('seeders/data/game_types.php'))->keyBy('code');
            $content = require database_path('seeders/data/three_games.php');

            foreach (self::CODES as $code) {
                if (DB::table('game_types')->where('code', $code)->exists()) {
                    continue;
                }
                $game = $games[$code];
                unset($game['weekday']);
                $gameId = DB::table('game_types')->insertGetId(['config' => json_encode($game['config'], JSON_UNESCAPED_UNICODE)] + $game);

                $module = app(GameRegistry::class)->get($code);
                foreach ($content[$code] as $i => $item) {
                    $validation = $module->validateContent($item['payload']);
                    if (! $validation->passes()) {
                        throw new RuntimeException("Contenido inválido para $code #$i: ".json_encode($validation->errors, JSON_UNESCAPED_UNICODE));
                    }
                    DB::table('content_items')->insert([
                        'game_type_id' => $gameId,
                        'payload' => json_encode($item['payload'], JSON_UNESCAPED_UNICODE),
                        'difficulty' => $item['difficulty'],
                        'tags' => $item['tags'],
                        'status' => 'approved',
                        'fingerprint' => app(ContentFingerprint::class)->for($code, $item['payload']),
                        'created_at' => now()->addSeconds($i), // para que salgan en este orden
                    ]);
                }
            }
        });
    }

    public function down(): void
    {
        foreach (self::CODES as $code) {
            $gameId = DB::table('game_types')->where('code', $code)->value('id');
            // Si ya salió alguna vez o está en la semana, queda: lo usan sus desafíos y el calendario.
            if (! $gameId || DB::table('daily_challenges')->where('game_type_id', $gameId)->exists()
                || DB::table('schedule_weekly')->where('game_type_id', $gameId)->exists()) {
                continue;
            }
            DB::table('schedule_overrides')->where('game_type_id', $gameId)->delete();
            DB::table('content_items')->where('game_type_id', $gameId)->delete();
            DB::table('game_types')->where('id', $gameId)->delete();
        }
    }
};

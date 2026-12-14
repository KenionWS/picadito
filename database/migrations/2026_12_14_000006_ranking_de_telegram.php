<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Puntos de los juegos que están solo en Telegram: una fila por persona, juego y día. Suma lo que ya se jugó. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telegram_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users');
            $table->string('game', 20);                         // photo, y los que se sumen
            $table->date('game_day');
            $table->unsignedSmallInteger('score');
            $table->dateTime('finished_at');
            $table->unique(['user_id', 'game', 'game_day'], 'uq_telegram_score');
            $table->index('game_day', 'idx_telegram_day');
        });

        DB::table('telegram_scores')->insertUsing(['user_id', 'game', 'game_day', 'score', 'finished_at'],
            DB::table('photo_plays')->join('photo_games', 'photo_games.id', '=', 'photo_plays.photo_game_id')
                ->where('photo_plays.status', 'finished')->whereNotNull('photo_games.game_day')
                ->selectRaw("photo_plays.user_id, 'photo', photo_games.game_day, photo_plays.score, photo_plays.finished_at"));
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_scores');
    }
};

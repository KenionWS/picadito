<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tubos de colores (juego extra de Telegram) y qué juego extra se eligió a mano para cada día. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tubes_games', function (Blueprint $table) {
            $table->id();
            $table->date('game_day')->unique();
            $table->json('start');                              // un texto por tubo, de abajo hacia arriba (TubesBoard)
            $table->unsignedTinyInteger('min_moves');           // la menor cantidad de movimientos para resolverlo
            $table->timestamps();
        });

        Schema::create('tubes_plays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tubes_game_id')->constrained('tubes_games');
            $table->foreignId('user_id')->constrained('users');
            $table->enum('status', ['playing', 'won'])->default('playing');
            $table->json('tubes');
            $table->json('history');                            // cómo estaba antes de cada movimiento, para deshacer
            $table->unsignedTinyInteger('picked')->nullable();  // el tubo elegido, que espera destino
            $table->unsignedInteger('moves')->default(0);
            $table->unsignedBigInteger('board_message_id')->nullable(); // id en Telegram, para actualizarlo
            $table->unsignedTinyInteger('score')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->timestamps();
            $table->unique(['tubes_game_id', 'user_id'], 'uq_tubes_user');
        });

        Schema::create('extra_schedule', function (Blueprint $table) {
            $table->date('game_day')->primary();
            $table->string('game', 20);                         // código de DailyExtra::GAMES
            $table->foreignId('photo_game_id')->nullable()->constrained('photo_games')->nullOnDelete(); // qué foto; vacío = la que siga en la fila
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('extra_schedule');
        Schema::dropIfExists('tubes_plays');
        Schema::dropIfExists('tubes_games');
    }
};

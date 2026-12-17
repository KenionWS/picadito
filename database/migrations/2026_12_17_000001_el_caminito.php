<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** El caminito: juego extra de Telegram. Un tablero por día, igual para todos, que se arma solo. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('path_games', function (Blueprint $table) {
            $table->id();
            $table->date('game_day')->unique();
            $table->json('numbers');                            // casillas numeradas, en orden
            $table->timestamps();
        });

        Schema::create('path_plays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('path_game_id')->constrained('path_games');
            $table->foreignId('user_id')->constrained('users');
            $table->enum('status', ['playing', 'won'])->default('playing');
            $table->json('path');                               // casillas por las que pasó, en orden
            $table->unsignedInteger('backs')->default(0);       // veces que volvió atrás
            $table->unsignedBigInteger('board_message_id')->nullable(); // id en Telegram, para actualizarlo
            $table->unsignedTinyInteger('score')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->timestamps();
            $table->unique(['path_game_id', 'user_id'], 'uq_path_user');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('path_plays');
        Schema::dropIfExists('path_games');
    }
};

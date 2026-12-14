<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Buscaminas: juego extra de Telegram. Un tablero por día, igual para todos, que se arma solo. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mines_games', function (Blueprint $table) {
            $table->id();
            $table->date('game_day')->unique();
            $table->json('mines');                              // casillas con mina (0 a 35, de izquierda a derecha)
            $table->unsignedTinyInteger('start');               // casilla que ya viene abierta
            $table->timestamps();
        });

        Schema::create('mines_plays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mines_game_id')->constrained('mines_games');
            $table->foreignId('user_id')->constrained('users');
            $table->enum('status', ['playing', 'won', 'lost'])->default('playing');
            $table->json('opened');
            $table->json('flags');
            $table->boolean('flag_mode')->default(false);       // qué hace el próximo toque: abrir o marcar
            $table->unsignedBigInteger('board_message_id')->nullable(); // id en Telegram, para actualizarlo
            $table->unsignedTinyInteger('score')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->timestamps();
            $table->unique(['mines_game_id', 'user_id'], 'uq_mines_user');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mines_plays');
        Schema::dropIfExists('mines_games');
    }
};

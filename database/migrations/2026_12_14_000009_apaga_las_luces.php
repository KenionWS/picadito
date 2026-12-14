<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Apagá las luces: juego extra de Telegram. Un tablero por día, igual para todos, que se arma solo. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lights_games', function (Blueprint $table) {
            $table->id();
            $table->date('game_day')->unique();
            $table->unsignedInteger('start');                   // luces prendidas: un bit por casilla
            $table->unsignedTinyInteger('min_taps');            // la menor cantidad de toques para apagarlas
            $table->timestamps();
        });

        Schema::create('lights_plays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lights_game_id')->constrained('lights_games');
            $table->foreignId('user_id')->constrained('users');
            $table->enum('status', ['playing', 'won'])->default('playing');
            $table->unsignedInteger('lights');
            $table->unsignedInteger('taps')->default(0);
            $table->unsignedBigInteger('board_message_id')->nullable(); // id en Telegram, para actualizarlo
            $table->unsignedTinyInteger('score')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->timestamps();
            $table->unique(['lights_game_id', 'user_id'], 'uq_lights_user');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lights_plays');
        Schema::dropIfExists('lights_games');
    }
};

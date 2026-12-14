<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Foto flash: juego extra de Telegram. Va aparte de los desafíos: no toca el ranking ni las rachas. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('photo_games', function (Blueprint $table) {
            $table->id();
            $table->string('image', 60)->unique();              // archivo con nombre al azar en storage/app/private/fotos
            $table->json('questions');                          // [{text, options: [...], answer: índice}]
            $table->date('game_day')->nullable()->unique();     // vacío = en la fila, sale por orden
            $table->timestamps();
        });

        Schema::create('photo_plays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('photo_game_id')->constrained('photo_games');
            $table->foreignId('user_id')->constrained('users');
            $table->enum('status', ['watching', 'answering', 'finished'])->default('watching');
            $table->unsignedBigInteger('photo_message_id')->nullable(); // id en Telegram, para borrarla
            $table->dateTime('shown_at')->nullable();
            $table->unsignedSmallInteger('seconds')->nullable(); // cuánto la miró
            $table->json('answers');
            $table->unsignedTinyInteger('score')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->timestamps();
            $table->unique(['photo_game_id', 'user_id'], 'uq_photo_user');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('photo_plays');
        Schema::dropIfExists('photo_games');
    }
};

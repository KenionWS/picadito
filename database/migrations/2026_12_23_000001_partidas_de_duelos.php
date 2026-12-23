<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Cada partida terminada de un duelo, para ver en el admin quién ganó cada una y qué día. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('duel_rounds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('duel_id')->constrained()->cascadeOnDelete();
            $table->date('day')->nullable();                       // el día del duelo al que pertenece (duels.day)
            $table->unsignedTinyInteger('winner_seat')->nullable(); // null: empate
            $table->dateTime('finished_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('duel_rounds');
    }
};

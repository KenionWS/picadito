<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Duelos 1 vs 1 (tateti). Cada lugar lo ocupa una cuenta de Telegram, un navegador o los dos a la vez. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('duels', function (Blueprint $table) {
            $table->id();
            $table->string('code', 8)->unique();
            $table->string('game', 20);
            $table->enum('status', ['waiting', 'playing', 'finished'])->default('waiting');
            $table->json('state');
            $table->unsignedInteger('version')->default(1);     // cambia con cada jugada: la web pregunta por ella
            $table->unsignedInteger('ties')->default(0);
            $table->unsignedTinyInteger('streak_seat')->nullable();
            $table->unsignedInteger('streak')->default(0);
            foreach ([0, 1] as $seat) {                         // 0: quien armó el duelo; 1: quien aceptó
                $table->foreignId("p{$seat}_user_id")->nullable()->constrained('users')->nullOnDelete();
                $table->char("p{$seat}_browser", 64)->nullable();               // sha256 de la cookie
                $table->string("p{$seat}_name", 40)->nullable();
                $table->unsignedInteger("p{$seat}_wins")->default(0);
                $table->unsignedBigInteger("p{$seat}_message_id")->nullable();  // su tablero en Telegram
                $table->dateTime("p{$seat}_tapped_at")->nullable();             // última jugada desde Telegram
            }
            $table->timestamps();
            $table->index('updated_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('duels');
    }
};

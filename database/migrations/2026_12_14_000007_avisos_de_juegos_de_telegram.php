<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A quién se le avisó de cada juego extra de Telegram: único por persona, juego y día, para no avisar dos veces. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telegram_notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users');
            $table->string('game', 20);                         // photo, y los que se sumen
            $table->date('game_day');
            $table->unsignedBigInteger('message_id')->nullable();
            $table->enum('status', ['sent', 'failed']);
            $table->dateTime('created_at');
            $table->unique(['game', 'game_day', 'user_id'], 'uq_telegram_notice');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_notices');
    }
};

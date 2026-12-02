<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Juegos, calendario, contenido, desafíos diarios y partidas.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('game_types', function (Blueprint $table) {
            $table->smallIncrements('id');
            $table->string('code', 30)->unique();                // hangman, order, code, whois, emoji, price, connections
            $table->string('name', 60);
            $table->string('emoji', 8)->nullable();
            $table->text('rules_text');                          // reglas en 2 líneas, editable
            $table->json('config');                              // intentos, puntos, etc.
            $table->boolean('is_active')->default(true);
        });

        Schema::create('schedule_weekly', function (Blueprint $table) {
            $table->unsignedTinyInteger('weekday')->primary();   // 1 = lunes ... 7 = domingo
            $table->unsignedSmallInteger('game_type_id');
            $table->foreign('game_type_id')->references('id')->on('game_types');
        });

        Schema::create('schedule_overrides', function (Blueprint $table) {
            $table->date('game_day')->primary();
            $table->unsignedSmallInteger('game_type_id');
            $table->string('note', 200)->nullable();
            $table->foreign('game_type_id')->references('id')->on('game_types');
        });

        Schema::create('content_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('game_type_id');
            $table->json('payload');                             // esquema por juego (sección 5)
            $table->unsignedTinyInteger('difficulty')->default(2); // 1 fácil, 2 media, 3 difícil
            $table->string('tags', 200)->nullable();
            $table->enum('status', ['draft', 'approved', 'scheduled', 'used', 'archived'])->default('draft');
            $table->string('fingerprint', 64);                   // hash normalizado, evita repetir contenido
            $table->unsignedInteger('created_by_admin_id')->nullable();
            $table->dateTime('created_at');
            $table->unique(['game_type_id', 'fingerprint'], 'uq_game_fp');
            $table->foreign('game_type_id')->references('id')->on('game_types');
        });

        Schema::create('daily_challenges', function (Blueprint $table) {
            $table->id();
            $table->date('game_day')->unique();
            $table->unsignedInteger('number')->unique();         // #142 en el texto compartible
            $table->unsignedSmallInteger('game_type_id');
            $table->foreignId('content_item_id')->constrained('content_items');
            $table->json('snapshot');                            // copia del contenido y config al publicar
            $table->enum('status', ['scheduled', 'live', 'closed', 'voided'])->default('scheduled');
            $table->dateTime('published_at')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->foreign('game_type_id')->references('id')->on('game_types');
        });

        Schema::create('plays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users');
            $table->foreignId('daily_challenge_id')->constrained('daily_challenges');
            $table->enum('status', ['in_progress', 'won', 'lost', 'abandoned', 'voided'])->default('in_progress');
            $table->json('state');                               // estado propio del módulo
            $table->unsignedInteger('attempts')->default(0);
            $table->unsignedInteger('hints_used')->default(0);
            $table->unsignedTinyInteger('score')->nullable();
            $table->text('share_text')->nullable();
            $table->dateTime('started_at');
            $table->dateTime('finished_at')->nullable();
            $table->unique(['user_id', 'daily_challenge_id'], 'uq_user_challenge');
            $table->rawIndex('daily_challenge_id, score DESC, finished_at', 'idx_ranking');
        });

        Schema::create('play_moves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('play_id')->constrained('plays');
            $table->unsignedInteger('move_no');
            $table->string('input_raw', 500);
            $table->string('input_normalized', 500);
            $table->json('result');                              // {valid, correct, feedback...}
            $table->dateTime('created_at');
            $table->index(['play_id', 'move_no'], 'idx_play');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('play_moves');
        Schema::dropIfExists('plays');
        Schema::dropIfExists('daily_challenges');
        Schema::dropIfExists('content_items');
        Schema::dropIfExists('schedule_overrides');
        Schema::dropIfExists('schedule_weekly');
        Schema::dropIfExists('game_types');
    }
};

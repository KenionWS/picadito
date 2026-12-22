<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Quién aceptó el desafío de quién, para avisarles a los dos cómo salió. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rival_matches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('daily_challenge_id')->constrained('daily_challenges');
            $table->foreignId('challenger_id')->constrained('users');  // mandó el link
            $table->foreignId('rival_id')->constrained('users');       // entró por él
            $table->unsignedTinyInteger('challenger_score')->nullable();
            $table->unsignedTinyInteger('rival_score')->nullable();
            $table->dateTime('resolved_at')->nullable();
            $table->timestamps();
            $table->unique(['daily_challenge_id', 'challenger_id', 'rival_id'], 'uq_rival_match');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rival_matches');
    }
};

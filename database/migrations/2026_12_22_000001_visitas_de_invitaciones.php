<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Cuántos abren las páginas de invitación y cuántos tocan el botón para jugar. Solo totales por día. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invitation_visits', function (Blueprint $table) {
            $table->date('game_day');
            $table->enum('kind', ['challenge', 'league']);
            $table->unsignedInteger('opens')->default(0);
            $table->unsignedInteger('clicks')->default(0);
            $table->primary(['game_day', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invitation_visits');
    }
};

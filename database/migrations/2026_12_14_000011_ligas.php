<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A quién sacó de una liga la persona que la maneja: con el link no puede volver a entrar. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('league_bans', function (Blueprint $table) {
            $table->foreignId('league_id')->constrained('leagues');
            $table->foreignId('user_id')->constrained('users');
            $table->primary(['league_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('league_bans');
    }
};

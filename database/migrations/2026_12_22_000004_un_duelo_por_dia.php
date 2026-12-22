<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Un duelo por día, al mejor de 3: de qué día de juego es, a quién le cuenta y cómo va. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('duels', function (Blueprint $table) {
            $table->date('day')->nullable()->after('status')->index();       // null: nadie lo aceptó todavía
            $table->unsignedTinyInteger('day_seat')->nullable()->after('day'); // quien lo armó o, al otro día, quien pidió la revancha
            $table->json('series')->nullable()->after('day_seat');            // las que ganó cada uno y los empates, en el duelo de ese día
        });
    }

    public function down(): void
    {
        Schema::table('duels', fn (Blueprint $table) => $table->dropColumn(['day', 'day_seat', 'series']));
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Calendario: un override por fecha puede fijar también el contenido (asignado a mano desde el admin).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('schedule_overrides', function (Blueprint $table) {
            $table->unsignedBigInteger('content_item_id')->nullable()->after('game_type_id');
            $table->foreign('content_item_id')->references('id')->on('content_items')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('schedule_overrides', function (Blueprint $table) {
            $table->dropForeign(['content_item_id']);
            $table->dropColumn('content_item_id');
        });
    }
};

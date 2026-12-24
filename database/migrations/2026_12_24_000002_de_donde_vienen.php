<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Los lugares donde se publica Bocho, cada uno con su link, y lo que trae cada uno. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sources', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();   // va en el link: ?de=<code>
            $table->string('name', 60);
            $table->timestamp('created_at')->nullable();
        });
        // Totales por día: los duelos se borran a los dos meses y esto queda.
        Schema::create('source_days', function (Blueprint $table) {
            $table->foreignId('source_id')->constrained()->cascadeOnDelete();
            $table->date('game_day');
            $table->unsignedInteger('visits')->default(0);
            $table->unsignedInteger('duels')->default(0);
            $table->unsignedInteger('accepted')->default(0);
            $table->primary(['source_id', 'game_day']);
        });
        Schema::table('users', fn (Blueprint $table) => $table->foreignId('source_id')->nullable()->constrained()->nullOnDelete());
        Schema::table('duels', fn (Blueprint $table) => $table->foreignId('source_id')->nullable()->constrained()->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('duels', fn (Blueprint $table) => $table->dropConstrainedForeignId('source_id'));
        Schema::table('users', fn (Blueprint $table) => $table->dropConstrainedForeignId('source_id'));
        Schema::dropIfExists('source_days');
        Schema::dropIfExists('sources');
    }
};

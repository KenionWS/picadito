<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Palabra en común, ¿Quién miente? y Foto de cerca, los juegos extra de Telegram que son acertijos. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('puzzle_games', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20)->index();                // common, liar o zoom
            $table->date('game_day')->nullable()->unique();     // vacío = en la fila
            $table->json('payload');
            $table->timestamps();
        });

        Schema::create('puzzle_plays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('puzzle_game_id')->constrained('puzzle_games');
            $table->foreignId('user_id')->constrained('users');
            $table->enum('status', ['playing', 'won', 'lost'])->default('playing');
            $table->json('state');
            $table->unsignedTinyInteger('score')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->timestamps();
            $table->unique(['puzzle_game_id', 'user_id'], 'uq_puzzle_user');
        });

        // Ahora también se elige cuál de los acertijos cargados sale: el id es de la tabla del juego de ese día.
        Schema::table('extra_schedule', fn (Blueprint $table) => $table->unsignedBigInteger('item_id')->nullable()->after('game'));
        DB::table('extra_schedule')->update(['item_id' => DB::raw('photo_game_id')]);
        Schema::table('extra_schedule', fn (Blueprint $table) => $table->dropConstrainedForeignId('photo_game_id'));

        foreach (require database_path('seeders/data/common_words.php') as $payload) {
            DB::table('puzzle_games')->insert(['kind' => 'common', 'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE), 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        DB::table('extra_schedule')->whereIn('game', ['common', 'liar', 'zoom'])->delete();
        Schema::table('extra_schedule', fn (Blueprint $table) => $table->foreignId('photo_game_id')->nullable()->constrained('photo_games')->nullOnDelete());
        DB::table('extra_schedule')->whereIn('item_id', DB::table('photo_games')->select('id'))->update(['photo_game_id' => DB::raw('item_id')]);
        Schema::table('extra_schedule', fn (Blueprint $table) => $table->dropColumn('item_id'));
        Schema::dropIfExists('puzzle_plays');
        Schema::dropIfExists('puzzle_games');
    }
};

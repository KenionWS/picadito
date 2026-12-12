<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Aviso diario del juego nuevo y contador de mensajes.
 * - users.notify_daily: opt-out del aviso (AVISOS NO).
 * - daily_notices: a quién se le avisó cada día (único por día y usuario: nunca dos avisos).
 * - messages.billable y pricing_category: lo que informa Meta en los webhooks de estado.
 * - La hora de salida pasa de 08:00 a 10:00, salvo que ya se haya cambiado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('notify_daily')->default(true)->after('notify_results');
        });

        Schema::create('daily_notices', function (Blueprint $table) {
            $table->id();
            $table->date('game_day');
            $table->foreignId('user_id')->constrained('users');
            $table->unsignedBigInteger('message_id')->nullable();
            $table->enum('status', ['sent', 'failed']);
            $table->dateTime('created_at');
            $table->unique(['game_day', 'user_id'], 'uq_notice_day_user');
        });

        Schema::table('messages', function (Blueprint $table) {
            $table->boolean('billable')->nullable()->after('delivery_status');
            $table->string('pricing_category', 30)->nullable()->after('billable');
            $table->index(['direction', 'created_at'], 'idx_direction_time');
        });

        $this->releaseHour('08:00', '10:00');
    }

    public function down(): void
    {
        $this->releaseHour('10:00', '08:00');

        Schema::table('messages', function (Blueprint $table) {
            $table->dropIndex('idx_direction_time');
            $table->dropColumn(['billable', 'pricing_category']);
        });
        Schema::dropIfExists('daily_notices');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('notify_daily'));
    }

    private function releaseHour(string $from, string $to): void
    {
        $row = DB::table('settings')->where('key', 'release_hour')->first();
        if ($row && json_decode($row->value, true) === $from) {
            DB::table('settings')->where('key', 'release_hour')->update(['value' => json_encode($to)]);
        }
    }
};

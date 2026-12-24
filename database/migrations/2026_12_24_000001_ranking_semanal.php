<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - weekly_notices: a quién se le mandó el ranking de cada semana (único por semana y usuario).
 * - El permiso de WhatsApp pasa a ser uno por envío: el aviso y el resumen heredan el que había.
 */
return new class extends Migration
{
    private const SPLIT = ['daily_notice_whatsapp', 'results_whatsapp'];

    public function up(): void
    {
        Schema::create('weekly_notices', function (Blueprint $table) {
            $table->id();
            $table->date('week_start');
            $table->foreignId('user_id')->constrained('users');
            $table->unsignedBigInteger('message_id')->nullable();
            $table->enum('status', ['sent', 'failed']);
            $table->dateTime('created_at');
            $table->unique(['week_start', 'user_id'], 'uq_weekly_week_user');
        });

        if ($old = Setting::where('key', 'whatsapp_auto_messages')->first()) {
            foreach (self::SPLIT as $key) {
                Setting::updateOrCreate(['key' => $key], ['value' => $old->value]);
            }
            Setting::where('key', 'whatsapp_auto_messages')->delete();
        }
    }

    public function down(): void
    {
        $on = Setting::whereIn('key', self::SPLIT)->get()->contains(fn ($s) => (bool) $s->value);
        Setting::updateOrCreate(['key' => 'whatsapp_auto_messages'], ['value' => $on]);
        Setting::whereIn('key', self::SPLIT)->delete();
        Schema::dropIfExists('weekly_notices');
    }
};

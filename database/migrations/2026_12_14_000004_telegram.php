<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Telegram al lado de WhatsApp. Un jugador puede tener uno, el otro o los dos (es la misma cuenta).
 * - users.telegram_link_token: link personal para unir el Telegram; se borra al usarlo.
 * - users.telegram_blocked: bloqueó el bot en Telegram.
 * - messages.channel: por dónde fue cada mensaje (los de Telegram no cuentan para Meta).
 */
return new class extends Migration
{
    private const PROFILE_TEXT = [
        '¿Con qué nombre querés aparecer en el ranking? Escribilo (de 3 a 20 caracteres) o tocá el botón para usar tu nombre de WhatsApp.',
        '¿Con qué nombre querés aparecer en el ranking? Escribilo (de 3 a 20 caracteres) o tocá el botón para usar tu nombre de perfil.',
    ];

    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('wa_id', 32)->nullable()->change();
            $table->string('telegram_id', 32)->nullable()->unique()->after('wa_id');
            $table->string('telegram_link_token', 40)->nullable()->unique()->after('telegram_id');
            $table->boolean('telegram_blocked')->default(false)->after('telegram_link_token');
        });

        Schema::table('messages', function (Blueprint $table) {
            $table->string('channel', 10)->default('whatsapp')->after('direction');
        });

        $this->profileText(self::PROFILE_TEXT[0], self::PROFILE_TEXT[1]);
    }

    /** Quien solo tiene Telegram queda con un wa_id inventado ("tg-123"), porque antes era obligatorio. */
    public function down(): void
    {
        DB::table('users')->whereNull('wa_id')->update(['wa_id' => DB::raw("CONCAT('tg-', telegram_id)")]);

        Schema::table('messages', fn (Blueprint $table) => $table->dropColumn('channel'));
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['telegram_id', 'telegram_link_token', 'telegram_blocked']);
            $table->string('wa_id', 32)->nullable(false)->change();
        });

        $this->profileText(self::PROFILE_TEXT[1], self::PROFILE_TEXT[0]);
    }

    private function profileText(string $from, string $to): void
    {
        DB::table('bot_texts')->where('key', 'ask_alias_with_profile')->where('text', $from)->update(['text' => $to]);
    }
};

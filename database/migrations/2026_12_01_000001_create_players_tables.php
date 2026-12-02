<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Usuarios (jugadores de WhatsApp) y su sesión de conversación.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('wa_id', 32)->unique();               // id de WhatsApp (teléfono)
            $table->string('profile_name', 100)->nullable();     // nombre de perfil de WhatsApp
            $table->string('alias', 30)->nullable()->unique();   // nombre público en rankings
            $table->enum('status', ['onboarding', 'active', 'paused', 'blocked', 'unsubscribed'])->default('onboarding');
            $table->boolean('bot_paused')->default(false);       // handoff: el admin atiende a mano
            $table->boolean('is_test')->default(false);          // usuarios del simulador: fuera de rankings y métricas
            $table->integer('current_streak')->default(0);
            $table->integer('best_streak')->default(0);
            $table->date('last_played_day')->nullable();
            $table->boolean('notify_results')->default(true);    // RESULTADOS NO lo apaga
            $table->string('referral_code', 12)->unique();
            $table->foreignId('referred_by_user_id')->nullable()->constrained('users');
            $table->dateTime('accepted_terms_at')->nullable();
            $table->dateTime('last_inbound_at')->nullable();     // para la ventana de 24 h
            $table->dateTime('created_at');
        });

        Schema::create('user_sessions', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained('users');
            $table->string('state', 40)->default('idle');        // idle, in_game, onboarding_welcome, setting_alias...
            $table->json('context')->nullable();
            $table->dateTime('updated_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_sessions');
        Schema::dropIfExists('users');
    }
};

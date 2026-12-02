<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Ligas, conversaciones, admin, configuración, métricas y resumen diario.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leagues', function (Blueprint $table) {
            $table->id();
            $table->string('name', 40);
            $table->string('code', 8)->unique();
            $table->foreignId('owner_user_id')->constrained('users');
            $table->enum('status', ['active', 'hidden'])->default('active');
            $table->dateTime('created_at');
        });

        Schema::create('league_members', function (Blueprint $table) {
            $table->foreignId('league_id')->constrained('leagues');
            $table->foreignId('user_id')->constrained('users');
            $table->dateTime('joined_at');
            $table->primary(['league_id', 'user_id']);
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users');
            $table->enum('direction', ['in', 'out']);
            $table->string('wa_message_id', 100)->nullable()->unique(); // idempotencia de webhooks
            $table->enum('type', ['text', 'interactive', 'button_reply', 'list_reply', 'image', 'template', 'unsupported']);
            $table->text('body')->nullable();
            $table->json('payload')->nullable();                 // crudo de Meta o del mensaje armado
            $table->enum('sent_by', ['user', 'bot', 'admin']);
            $table->unsignedInteger('admin_user_id')->nullable();
            $table->unsignedBigInteger('play_id')->nullable();   // para marcar la partida en el chat
            $table->string('intent', 40)->nullable();            // comando o jugada que resolvió el Router
            $table->boolean('understood')->nullable();           // 0 = el bot no entendió
            $table->enum('delivery_status', ['queued', 'sent', 'delivered', 'read', 'failed'])->nullable();
            $table->json('error')->nullable();
            $table->dateTime('created_at');
            $table->index(['user_id', 'created_at'], 'idx_user_time');
            $table->index(['understood', 'created_at'], 'idx_not_understood');
        });

        Schema::create('admin_users', function (Blueprint $table) {
            $table->increments('id');
            $table->string('email', 150)->unique();
            $table->string('password_hash', 255);
            $table->enum('role', ['owner', 'editor', 'viewer'])->default('editor');
            $table->rememberToken();
            $table->dateTime('last_login_at')->nullable();
        });

        Schema::create('bot_texts', function (Blueprint $table) {
            $table->string('key', 60)->primary();                // welcome, already_played, unknown_input...
            $table->text('text');                                // admite {alias}, {score}, {position}, {streak}...
            $table->dateTime('updated_at');
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 60)->primary();                // release_hour, bot_global_pause, maintenance_text...
            $table->json('value');
        });

        Schema::create('audit_log', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('admin_user_id');
            $table->string('action', 60);
            $table->string('entity', 40);
            $table->string('entity_id', 40);
            $table->json('diff')->nullable();
            $table->dateTime('created_at');
        });

        Schema::create('metrics_daily', function (Blueprint $table) {
            $table->date('game_day')->primary();
            $table->integer('new_users');
            $table->integer('players');
            $table->integer('plays_finished');
            $table->decimal('win_rate', 5, 2)->nullable();
            $table->decimal('avg_score', 5, 2)->nullable();
            $table->decimal('d1_retention', 5, 2)->nullable();   // de los nuevos de ayer, % que jugó hoy
            $table->decimal('d7_retention', 5, 2)->nullable();
            $table->integer('referred_new_users')->default(0);
        });

        Schema::create('results_broadcasts', function (Blueprint $table) {
            $table->id();
            $table->date('game_day');
            $table->enum('triggered_by', ['cron', 'admin']);
            $table->unsignedInteger('admin_user_id')->nullable();
            $table->enum('status', ['queued', 'sending', 'done', 'failed'])->default('queued');
            $table->integer('eligible')->default(0);
            $table->integer('sent')->default(0);
            $table->integer('skipped')->default(0);              // fuera de ventana, pausados, ya recibido
            $table->integer('failed')->default(0);
            $table->dateTime('started_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->index('game_day', 'idx_day');
        });

        Schema::create('results_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('broadcast_id')->constrained('results_broadcasts');
            $table->date('game_day');
            $table->foreignId('user_id')->constrained('users');
            $table->unsignedBigInteger('message_id')->nullable(); // fila en messages
            $table->enum('status', ['sent', 'failed', 'skipped']);
            $table->string('skip_reason', 40)->nullable();       // window_closed, opted_out, bot_paused
            $table->dateTime('created_at');
            $table->unique(['game_day', 'user_id'], 'uq_day_user');
        });
    }

    public function down(): void
    {
        foreach (['results_deliveries', 'results_broadcasts', 'metrics_daily', 'audit_log', 'settings',
            'bot_texts', 'admin_users', 'messages', 'league_members', 'leagues'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};

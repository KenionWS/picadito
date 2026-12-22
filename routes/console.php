<?php

use App\Models\Duel;
use App\Support\GameClock;
use App\Support\Settings;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

// Idempotente: a la hora de salida (release_hour) cierra el desafío anterior y publica el nuevo.
// Correr cada 5 minutos evita depender de la hora exacta y de que la configuración cambie desde el admin.
// Después de publicar se reconcilian las rachas (también idempotente).
Schedule::command('challenge:publish')->everyFiveMinutes()->withoutOverlapping()
    ->after(fn () => Artisan::call('streaks:reconcile'));

// Aviso de "salió el juego de hoy": el comando decide si corresponde (la hora siguiente a la salida) y a quién le falta.
Schedule::command('daily:notify')->everyMinute()->withoutOverlapping(10);

// Foto flash: borra las fotos que alguien dejó abiertas.
Schedule::command('photos:expire')->everyMinute()->withoutOverlapping(5);

// Duelos 1 vs 1: los que nadie toca hace dos meses se borran (tienen el nombre que puso la gente en la web).
Schedule::call(fn () => Duel::where('updated_at', '<', now()->subDays(60))->delete())->daily()->name('duels-prune');

// Señal de vida del cron, para mostrarla en Configuración.
Schedule::call(fn () => Cache::forever('bocho:cron-last-run', now()->timestamp))->everyMinute()->name('cron-heartbeat');

// Resumen diario de resultados a la hora de settings.results_hour (default 21:00), si results_auto está prendido.
// Si corriera dos veces, results_deliveries (único por día y usuario) evita mandar dos resúmenes.
Schedule::command('results:send')->everyMinute()->withoutOverlapping()
    ->when(function () {
        $settings = app(Settings::class);

        return (bool) $settings->get('results_auto', true)
            && app(GameClock::class)->now()->format('H:i') === (string) $settings->get('results_hour', '21:00');
    });

// Hosting compartido (sin worker permanente): procesa la cola cada minuto hasta vaciarla.
// Va último para que el resumen que encola results:send salga en la misma corrida.
if (config('bocho.cron_queue_worker')) {
    Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=5')->everyMinute()->withoutOverlapping(15);
}

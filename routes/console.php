<?php

use Illuminate\Support\Facades\Schedule;

// Idempotente: a la hora de salida (release_hour) cierra el desafío anterior y publica el nuevo.
// Correr cada 5 minutos evita depender de la hora exacta y de que la configuración cambie desde el admin.
Schedule::command('challenge:publish')->everyFiveMinutes()->withoutOverlapping();

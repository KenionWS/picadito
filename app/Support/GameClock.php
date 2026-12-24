<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Día de juego: el período entre dos horarios de salida (por defecto 08:00 a 07:59, hora de Buenos Aires).
 * Se calcula como DATE(now - release_hour). El simulador puede fijar otra fecha con travelTo().
 */
class GameClock
{
    private ?CarbonImmutable $fixed = null;

    public function __construct(private Settings $settings) {}

    public function now(): CarbonImmutable
    {
        return $this->fixed ?? CarbonImmutable::now(config('app.timezone'));
    }

    /** Solo para el simulador: hace de cuenta que "ahora" es este momento. */
    public function travelTo(?CarbonImmutable $moment): void
    {
        $this->fixed = $moment?->setTimezone(config('app.timezone'));
    }

    public function isTraveling(): bool
    {
        return $this->fixed !== null;
    }

    public function gameDay(?CarbonImmutable $at = null): string
    {
        [$h, $m] = $this->releaseHour();
        $at = ($at ?? $this->now())->setTimezone(config('app.timezone'));

        return $at->subHours($h)->subMinutes($m)->toDateString();
    }

    public function previousGameDay(string $day): string
    {
        return CarbonImmutable::parse($day)->subDay()->toDateString();
    }

    /** Momento en que sale el próximo desafío. */
    public function nextRelease(?CarbonImmutable $at = null): CarbonImmutable
    {
        [$h, $m] = $this->releaseHour();
        $day = CarbonImmutable::parse($this->gameDay($at), config('app.timezone'));

        return $day->addDay()->setTime($h, $m);
    }

    /** "5 h 20 min" hasta el próximo juego. */
    public function timeToNext(?CarbonImmutable $at = null): string
    {
        $at ??= $this->now();
        $minutes = max(1, (int) ceil($at->diffInSeconds($this->nextRelease($at)) / 60));
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;

        return $h > 0 ? "{$h} h {$m} min" : "{$m} min";
    }

    /**
     * La última vez que tocó esa hora ("21:00"), si fue hace menos de $graceMinutes; si no, null.
     * Para los envíos automáticos: si el cron se saltea un minuto, salen un rato después en vez de perderse.
     */
    public function dueAt(string $hour, int $graceMinutes = 120): ?CarbonImmutable
    {
        $now = $this->now();
        $moment = $now->setTimeFromTimeString($hour);
        $moment = $moment->gt($now) ? $moment->subDay() : $moment;

        return $moment->diffInMinutes($now) < $graceMinutes ? $moment : null;
    }

    /** @return array{0:int,1:int} */
    private function releaseHour(): array
    {
        $value = (string) $this->settings->get('release_hour', '08:00');
        [$h, $m] = array_map('intval', explode(':', $value) + [1 => 0]);

        return [$h, $m];
    }
}

<?php

namespace Tests\Unit;

use App\Support\GameClock;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Mockery;
use Tests\TestCase;

class GameClockTest extends TestCase
{
    private function clock(string $releaseHour = '08:00'): GameClock
    {
        $settings = Mockery::mock(Settings::class);
        $settings->shouldReceive('get')->with('release_hour', '08:00')->andReturn($releaseHour);

        return new GameClock($settings);
    }

    private function at(string $time): CarbonImmutable
    {
        return CarbonImmutable::parse($time, 'America/Argentina/Buenos_Aires');
    }

    public function test_game_day_changes_at_release_hour(): void
    {
        $clock = $this->clock();

        $this->assertSame('2026-11-29', $clock->gameDay($this->at('2026-11-30 07:59:59')));
        $this->assertSame('2026-11-30', $clock->gameDay($this->at('2026-11-30 08:00:00')));
        $this->assertSame('2026-11-30', $clock->gameDay($this->at('2026-12-01 07:59:00')));
        $this->assertSame('2026-11-30', $clock->gameDay($this->at('2026-11-30 23:59:00')));
    }

    public function test_game_day_uses_buenos_aires_even_if_input_is_utc(): void
    {
        // 10:30 UTC = 07:30 en Buenos Aires: todavía es el día anterior.
        $this->assertSame('2026-11-29', $this->clock()->gameDay(CarbonImmutable::parse('2026-11-30 10:30', 'UTC')));
    }

    public function test_custom_release_hour(): void
    {
        $clock = $this->clock('09:30');
        $this->assertSame('2026-11-29', $clock->gameDay($this->at('2026-11-30 09:29')));
        $this->assertSame('2026-11-30', $clock->gameDay($this->at('2026-11-30 09:30')));
    }

    public function test_time_to_next_release(): void
    {
        $clock = $this->clock();
        $this->assertSame('2 h 30 min', $clock->timeToNext($this->at('2026-11-30 05:30')));
        $this->assertSame('22 h 0 min', $clock->timeToNext($this->at('2026-11-30 10:00')));
    }

    public function test_travel_to_fixes_now(): void
    {
        $clock = $this->clock();
        $clock->travelTo($this->at('2026-11-23 12:00'));

        $this->assertTrue($clock->isTraveling());
        $this->assertSame('2026-11-23', $clock->gameDay());
    }
}

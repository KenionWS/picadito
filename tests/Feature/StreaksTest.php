<?php

namespace Tests\Feature;

use App\Games\Streaks;
use App\Models\User;

class StreaksTest extends BotTestCase
{
    private function streaks(): Streaks
    {
        return app(Streaks::class);
    }

    private function withStreak(string $alias, int $current, ?string $lastPlayed, int $best = 0): User
    {
        return $this->player($alias, ['current_streak' => $current, 'best_streak' => max($best, $current), 'last_played_day' => $lastPlayed]);
    }

    public function test_consecutive_days_add_up_and_a_missed_day_restarts(): void
    {
        $this->challengeOn('2026-11-30');
        $this->challengeOn('2026-12-01');
        $this->challengeOn('2026-12-02');
        $user = $this->player('Ana');

        $this->streaks()->recordFinishedPlay($user, '2026-11-30');
        $this->streaks()->recordFinishedPlay($user, '2026-12-01');
        $this->assertSame(2, $user->fresh()->current_streak);

        $this->streaks()->recordFinishedPlay($user, '2026-12-01'); // mismo día: no suma
        $this->assertSame(2, $user->fresh()->current_streak);

        $this->streaks()->recordFinishedPlay($user, '2026-12-03'); // salteó el 2
        $this->assertSame(1, $user->fresh()->current_streak);
        $this->assertSame(2, $user->fresh()->best_streak);
    }

    public function test_voided_day_does_not_cut_the_streak(): void
    {
        $this->challengeOn('2026-11-30');
        $this->challengeOn('2026-12-01')->update(['status' => 'voided']);
        $user = $this->player('Ana');

        $this->streaks()->recordFinishedPlay($user, '2026-11-30');
        $this->streaks()->recordFinishedPlay($user, '2026-12-02');

        $this->assertSame(2, $user->fresh()->current_streak);
    }

    public function test_day_without_a_published_challenge_does_not_cut_the_streak(): void
    {
        $this->challengeOn('2026-11-30');
        $user = $this->player('Ana');

        $this->streaks()->recordFinishedPlay($user, '2026-11-30');
        $this->streaks()->recordFinishedPlay($user, '2026-12-02'); // el 1 no hubo juego (sin módulo o sin contenido)

        $this->assertSame(2, $user->fresh()->current_streak);
    }

    public function test_reconcile_resets_whoever_missed_the_previous_playable_day(): void
    {
        $this->challengeOn('2026-11-30');
        $this->challengeOn('2026-12-01');

        $playedYesterday = $this->withStreak('Ana', 3, '2026-11-30');
        $playedToday = $this->withStreak('Beto', 2, '2026-12-01');
        $missed = $this->withStreak('Caro', 5, '2026-11-29', best: 7);

        $this->travelToBa('2026-12-01 10:00');
        $this->artisan('streaks:reconcile')->expectsOutput('Rachas cortadas: 1.')->assertSuccessful();

        $this->assertSame(3, $playedYesterday->fresh()->current_streak);
        $this->assertSame(2, $playedToday->fresh()->current_streak);
        $this->assertSame(0, $missed->fresh()->current_streak);
        $this->assertSame(7, $missed->fresh()->best_streak);
    }

    public function test_reconcile_skips_voided_previous_day(): void
    {
        $this->challengeOn('2026-11-30');
        $this->challengeOn('2026-12-01')->update(['status' => 'voided']);
        $ana = $this->withStreak('Ana', 4, '2026-11-30');

        $this->assertSame(0, $this->streaks()->reconcile('2026-12-02'));
        $this->assertSame(4, $ana->fresh()->current_streak);
    }

    public function test_racha_command(): void
    {
        $this->onboardSim();
        $this->sim('gambeta');

        $body = $this->sim('RACHA')->json('replies.0.body');
        $this->assertStringContainsString('Racha actual: 1 día', $body);
        $this->assertStringContainsString('Mejor racha: 1 día', $body);
    }
}

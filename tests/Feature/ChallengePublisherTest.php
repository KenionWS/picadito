<?php

namespace Tests\Feature;

use App\Games\ChallengePublisher;
use App\Models\ContentItem;
use App\Models\DailyChallenge;
use App\Models\GameType;
use App\Models\Play;
use App\Models\ScheduleOverride;
use App\Models\User;

class ChallengePublisherTest extends BotTestCase
{
    private function publisher(): ChallengePublisher
    {
        return app(ChallengePublisher::class);
    }

    public function test_publishes_monday_hangman_with_frozen_snapshot_and_marks_content_used(): void
    {
        $challenge = $this->publisher()->ensureForDay('2026-11-30');

        $this->assertSame(1, $challenge->number);
        $this->assertSame('live', $challenge->status);
        $this->assertSame('GAMBETA', $challenge->snapshot['word']);
        $this->assertSame('hangman', $challenge->snapshot['_meta']['game']);
        $this->assertSame(6, $challenge->snapshot['config']['max_errors']);
        $this->assertSame('used', $challenge->contentItem->status);
    }

    public function test_is_idempotent(): void
    {
        $a = $this->publisher()->ensureForDay('2026-11-30');
        $b = $this->publisher()->ensureForDay('2026-11-30');

        $this->assertSame($a->id, $b->id);
        $this->assertSame(1, DailyChallenge::count());
    }

    public function test_manually_scheduled_content_goes_first(): void
    {
        $second = ContentItem::where('game_type_id', GameType::where('code', 'hangman')->value('id'))->orderByDesc('id')->first();
        $second->update(['status' => 'scheduled']);

        $this->assertSame('CHIMICHURRI', $this->publisher()->ensureForDay('2026-11-30')->snapshot['word']);
    }

    public function test_publishing_closes_previous_day_and_abandons_half_played_games(): void
    {
        $monday = $this->publisher()->ensureForDay('2026-11-30');
        $user = User::create(['wa_id' => '5491100000001', 'alias' => 'Uno', 'status' => 'active']);
        $play = Play::create(['user_id' => $user->id, 'daily_challenge_id' => $monday->id, 'state' => [], 'started_at' => now()]);

        ScheduleOverride::create(['game_day' => '2026-12-01', 'game_type_id' => GameType::where('code', 'hangman')->value('id')]);
        $tuesday = $this->publisher()->ensureForDay('2026-12-01');

        $this->assertSame(2, $tuesday->number);
        $this->assertSame('closed', $monday->fresh()->status);
        $this->assertSame('abandoned', $play->fresh()->status);
        $this->assertSame(0, $play->fresh()->score);
    }

    public function test_returns_null_without_module_or_without_content(): void
    {
        config(['games.modules' => array_diff_key(config('games.modules'), ['order' => true])]);
        $this->assertNull($this->publisher()->ensureForDay('2026-12-01')); // martes: Ordená sin módulo

        ContentItem::query()->update(['status' => 'archived']);
        $this->assertNull($this->publisher()->ensureForDay('2026-11-30'));
    }

    public function test_command_with_game_replaces_an_unplayed_challenge(): void
    {
        $this->artisan('challenge:publish', ['--date' => '2026-12-01'])->assertSuccessful();
        $this->assertSame('order', DailyChallenge::whereDate('game_day', '2026-12-01')->first()->snapshot['_meta']['game']);

        $this->artisan('challenge:publish', ['--date' => '2026-12-01', '--game' => 'hangman'])->assertSuccessful();

        $this->assertSame('hangman', DailyChallenge::whereDate('game_day', '2026-12-01')->first()->snapshot['_meta']['game']);
    }
}

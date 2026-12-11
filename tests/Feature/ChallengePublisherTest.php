<?php

namespace Tests\Feature;

use App\Games\ChallengePublisher;
use App\Models\ContentItem;
use App\Models\DailyChallenge;
use App\Models\GameType;
use App\Models\Play;
use App\Models\ScheduleOverride;
use App\Models\User;
use App\Support\Settings;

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

    // --- Curva de dificultad semanal ------------------------------------------------------------

    private function items(string $game)
    {
        return ContentItem::where('game_type_id', GameType::where('code', $game)->value('id'))->orderBy('id')->get();
    }

    public function test_picks_the_oldest_approved_content_with_the_difficulty_of_the_day(): void
    {
        // Lunes = nivel 1: el más nuevo es el único fácil, así que gana aunque haya uno más viejo.
        [$gambeta, $chimichurri] = $this->items('hangman');
        $chimichurri->update(['difficulty' => 1]);

        $challenge = $this->publisher()->ensureForDay('2026-11-30');

        $this->assertSame('CHIMICHURRI', $challenge->snapshot['word']);
        $this->assertSame(1, $challenge->snapshot['_meta']['difficulty']);
        $this->assertArrayNotHasKey('difficulty_note', $challenge->snapshot['_meta']);
    }

    public function test_falls_back_to_the_closest_difficulty_and_leaves_a_note(): void
    {
        // Domingo = nivel 3. Sin nivel 3, usa el 2 y deja la alerta.
        [$easy, $hard] = $this->items('connections');
        $this->assertSame(3, $hard->difficulty);
        $hard->update(['status' => 'archived']);

        $challenge = $this->publisher()->ensureForDay('2026-12-06');

        $this->assertSame($easy->id, $challenge->content_item_id);
        $this->assertSame('Domingo sin contenido nivel 3, se usó nivel 2', $challenge->snapshot['_meta']['difficulty_note']);
    }

    public function test_fallback_prefers_the_lower_difficulty_first(): void
    {
        // Miércoles = nivel 2. Con uno de nivel 3 (más viejo) y uno de nivel 1, toma el 1.
        [$first, $second] = $this->items('code');
        $first->update(['difficulty' => 3]);
        $second->update(['difficulty' => 1]);

        $challenge = $this->publisher()->ensureForDay('2026-12-02');

        $this->assertSame($second->id, $challenge->content_item_id);
        $this->assertSame('Miércoles sin contenido nivel 2, se usó nivel 1', $challenge->snapshot['_meta']['difficulty_note']);
    }

    public function test_curve_comes_from_settings_and_manual_assignment_wins(): void
    {
        [$easy, $hard] = $this->items('connections');

        app(Settings::class)->set('difficulty_by_weekday', ['1' => 1, '2' => 1, '3' => 2, '4' => 2, '5' => 2, '6' => 3, '7' => 2]);
        $this->assertSame($easy->id, $this->publisher()->contentFor('2026-12-06', GameType::where('code', 'connections')->first())->id);

        // Lo asignado a mano en el calendario va primero, sin importar la curva.
        ScheduleOverride::create(['game_day' => '2026-12-06', 'game_type_id' => $hard->game_type_id, 'content_item_id' => $hard->id]);
        $challenge = $this->publisher()->ensureForDay('2026-12-06');
        $this->assertSame($hard->id, $challenge->content_item_id);
        $this->assertArrayNotHasKey('difficulty_note', $challenge->snapshot['_meta']);
    }

    public function test_new_challenges_use_the_new_rules(): void
    {
        $code = $this->publisher()->ensureForDay('2026-12-02');
        $this->assertSame(6, $code->snapshot['config']['max_attempts']);
        $this->assertTrue($code->snapshot['config']['allow_repeats']);
        $this->assertSame(15, $code->snapshot['config']['points_step']);
        $this->assertStringContainsString('6 intentos', $code->snapshot['rules_text']);

        $connections = $this->publisher()->ensureForDay('2026-12-06');
        $this->assertCount(4, $connections->snapshot['groups']);
        $this->assertCount(16, $connections->snapshot['words']);
    }
}

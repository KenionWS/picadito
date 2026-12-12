<?php

namespace Tests\Feature;

use App\Games\ChallengePublisher;
use App\Models\BotText;
use App\Models\ContentItem;
use App\Models\GameType;
use App\Models\Play;
use App\Support\BotTexts;

/** Migración de Palabra oculta a 4 jugadas, y el mensaje único al terminar cualquier juego. */
class HangmanInFourMovesTest extends BotTestCase
{
    public function test_migration_keeps_the_game_already_published_with_its_rules(): void
    {
        $migration = require database_path('migrations/2026_12_14_000003_palabra_oculta_en_4_jugadas.php');
        $new = GameType::where('code', 'hangman')->firstOrFail()->only(['rules_text', 'config']);
        BotText::query()->updateOrCreate(['key' => 'hangman.board'], ['text' => 'viejo']);

        $migration->down();
        $old = GameType::where('code', 'hangman')->firstOrFail();
        $challenge = app(ChallengePublisher::class)->ensureForDay('2026-11-30');
        $challenge->update(['snapshot' => ['rules_text' => $old->rules_text, 'config' => $old->config] + $challenge->snapshot]);
        $this->onboardSim();
        $this->sim('a');

        $migration->up();
        $this->assertEquals($new, GameType::where('code', 'hangman')->firstOrFail()->only(['rules_text', 'config']));
        $this->assertNull(BotText::find('hangman.board'));

        $this->assertStringContainsString('Errores restantes: 5', $this->sim('z')->json('replies.0.body'));
        $this->sim('gambeta');
        $this->assertSame(['won', 90], [Play::first()->status, Play::first()->score]);

        $this->travelToBa('2026-12-07 10:00');
        $this->assertSame(4, app(ChallengePublisher::class)->ensureForDay('2026-12-07')->snapshot['config']['max_moves']);
    }

    public function test_finished_message_adds_my_row_when_i_am_below_the_top(): void
    {
        $monday = $this->challengeOn('2026-11-30');
        foreach (range(1, 6) as $i) {
            $this->finished($this->player("Jugador$i"), $monday, 100, '2026-11-30 09:00');
        }
        $this->onboardSim();
        $this->sim('aeors');
        $this->sim('m');
        $body = $this->sim('mate')->json('replies.1.body');

        $this->assertStringContainsString("🥇 Jugador5 · 100\n7. Tester · 90 👈", $body);
        $this->assertStringNotContainsString('Jugador6', $body);
    }

    public function test_long_result_goes_in_its_own_message_and_is_never_cut(): void
    {
        $this->onboardSim();
        BotText::query()->updateOrCreate(['key' => 'result_won'], ['text' => str_repeat('largo ', 170).'FIN']);
        app(BotTexts::class)->flush();
        $replies = $this->sim('gambeta')->json('replies');

        $this->assertCount(4, $replies);
        $this->assertStringEndsWith('FIN', $replies[1]['body']);
        $this->assertStringContainsString('Ranking de hoy', $replies[2]['body']);
        $this->assertCount(2, $replies[2]['buttons']);
    }

    public function test_every_seeded_word_can_be_played(): void
    {
        foreach (ContentItem::where('game_type_id', GameType::where('code', 'hangman')->value('id'))->get() as $item) {
            $this->actingAs($this->admin, 'admin')->postJson(route('admin.simulator.preview'), ['content_item_id' => $item->id])->assertOk();
            $this->sim('a e o r s');
            $end = $this->sim($item->payload['word'])->json();
            $this->assertSame('preview_finished', $end['intent']);
            $this->assertStringContainsString('🥇 Simulador', $end['replies'][1]['body']);
        }
    }
}

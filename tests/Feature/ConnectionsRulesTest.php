<?php

namespace Tests\Feature;

use App\Games\ChallengePublisher;
use App\Models\GameType;

/** La migración que aclara Conexiones: corrige también el desafío ya publicado, sin tocar el tablero. */
class ConnectionsRulesTest extends BotTestCase
{
    public function test_migration_updates_rules_and_live_challenge(): void
    {
        $migration = require database_path('migrations/2026_12_14_000002_conexiones_mas_claro.php');
        $new = GameType::where('code', 'connections')->value('rules_text');

        $migration->down();
        $this->assertStringContainsString('Ojo con las trampas', GameType::where('code', 'connections')->value('rules_text'));

        $challenge = app(ChallengePublisher::class)->ensureForDay('2026-12-06');
        $before = $challenge->snapshot;
        $this->assertStringContainsString('Ojo con las trampas', $before['rules_text']);

        $migration->up();
        $this->assertSame($new, GameType::where('code', 'connections')->value('rules_text'));
        $after = $challenge->fresh()->snapshot;
        $this->assertSame($new, $after['rules_text']);
        unset($before['rules_text'], $after['rules_text']);
        $this->assertEquals($before, $after);
    }
}

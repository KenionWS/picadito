<?php

namespace Tests\Feature;

use App\Models\ContentItem;
use App\Models\DailyChallenge;
use App\Models\GameType;
use App\Models\Play;
use App\Models\ScheduleOverride;
use App\Models\ScheduleWeekly;
use Illuminate\Support\Facades\DB;

/** Refrán roto, Dos verdades y un verso y ¿Dónde queda? en el bot, en el admin y en la migración. */
class ThreeGamesFlowTest extends BotTestCase
{
    private const CODES = ['proverb', 'lies', 'where'];

    public function test_each_game_can_be_scheduled_and_won_in_the_bot(): void
    {
        foreach (self::CODES as $i => $code) {
            $day = '2026-12-0'.($i + 1);
            $this->travelToBa("$day 10:00");
            ScheduleOverride::create(['game_day' => $day, 'game_type_id' => GameType::where('code', $code)->value('id')]);
            $i === 0 ? $this->onboardSim() : $this->sim('jugar')->assertJsonPath('intent', 'play_start');

            $challenge = DailyChallenge::whereDate('game_day', $day)->firstOrFail();
            $snapshot = $challenge->snapshot;
            $this->assertSame($code, $snapshot['_meta']['game']);
            $this->sim(match ($code) {
                'proverb' => $snapshot['answer'],
                'lies' => implode(' ', array_column($snapshot['rounds'], 'lie')),
                'where' => $snapshot['country'],
            })->assertJsonPath('intent', 'play_finished');
            $this->assertSame(['won', 100], array_values(Play::where('daily_challenge_id', $challenge->id)->firstOrFail()->only(['status', 'score'])));
        }
    }

    public function test_the_admin_forms_create_content(): void
    {
        $this->actingAs($this->admin, 'admin');
        foreach (self::CODES as $code) {
            $this->get(route('admin.content.create', ['game' => $code]))->assertOk();
            $this->get(route('admin.content', ['game' => $code]))->assertOk();
            $item = ContentItem::whereRelation('gameType', 'code', $code)->firstOrFail();
            $this->get(route('admin.content.edit', $item))->assertOk();
        }

        $this->post(route('admin.content.store'), ['game' => 'where', 'difficulty' => 1, 'payload' => ['country' => 'Japón', 'hint' => '']])->assertSessionHasErrors('hint');
        $this->post(route('admin.content.store'), ['game' => 'where', 'difficulty' => 1, 'payload' => ['country' => 'Perú', 'hint' => 'Otra']])->assertSessionHasErrors('duplicate');
        $this->post(route('admin.content.store'), ['game' => 'where', 'difficulty' => 1, 'payload' => ['country' => 'Japón', 'hint' => 'Son islas.']])->assertSessionHasNoErrors();

        $round = ['facts' => ['a', 'b', 'c'], 'lie' => '2', 'explanation' => 'porque sí'];
        $this->post(route('admin.content.store'), ['game' => 'lies', 'difficulty' => 1, 'payload' => ['rounds' => [$round, $round, ['lie' => ''] + $round]]])->assertSessionHasErrors('rounds.2.lie');
        $this->post(route('admin.content.store'), ['game' => 'lies', 'difficulty' => 1, 'payload' => ['rounds' => [$round, $round, $round]]])->assertSessionHasNoErrors();
        $this->assertSame(2, ContentItem::orderByDesc('id')->first()->payload['rounds'][0]['lie']);
    }

    public function test_the_migration_loads_them_without_touching_the_week(): void
    {
        $ids = GameType::whereIn('code', self::CODES)->pluck('id');
        $week = ScheduleWeekly::pluck('game_type_id', 'weekday')->all();
        $migration = require database_path('migrations/2026_12_30_000001_tres_juegos_nuevos.php');

        $migration->down();
        $this->assertSame([0, 0], [GameType::whereIn('code', self::CODES)->count(), ContentItem::whereIn('game_type_id', $ids)->count()]);
        $migration->up();
        $migration->up(); // de nuevo no duplica
        $this->assertSame(3, GameType::whereIn('code', self::CODES)->count());
        $this->assertSame([5, 5, 5], DB::table('content_items')->join('game_types', 'game_types.id', '=', 'game_type_id')->whereIn('code', self::CODES)
            ->where('status', 'approved')->groupBy('code')->selectRaw('count(*) as n')->pluck('n')->all());
        $this->assertSame($week, ScheduleWeekly::pluck('game_type_id', 'weekday')->all());
    }
}

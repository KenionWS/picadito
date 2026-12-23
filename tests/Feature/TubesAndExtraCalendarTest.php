<?php

namespace Tests\Feature;

use App\Models\ContentItem;
use App\Models\MinesGame;
use App\Models\PhotoGame;
use App\Models\ScheduleWeekly;
use App\Models\TubesGame;
use App\Models\TubesPlay;
use App\Models\User;
use App\Support\Settings;
use App\Telegram\DailyExtra;
use App\Telegram\TelegramBot;
use App\Telegram\TelegramClient;
use App\Telegram\TelegramRanking;
use App\Telegram\TubesBoard;
use Illuminate\Support\Sleep;
use Tests\Support\FakeTelegramClient;

/** Tubos de colores y el calendario de los juegos de Telegram. Hoy es lunes 30/11/2026. */
class TubesAndExtraCalendarTest extends BotTestCase
{
    private FakeTelegramClient $tg;

    private int $updateId = 0;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
        config(['telegram.token' => '123:X']);
        $this->tg = new FakeTelegramClient;
        $this->app->instance(TelegramClient::class, $this->tg);
        app(Settings::class)->set('telegram_bot_username', 'bocho_test_bot');
        $this->user = $this->player('Ana', ['wa_id' => null, 'telegram_id' => '800']);
    }

    private function tgSend(string $text, bool $button = false): void
    {
        $from = ['id' => 800, 'first_name' => 'Ana'];
        $message = ['message_id' => 1, 'chat' => ['id' => 800, 'type' => 'private'], 'from' => $from, 'text' => $text];
        $this->postJson('/webhook/telegram', ['update_id' => ++$this->updateId] + ($button
            ? ['callback_query' => ['id' => 'c', 'from' => $from, 'data' => $text, 'message' => $message]]
            : ['message' => $message]), ['X-Telegram-Bot-Api-Secret-Token' => TelegramBot::webhookSecret()])->assertOk();
    }

    /** Falta un solo paso: las dos rojas del tubo 2 sobre las dos del 1. */
    private function game(): TubesGame
    {
        return TubesGame::create(['game_day' => '2026-11-30', 'start' => ['aa', 'aa', 'bbbb', 'cccc', 'dddd', 'eeee', ''], 'min_moves' => 1]);
    }

    private function tube(TubesGame $game, int|string $tube): void
    {
        $this->tgSend("TUBO {$game->id} $tube", true);
    }

    /** @return array<string,string> día => código */
    private function plan(int $days): array
    {
        return array_column(app(DailyExtra::class)->upcoming($days), 'code', 'day');
    }

    public function test_boards_have_all_the_balls_and_a_real_minimum(): void
    {
        $this->assertSame(['ab', 'ccbb'], array_slice(TubesBoard::move(['abb', 'ccb'], 0, 1), 0, 2)); // pasa las que entran
        $this->assertNull(TubesBoard::move(['ab', 'cc'], 0, 1));
        $this->assertNull(TubesBoard::move(['a', 'bbba'], 0, 1));
        $this->assertSame(3, TubesBoard::minMoves(['aabb', 'bbaa', '', '']));
        $this->assertNull(TubesBoard::minMoves(['abab', 'baba'])); // sin lugar no se puede mover nada
        foreach (range(1, 8) as $i) {
            [$tubes, $min] = TubesBoard::generate();
            $this->assertCount(7, $tubes);
            $this->assertSame(array_fill_keys(range(97, 101), 4), count_chars(implode('', $tubes), 1));
            $this->assertGreaterThanOrEqual(11, $min);
        }
    }

    public function test_perfect_game(): void
    {
        $game = $this->game();
        $this->tgSend('/extra');
        $board = $this->tg->last();
        $this->assertStringContainsString('Se puede en 1 movimientos', $board['text']);
        $this->assertSame(['▫️', '▫️', '🔵', '🟢', '🟡', '🟣', '▫️'], array_column($board['reply_markup']['inline_keyboard'][0], 'text'));
        $this->assertSame(['1', '2', '✅', '✅', '✅', '✅', '7'], array_column($board['reply_markup']['inline_keyboard'][4], 'text'));

        $this->tube($game, 1);
        $this->assertSame('👆', $this->tg->last()['reply_markup']['inline_keyboard'][4][1]['text']);
        $this->tube($game, 0);
        $play = TubesPlay::sole();
        $this->assertSame(['won', 100, 1], [$play->status, $play->score, $play->moves]);
        $this->assertStringContainsString('Perfecto', $this->tg->last()['text']);
        $this->assertSame(100, app(TelegramRanking::class)->day('2026-11-30')->sole()->points);
        $this->tgSend('tubos');
        $this->assertStringContainsString('Ya jugaste', $this->tg->last()['text']);
    }

    public function test_undo_gives_the_balls_back_but_the_move_counts(): void
    {
        $game = $this->game();
        $this->tgSend('tubos de colores');
        $this->tube($game, 1);
        $this->tube($game, 1); // lo suelta
        $this->assertNull(TubesPlay::sole()->picked);
        $this->tube($game, 1);
        $this->tube($game, 2); // ahí no entran: queda elegido ese
        $this->assertSame([2, 0], [TubesPlay::sole()->picked, TubesPlay::sole()->moves]);
        $this->tube($game, 6); // un tubo completo, al vacío
        $this->assertSame('bbbb', TubesPlay::sole()->tubes[6]);
        $this->tube($game, 'DESHACER');
        $this->assertSame([$game->start, 1], [TubesPlay::sole()->tubes, TubesPlay::sole()->moves]);
        $this->tube($game, 'DESHACER'); // no hay más para deshacer
        $this->tube($game, 0);
        $this->tube($game, 6);
        $this->tube($game, 'REINICIAR');
        $this->tube($game, 1);
        $this->tube($game, 0);
        $this->assertSame([3, 94], [TubesPlay::sole()->moves, TubesPlay::sole()->score]);
    }

    public function test_calendar_priority_is_date_then_week_then_turns(): void
    {
        $this->assertSame(['mines', 'lights', 'tubes', 'common', 'liar', 'path', 'mines'], array_values($this->plan(7)));
        $this->actingAs($this->admin, 'admin')->get('/admin/calendario')->assertOk()->assertSee('Tubos de colores');

        $this->post('/admin/calendario/semana', ['extras' => [1 => '', 3 => 'mines', 5 => 'photo']])->assertSessionHasNoErrors();
        $this->post('/admin/calendario/telegram/dia', ['game_day' => '2026-12-01', 'game' => 'tubes'])->assertSessionHasNoErrors();
        $this->assertSame(['2026-11-30' => 'mines', '2026-12-01' => 'tubes', '2026-12-02' => 'mines', '2026-12-03' => 'lights', '2026-12-04' => 'common'], $this->plan(5));
        $this->assertNotNull(app(DailyExtra::class)->upcoming(5)[4]['problem']); // tocaba foto y no hay

        $this->travelToBa('2026-12-01 12:00');
        $this->tgSend('/extra');
        $this->assertSame(1, TubesGame::count());
        $this->delete('/admin/calendario/telegram/dia/2026-12-01')->assertSessionHasErrors('game'); // ya lo empezó

        $this->post('/admin/calendario/telegram/dia', ['game_day' => '2026-11-30', 'game' => 'mines'])->assertSessionHasErrors('game_day');
        $this->post('/admin/calendario/telegram/dia', ['game_day' => '2026-12-09', 'game' => 'ajedrez'])->assertSessionHasErrors('game');
        $this->get('/admin/calendario?desde=2026-11-02')->assertOk()->assertSee('No entró nadie');
    }

    public function test_chosen_photo_waits_for_its_day(): void
    {
        [$first, $second] = array_map(fn ($name) => PhotoGame::create(['image' => "$name.jpg", 'questions' => [['text' => "Foto $name", 'answer' => 'Rojo']]]), ['uno', 'dos']);
        $this->actingAs($this->admin, 'admin');
        $this->post('/admin/calendario/telegram/dia', ['game_day' => '2026-12-02', 'game' => 'photo', 'item_id' => $first->id])->assertSessionHasNoErrors();
        $this->post('/admin/calendario/telegram/dia', ['game_day' => '2026-12-03', 'game' => 'photo', 'item_id' => $first->id])->assertSessionHasErrors('game');
        $plan = app(DailyExtra::class)->upcoming(3);
        $this->assertSame([$second->id, null, $first->id], array_map(fn ($d) => $d['item']?->id, $plan));

        $this->tgSend('/extra');
        $this->assertSame('2026-11-30', $second->refresh()->game_day->toDateString());
        $this->travelToBa('2026-12-02 12:00');
        $this->tgSend('/extra');
        $this->assertSame('2026-12-02', $first->refresh()->game_day->toDateString());
    }

    public function test_today_can_change_until_someone_starts(): void
    {
        $this->actingAs($this->admin, 'admin');
        app(DailyExtra::class)->today();
        $this->assertSame(1, MinesGame::count());
        $this->post('/admin/calendario/telegram/dia', ['game_day' => '2026-11-30', 'game' => 'tubes'])->assertSessionHasNoErrors();
        $this->assertSame(0, MinesGame::count());
        $this->tgSend('/extra');
        $this->assertStringContainsString('Tubos de colores', $this->tg->last()['text']);
        $this->post('/admin/calendario/telegram/dia', ['game_day' => '2026-11-30', 'game' => 'lights'])->assertSessionHasErrors('game');
    }

    public function test_one_calendar_has_the_daily_game_and_the_extra(): void
    {
        $this->actingAs($this->admin, 'admin');
        $this->get('/admin/calendario/telegram')->assertRedirect('/admin/calendario');
        $this->get('/admin/calendario')->assertOk()->assertSee('id="d-2026-12-01"', false)
            ->assertSeeInOrder(['id="d-2026-12-01"', 'Ordená', 'Apagá las luces', 'id="d-2026-12-02"', 'Código oculto', 'Tubos de colores'], false);

        // Un solo botón guarda las dos semanas tipo.
        $weekly = ScheduleWeekly::pluck('game_type_id', 'weekday')->all();
        $this->post('/admin/calendario/semana', ['weekly' => [2 => $weekly[3]] + $weekly, 'extras' => [2 => 'tubes']])->assertSessionHasNoErrors();
        $this->assertSame($weekly[3], ScheduleWeekly::find(2)->game_type_id);
        $this->assertSame('tubes', $this->plan(2)['2026-12-01']);
        $this->post('/admin/calendario/semana', ['extras' => [2 => 'ajedrez']])->assertSessionHasErrors('extras.2');
        $this->post('/admin/calendario/semana', [])->assertSessionHasErrors('weekly');
    }

    public function test_choosing_shows_what_each_game_is_about(): void
    {
        $this->actingAs($this->admin, 'admin');
        $emoji = ContentItem::whereRelation('gameType', 'code', 'emoji')->orderBy('id')->first();
        $this->post('/admin/calendario/dia', ['game_day' => '2026-12-04', 'game_type_id' => $emoji->game_type_id, 'content_item_id' => $emoji->id])->assertSessionHasNoErrors();

        $this->get('/admin/calendario')->assertOk()
            ->assertSee('Adiviná la película o canción escrita con emojis')
            ->assertSee('Cada toque cambia esa luz y las de al lado')
            ->assertSee('elegido para el 04/12')->assertSee('saldría solo el')->assertSee('No hay en la fila')
            ->assertSee('aria-label="WhatsApp"', false)->assertSee('aria-label="Telegram"', false);

        foreach (ContentItem::with('gameType')->get()->unique('game_type_id') as $item) {
            $this->get(route('admin.calendar.content', $item))->assertOk()->assertSee('wa-bubble', false);
        }
        $this->get(route('admin.calendar.content', $emoji))->assertSee($emoji->payload['answer']);
        auth('admin')->logout();
        $this->get(route('admin.calendar.content', $emoji))->assertRedirect(route('admin.login'));
    }
}

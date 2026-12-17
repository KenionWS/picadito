<?php

namespace Tests\Feature;

use App\Models\PathGame;
use App\Models\PathPlay;
use App\Models\User;
use App\Support\Settings;
use App\Telegram\DailyExtra;
use App\Telegram\PathBoard;
use App\Telegram\TelegramBot;
use App\Telegram\TelegramClient;
use App\Telegram\TelegramRanking;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Tests\Support\FakeTelegramClient;

/** El caminito: extra de Telegram. */
class LittlePathTest extends BotTestCase
{
    /** Yendo y viniendo por las filas. */
    private const NUMBERS = [0, 4, 9, 14, 24];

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

    private function game(): PathGame
    {
        return PathGame::create(['game_day' => '2026-11-30', 'numbers' => self::NUMBERS]);
    }

    private function cells(PathGame $game, int|string ...$cells): void
    {
        foreach ($cells as $cell) {
            $this->tgSend("PASO {$game->id} $cell", true);
        }
    }

    /** @return string[] lo que dice cada botón, fila por fila */
    private function board(): array
    {
        return array_map(fn ($row) => implode(' ', array_column($row, 'text')), $this->tg->last()['reply_markup']['inline_keyboard']);
    }

    public function test_generated_boards_have_exactly_one_solution(): void
    {
        $this->assertSame(0, PathBoard::solutions([1, 24])); // desde una casilla "negra" no se puede llenar
        $this->assertSame(2, PathBoard::solutions([0, 24]));
        $started = microtime(true);
        foreach (range(1, 15) as $i) {
            $numbers = PathBoard::generate();
            $this->assertSame(1, PathBoard::solutions($numbers), json_encode($numbers));
            $this->assertCount(count($numbers), array_unique($numbers));
            $this->assertGreaterThanOrEqual(5, count($numbers));
            $this->assertLessThanOrEqual(7, count($numbers));
        }
        $this->assertLessThan(15, microtime(true) - $started);
    }

    public function test_perfect_game_moving_in_straight_lines(): void
    {
        $game = $this->game();
        $this->tgSend('/extra');
        $this->assertStringContainsString('del 1 al 5', $this->tg->last()['text']);
        $this->assertSame(['🟢1 · · · 2️⃣', '· · · · 3️⃣', '· · · · 4️⃣', '· · · · ·', '· · · · 5️⃣', '🔄 Volver a empezar'], $this->board());

        $this->cells($game, 4, 9, 5, 10);
        $this->assertSame('editMessageText', $this->tg->last()['method']);
        $this->assertStringContainsString('Vas hacia el 4', $this->tg->last()['text']);
        $this->assertSame(['❶ ━ ━ ━ ❷', '┏ ━ ━ ━ ❸', '🟢 · · · 4️⃣', '· · · · ·'], array_slice($this->board(), 0, 4));

        $this->cells($game, 14, 19, 15, 20, 24);
        $play = PathPlay::sole();
        $this->assertSame(['won', 100, 0, 25], [$play->status, $play->score, $play->backs, count($play->path)]);
        $this->assertStringContainsString('Perfecto', $this->tg->last()['text']);
        $this->assertSame(100, app(TelegramRanking::class)->day('2026-11-30')->sole()->points);

        $calls = count($this->tg->calls);
        $this->cells($game, 0);
        $this->assertCount($calls, $this->tg->calls);
        $this->tgSend('el caminito');
        $this->assertStringContainsString('Ya jugaste', $this->tg->last()['text']);
    }

    public function test_impossible_taps_explain_why_and_are_free(): void
    {
        $game = $this->game();
        $this->tgSend('caminito');
        $this->cells($game, 6); // en diagonal
        $this->assertStringContainsString('línea recta', $this->tg->last()['text']);
        $this->cells($game, 1, 11, 14); // llega al 4 sin pasar por el 2
        $this->assertStringContainsString('primero va el 2', $this->tg->last()['text']);
        $this->cells($game, 13, 3, 1); // el 1 ya está en el camino: vuelve
        $this->assertSame([[0, 1], 1], [PathPlay::sole()->path, PathPlay::sole()->backs]);
        $this->cells($game, 3, 8, 6); // da la vuelta
        $this->cells($game, 11, 12, 2); // para subir al 2 tendría que cruzar su camino... y el 2 ya es parte: vuelve
        $this->assertSame([[0, 1, 2], 2], [PathPlay::sole()->path, PathPlay::sole()->backs]);
        $this->cells($game, 99);
        $this->assertSame(2, PathPlay::sole()->backs);
    }

    public function test_reaching_the_end_too_early_warns_and_going_back_costs_points(): void
    {
        $game = $this->game();
        $this->tgSend('caminito');
        $this->cells($game, 4, 24);
        $this->assertStringContainsString('quedan casillas vacías', $this->tg->last()['text']);
        $this->cells($game, 23); // del último número no se sigue
        $this->assertSame(24, last(PathPlay::sole()->path));
        $this->cells($game, 'REINICIAR', 'REINICIAR'); // la segunda no cambia nada
        $this->assertSame([[0], 1], [PathPlay::sole()->path, PathPlay::sole()->backs]);
        $this->cells($game, 4, 9, 5, 10, 14, 19, 15, 20, 24);
        $this->assertSame(95, PathPlay::sole()->score);
        $this->assertStringContainsString('Vueltas atrás: 1', $this->tg->last()['text']);
    }

    public function test_score_has_a_floor_and_taps_are_not_spam(): void
    {
        $game = $this->game();
        $this->tgSend('caminito');
        foreach (range(1, 15) as $i) {
            $this->cells($game, 4, 0);
        }
        $this->cells($game, 4, 9, 5, 10, 14, 19, 15, 20, 24);
        $this->assertSame([15, 40], [PathPlay::sole()->backs, PathPlay::sole()->score]);
    }

    public function test_it_is_in_the_rotation_the_calendar_and_the_admin(): void
    {
        $this->actingAs($this->admin, 'admin');
        $this->post('/admin/calendario/telegram/dia', ['game_day' => '2026-11-30', 'game' => 'path'])->assertSessionHasNoErrors();
        $this->assertSame('path', app(DailyExtra::class)->code());
        $this->tgSend('/extra');
        $this->assertSame(1, PathBoard::solutions(PathGame::sole()->numbers));
        $this->get('/admin/fotos')->assertOk()->assertSee('Hoy toca: 👣 El caminito', false);
        $this->get('/admin/calendario/telegram')->assertOk()->assertSee('El caminito');
        $this->get('/admin/textos')->assertOk()->assertSee('path_board');
        $this->cells(PathGame::sole(), 3);
        $this->assertSame('👣 D1', DB::table('messages')->where('type', 'button_reply')->value('body'));
    }
}

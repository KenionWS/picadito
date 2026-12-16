<?php

namespace Tests\Feature;

use App\Models\MinesGame;
use App\Models\MinesPlay;
use App\Models\PhotoGame;
use App\Models\User;
use App\Support\Settings;
use App\Telegram\MinesBoard;
use App\Telegram\TelegramBot;
use App\Telegram\TelegramClient;
use App\Telegram\TelegramException;
use App\Telegram\TelegramRanking;
use Illuminate\Support\Sleep;
use Tests\Support\FakeTelegramClient;

/** Buscaminas: el extra de Telegram que se arma solo. */
class MinesweeperTest extends BotTestCase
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
        app(Settings::class)->set('whatsapp_new_players', true); // estos jugadores de prueba no tienen partidas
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

    private function cell(MinesGame $game, int|string $cell): void
    {
        $this->tgSend("MINA {$game->id} $cell", true);
    }

    private function label(int $cell): string
    {
        $edit = last(array_filter($this->tg->calls, fn ($c) => count($c['reply_markup']['inline_keyboard'][0] ?? []) === 6));

        return $edit['reply_markup']['inline_keyboard'][intdiv($cell, 6)][$cell % 6]['text'];
    }

    public function test_boards_have_a_free_start_and_never_need_guessing(): void
    {
        foreach (range(1, 40) as $i) {
            $board = MinesBoard::generate();
            $this->assertCount(6, array_unique($board->mines));
            $this->assertSame([], array_intersect($board->mines, $board->startOpen()));
            $this->assertTrue($board->solvable());
        }
        // En la esquina, la mina puede estar en A1 o en B1 y ningún número lo aclara.
        $this->assertFalse((new MinesBoard([0, 2, 4, 5, 8, 11], 35))->solvable());
    }

    public function test_win_updates_the_same_message_and_scores_in_the_telegram_ranking(): void
    {
        $this->tgSend('/extra');
        $game = MinesGame::sole();
        $board = $game->board();
        $first = $this->tg->last();
        $this->assertSame('sendMessage', $first['method']);
        $this->assertCount(7, $first['reply_markup']['inline_keyboard']);
        $boardId = count($this->tg->calls);

        // Marcar: la bandera protege la casilla hasta que se saca.
        $mine = $board->mines[0];
        $this->cell($game, 'MODO');
        $this->cell($game, $mine);
        $this->assertSame('🚩', $this->label($mine));
        $this->assertStringContainsString('1 de 6', $this->tg->last()['text']);
        $this->cell($game, 'MODO');
        $this->cell($game, $mine);
        $this->assertSame('playing', MinesPlay::sole()->status);

        // Más de 20 toques en un minuto no es spam.
        foreach (array_diff(range(0, 35), $board->mines) as $cell) {
            $this->cell($game, $cell);
        }
        $play = MinesPlay::sole();
        $this->assertSame(['won', 100], [$play->status, $play->score]);
        $this->assertSame('💣', $this->label($mine));
        $edits = array_filter($this->tg->calls, fn ($c) => $c['method'] === 'editMessageText');
        $this->assertSame([$boardId], array_values(array_unique(array_column($edits, 'message_id'))));
        $this->assertStringContainsString('🥇 Ana · 100 👈', $this->tg->last()['text']);
        $this->assertSame(100, app(TelegramRanking::class)->day('2026-11-30')->sole()->points);

        // Terminado: ni se vuelve a jugar ni suma al juego del día.
        $calls = count($this->tg->calls);
        $this->cell($game, $mine);
        $this->assertCount($calls, $this->tg->calls);
        $this->tgSend('buscaminas');
        $this->assertStringContainsString('Ya jugaste', $this->tg->last()['text']);
        $this->assertSame(0, $this->user->plays()->count());
    }

    public function test_hitting_a_mine_ends_the_game_with_partial_score(): void
    {
        $game = MinesGame::create(['game_day' => '2026-11-30', 'mines' => [0, 6, 12, 18, 24, 3], 'start' => 35]);
        $this->tgSend('/buscaminas');
        $this->cell($game, 1);
        $opened = count(MinesPlay::sole()->opened) - count($game->board()->startOpen());
        $this->assertSame(1, $opened);
        $this->cell($game, 0);
        $expected = intdiv(60, 30 - count($game->board()->startOpen()));
        $this->assertSame(['lost', $expected], [MinesPlay::sole()->status, MinesPlay::sole()->score]);
        $this->assertSame('💥', $this->label(0));
        $this->assertStringContainsString('Era una mina', $this->tg->last()['text']);
    }

    public function test_reopening_moves_the_board_down_and_telegram_errors_do_not_lose_the_game(): void
    {
        $this->tgSend('/buscaminas');
        $game = MinesGame::sole();
        $old = MinesPlay::sole()->board_message_id;

        $this->tg->fail = new TelegramException('Telegram respondió 429', ['code' => 429, 'description' => 'Too Many Requests']);
        $this->cell($game, 'MODO');
        $this->assertTrue(MinesPlay::sole()->flag_mode);
        $this->tg->fail = null;

        $this->tgSend('/buscaminas');
        $this->assertSame(['deleteMessage', $old], [$this->tg->last()['method'], $this->tg->last()['message_id']]);
        $this->assertNotSame($old, MinesPlay::sole()->board_message_id);
        $this->assertSame(1, MinesPlay::count());
    }

    public function test_admin_sees_it_announces_it_and_can_swap_it_for_a_photo_until_someone_starts(): void
    {
        $this->actingAs($this->admin, 'admin');
        $this->get('/admin/fotos')->assertOk()->assertSee('Hoy toca: 💣 Buscaminas', false)->assertSee('1 por avisar');
        $this->assertSame(0, MinesGame::count()); // mirar la pantalla no lo fija

        $this->post('/admin/fotos/aviso')->assertSessionHasNoErrors();
        $this->assertSame('BUSCAMINAS', $this->tg->last()['reply_markup']['inline_keyboard'][0][0]['callback_data']);
        $this->get('/admin/fotos')->assertSee('1 avisados hoy · 0 por avisar');

        $photo = PhotoGame::create(['image' => 'a.jpg', 'questions' => [['text' => '¿?', 'options' => ['A', 'B'], 'answer' => 0]]]);
        $this->post("/admin/fotos/{$photo->id}/hoy")->assertSessionHasNoErrors();
        $this->assertSame(0, MinesGame::count());
        $this->tap_old_button_offers_todays_game();

        $photo->update(['game_day' => null]);
        MinesGame::create(['game_day' => '2026-11-30', 'mines' => [0, 1, 2, 3, 4, 5], 'start' => 35]);
        $this->tgSend('/buscaminas');
        $this->post("/admin/fotos/{$photo->id}/hoy")->assertSessionHasErrors('reuse');
        $this->get("/admin/conversaciones/{$this->user->id}")->assertOk();
    }

    private function tap_old_button_offers_todays_game(): void
    {
        $this->tgSend('BUSCAMINAS', true);
        $this->assertStringContainsString('Hoy no toca Buscaminas', $this->tg->last()['text']);
        $this->assertSame('FOTO', $this->tg->last()['reply_markup']['inline_keyboard'][0][0]['callback_data']);
    }

    public function test_whatsapp_gets_the_telegram_link(): void
    {
        $wa = $this->player('Beto');
        $this->say($wa->wa_id, 'buscaminas');
        $this->assertStringContainsString('start=e-', last($this->wa->bodies($wa->wa_id)));
    }
}

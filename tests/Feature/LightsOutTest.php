<?php

namespace Tests\Feature;

use App\Models\LightsGame;
use App\Models\LightsPlay;
use App\Models\PhotoGame;
use App\Models\User;
use App\Support\Settings;
use App\Telegram\LightsBoard;
use App\Telegram\TelegramBot;
use App\Telegram\TelegramClient;
use App\Telegram\TelegramRanking;
use Illuminate\Support\Sleep;
use Tests\Support\FakeTelegramClient;

/** Apagá las luces: extra de Telegram. */
class LightsOutTest extends BotTestCase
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

    /** Esquinas de arriba a la izquierda y de abajo a la derecha: se apagan tocando esas dos. */
    private function game(): LightsGame
    {
        return LightsGame::create(['game_day' => '2026-11-30', 'start' => LightsBoard::tap(LightsBoard::tap(0, 0), 15), 'min_taps' => 2]);
    }

    private function cell(LightsGame $game, int|string $cell): void
    {
        $this->tgSend("LUZ {$game->id} $cell", true);
    }

    public function test_boards_can_always_be_solved_in_the_announced_taps(): void
    {
        $this->assertSame([0, 1, 4], array_values(array_filter(range(0, 15), fn ($c) => LightsBoard::isOn(LightsBoard::tap(0, 0), $c))));
        $this->assertSame([1, 4, 5, 6, 9], array_values(array_filter(range(0, 15), fn ($c) => LightsBoard::isOn(LightsBoard::tap(0, 5), $c))));
        $this->assertNull(LightsBoard::minTaps(1)); // una sola luz en la esquina no se puede apagar
        foreach (range(1, 8) as $i) {
            [$lights, $min] = LightsBoard::generate();
            $this->assertContains($min, [4, 5]);
            $this->assertNotSame(0, $lights);
        }
    }

    public function test_perfect_game_updates_the_message_and_scores_100(): void
    {
        $game = $this->game();
        $this->tgSend('/extra');
        $board = $this->tg->last();
        $this->assertStringContainsString('Se puede en 2 toques', $board['text']);
        $this->assertCount(5, $board['reply_markup']['inline_keyboard']);
        $this->assertSame(['💡', '💡', '⚫', '⚫'], array_column($board['reply_markup']['inline_keyboard'][0], 'text'));

        $this->cell($game, 0);
        $edit = $this->tg->last();
        $this->assertSame('editMessageText', $edit['method']);
        $this->assertStringContainsString('Llevás: 1', $edit['text']);
        $this->assertSame(['⚫', '⚫', '⚫', '⚫'], array_column($edit['reply_markup']['inline_keyboard'][0], 'text'));

        $this->cell($game, 15);
        $play = LightsPlay::sole();
        $this->assertSame(['won', 100, 2], [$play->status, $play->score, $play->taps]);
        $this->assertStringContainsString('Perfecto', $this->tg->last()['text']);
        $this->assertStringContainsString('🥇 Ana · 100 👈', $this->tg->last()['text']);
        $this->assertSame(100, app(TelegramRanking::class)->day('2026-11-30')->sole()->points);

        $calls = count($this->tg->calls);
        $this->cell($game, 3);
        $this->assertCount($calls, $this->tg->calls);
        $this->tgSend('apagá las luces');
        $this->assertStringContainsString('Ya jugaste', $this->tg->last()['text']);
    }

    public function test_direct_link_opens_todays_game(): void
    {
        $this->game();
        $this->actingAs($this->admin, 'admin')->get('/admin/fotos')->assertSee('https://t.me/bocho_test_bot?start=extra');
        $this->tgSend('/jugar'); // ni en medio de otra partida cuenta como jugada
        $this->tgSend('/start extra');
        $this->assertStringContainsString('Se puede en 2 toques', $this->tg->last()['text']);
    }

    public function test_direct_link_lets_new_people_choose_a_name_first(): void
    {
        $this->game();
        $this->user->delete();
        $this->tgSend('/start extra');
        $this->tgSend('ARRANCO', true);
        $this->tgSend('/start extra'); // lo tocó de nuevo: no es su nombre
        $this->tgSend('ARRANCO', true);
        $this->tgSend('Nico');
        $this->assertSame('Nico', User::sole()->alias);
        $this->assertSame(['LUCES', 'JUGAR'], array_map(fn ($row) => $row[0]['callback_data'], $this->tg->last()['reply_markup']['inline_keyboard']));
        $this->tgSend('LUCES', true);
        $this->assertStringContainsString('Se puede en 2 toques', $this->tg->last()['text']);
    }

    public function test_extra_taps_cost_points_and_restarting_keeps_them(): void
    {
        $game = $this->game();
        $this->tgSend('luces');
        $this->cell($game, 5);
        $this->cell($game, 'REINICIAR');
        $this->assertSame([$game->start, 1], [LightsPlay::sole()->lights, LightsPlay::sole()->taps]);
        $this->cell($game, 0);
        $this->cell($game, 15);
        $this->assertSame(95, LightsPlay::sole()->score);
        $this->assertStringContainsString('en 3 toques! Se podía en 2', $this->tg->last()['text']);
    }

    public function test_many_taps_are_not_spam_and_never_score_below_the_minimum(): void
    {
        $game = $this->game();
        $this->tgSend('luces');
        foreach (range(1, 40) as $i) {
            $this->cell($game, 5);
        }
        $this->cell($game, 0);
        $this->cell($game, 15);
        $this->assertSame([42, 20], [LightsPlay::sole()->taps, LightsPlay::sole()->score]);
    }

    public function test_admin_shows_it_and_can_swap_it_for_a_photo_until_someone_starts(): void
    {
        $this->actingAs($this->admin, 'admin');
        $game = $this->game();
        $this->get('/admin/fotos')->assertOk()->assertSee('Hoy toca: 💡 Apagá las luces', false);
        $this->post('/admin/fotos/aviso')->assertSessionHasNoErrors();
        $this->assertSame('LUCES', $this->tg->last()['reply_markup']['inline_keyboard'][0][0]['callback_data']);

        $photo = PhotoGame::create(['image' => 'a.jpg', 'questions' => [['text' => '¿?', 'options' => ['A', 'B'], 'answer' => 0]]]);
        $this->tap_board($game);
        $this->post("/admin/fotos/{$photo->id}/hoy")->assertSessionHasErrors('reuse');
        LightsPlay::query()->delete();
        $this->post("/admin/fotos/{$photo->id}/hoy")->assertSessionHasNoErrors();
        $this->assertSame(0, LightsGame::count());
        $this->tgSend('luces');
        $this->assertStringContainsString('Hoy no toca', $this->tg->last()['text']);
    }

    private function tap_board(LightsGame $game): void
    {
        $this->tgSend('LUCES', true);
        $this->cell($game, 0);
        $this->assertSame(1, LightsPlay::sole()->taps);
        $this->get("/admin/conversaciones/{$this->user->id}")->assertOk();
    }
}

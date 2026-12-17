<?php

namespace Tests\Feature;

use App\Bot\CommandRouter;
use App\Http\Controllers\Admin\PuzzleController;
use App\Models\CommonGame;
use App\Models\LiarGame;
use App\Models\PuzzlePlay;
use App\Models\User;
use App\Models\ZoomGame;
use App\Support\Settings;
use App\Telegram\CloseUp;
use App\Telegram\CommonWord;
use App\Telegram\LiarCases;
use App\Telegram\LooseAnswer;
use App\Telegram\PhotoFlash;
use App\Telegram\TelegramBot;
use App\Telegram\TelegramClient;
use App\Telegram\TelegramLinker;
use App\Telegram\TelegramRanking;
use App\Telegram\WhoLies;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Tests\Support\FakeTelegramClient;

/** Palabra en común, ¿Quién miente? y Foto de cerca. Hoy es lunes 30/11/2026. */
class PuzzlesTest extends BotTestCase
{
    private FakeTelegramClient $tg;

    private int $updateId = 0;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
        Storage::fake('local');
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

    /** Toca el botón número $i del último mensaje. */
    private function tapLast(int $i = 0): void
    {
        $this->tgSend($this->tg->last()['reply_markup']['inline_keyboard'][$i][0]['callback_data'], true);
    }

    private function points(): int
    {
        return app(TelegramRanking::class)->day('2026-11-30')->sole()->points;
    }

    private function common(): CommonGame
    {
        $game = CommonGame::orderBy('id')->first();
        $game->update(['game_day' => '2026-11-30']);

        return $game;
    }

    private function zoom(): ZoomGame
    {
        return ZoomGame::create(['game_day' => '2026-11-30', 'payload' => ['answer' => 'Frutilla', 'aliases' => ['Fresa'], 'question' => '¿Qué es?',
            'image' => str_repeat('z', 40).'.jpg', 'x' => .5, 'y' => .5, 'crops' => array_map(fn ($i) => str_repeat((string) $i, 40).'.jpg', range(0, 4))]]);
    }

    public function test_loaded_common_words_are_playable(): void
    {
        $router = app(CommandRouter::class);
        $answers = [];
        $this->assertSame(9, CommonGame::count());
        foreach (CommonGame::all() as $game) {
            $this->assertCount(CommonWord::ROUNDS, $game->payload['rounds']);
            foreach ($game->payload['rounds'] as $round) {
                $answers[] = $round['answer'];
                $this->assertCount(3, $round['words']);
                foreach ([$round['answer'], ...$round['aliases']] as $word) {
                    $this->assertFalse($router->isExact($word) || PhotoFlash::matches($word), "$word es un comando");
                    $this->assertTrue(LooseAnswer::matches(mb_strtolower($word), [$round['answer'], ...$round['aliases']]));
                    $this->assertNotContains(mb_strtolower($word), array_map('mb_strtolower', $round['words']));
                }
            }
        }
        $this->assertSame($answers, array_unique($answers));
    }

    public function test_common_word_game(): void
    {
        $game = $this->common();
        $rounds = $game->payload['rounds'];
        $this->tgSend('/extra');
        $this->assertStringContainsString('LUNA · ABEJA · POTE', $this->tg->last()['text']);

        $this->tgSend('la miel');
        $this->assertStringContainsString('+20', $this->tg->last()['text']);
        $this->tapLast(); // pista
        $this->assertStringContainsString('Empieza con <b>M</b> y tiene 7 letras', $this->tg->last()['text']);
        $this->tgSend('manzanas');
        $this->assertStringContainsString('+10', $this->tg->last()['text']);
        $this->tgSend('cualquiera');
        $this->assertStringContainsString('Te doy una pista', $this->tg->last()['text']);
        $this->tgSend('otra');
        $this->assertStringContainsString('Era <b>CUELLO</b>', $this->tg->last()['text']);
        $calls = count($this->tg->calls);
        $this->tgSend("COMUN {$game->id} 0", true); // la pista de una ronda que ya pasó
        $this->assertNotContains('sendMessage', array_column(array_slice($this->tg->calls, $calls), 'method'));

        // Se va a otra cosa y vuelve: sigue en la misma ronda.
        $this->tgSend('racha');
        $this->assertStringContainsString('Racha', $this->tg->last()['text']);
        $this->tgSend('/extra');
        $this->assertStringContainsString('4/5', $this->tg->last()['text']);
        $this->tgSend('pista');
        $this->tgSend($rounds[3]['answer']);
        $this->tgSend($rounds[4]['answer']);

        $play = PuzzlePlay::sole();
        $this->assertSame(['won', 60, [20, 10, 0, 10, 20]], [$play->status, $play->score, $play->state['points']]);
        $this->assertStringContainsString('4 de 5', implode('', $this->tg->texts()));
        $this->assertSame(60, $this->points());
        $this->assertSame('idle', $this->user->session->fresh()->state);
        $this->tgSend('palabra en común');
        $this->assertStringContainsString('Ya jugaste', $this->tg->last()['text']);
    }

    public function test_yesterdays_question_does_not_catch_todays_messages(): void
    {
        $this->common();
        $this->tgSend('/extra');
        $this->travelToBa('2026-12-01 12:00');
        $this->tgSend('miel');
        $this->assertSame([], PuzzlePlay::sole()->state['points']);
        $this->assertStringContainsString('No te entendí', $this->tg->last()['text']);
    }

    public function test_liar_cases_have_exactly_one_solution(): void
    {
        // Ana: fue Beto. Beto: fue Caro. Caro: yo no fui. Miente uno.
        $this->assertSame([[1, [1]]], LiarCases::solve([['was', 1], ['was', 2], ['no']], 1));
        // "Yo no fui" de Beto en vez de "Fue Caro" deja dos posibles.
        $this->assertCount(2, LiarCases::solve([['was', 1], ['no'], ['no']], 1));

        for ($i = 0; $i < 60; $i++) {
            $cases = LiarCases::generate();
            $this->assertSame([3, 4, 4], array_map(fn ($case) => count($case['names']), $cases));
            $this->assertCount(11, array_unique(array_merge(...array_column($cases, 'names'))));
            $this->assertCount(3, array_unique(array_column($cases, 'story')));
            foreach ($cases as $case) {
                $solutions = LiarCases::solve($case['says'], $case['liars']);
                $this->assertCount(1, $solutions);
                $this->assertSame($case['guilty'], $solutions[0][0]);
                $lying = array_filter(array_keys($case['names']), fn ($person) => ! LiarCases::isTrue($case, $person));
                $this->assertCount($case['liars'], $lying);
            }
        }
    }

    public function test_who_lies_game(): void
    {
        $game = LiarGame::create(['game_day' => '2026-11-30', 'payload' => ['cases' => LiarCases::generate()]]);
        $cases = $game->payload['cases'];
        $this->tgSend('¿Quién miente?');
        $first = $this->tg->last();
        $this->assertStringContainsString($cases[0]['story'], $first['text']);
        $this->assertSame($cases[0]['names'], array_map(fn ($row) => $row[0]['text'], $first['reply_markup']['inline_keyboard']));

        $this->tapLast($cases[0]['guilty']);
        $this->tgSend($first['reply_markup']['inline_keyboard'][0][0]['callback_data'], true); // un caso ya contestado
        $this->assertCount(1, PuzzlePlay::sole()->state['answers']);
        $this->tapLast(($cases[1]['guilty'] + 1) % 4);
        $this->assertStringContainsString('No: fue <b>'.$cases[1]['names'][$cases[1]['guilty']], $this->tg->last()['text']);
        $this->tapLast($cases[2]['guilty']);

        $this->assertStringContainsString('2 de 3 casos', $this->tg->last()['text']);
        $this->assertSame([70, 70], [PuzzlePlay::sole()->score, $this->points()]);
    }

    public function test_close_up_game_won_before_the_end(): void
    {
        $game = $this->zoom();
        $this->tgSend('foto de cerca');
        $this->assertSame(['sendPhoto', $game->cropUrl(0), true], [$this->tg->last()['method'], $this->tg->last()['photo'], $this->tg->last()['protect_content']]);
        $this->tapLast();
        $this->assertStringContainsString('80 puntos', $this->tg->last()['caption']);
        $this->tgSend("ZOOM {$game->id} 0", true); // el botón de la foto anterior
        $this->assertSame(1, PuzzlePlay::sole()->state['level']);
        $this->tgSend('tomate');
        $this->assertSame($game->cropUrl(2), $this->tg->last()['photo']);
        $this->tgSend('una fresa');

        $this->assertSame(['won', 60, 60], [PuzzlePlay::sole()->status, PuzzlePlay::sole()->score, $this->points()]);
        $photos = array_column($this->tg->calls, 'photo');
        $this->assertSame($game->imageUrl(), end($photos)); // al final se ve entera
        $this->assertStringContainsString('Era <b>Frutilla</b>', $this->tg->last()['text']);
    }

    public function test_close_up_game_lost(): void
    {
        $this->zoom();
        $this->tgSend('/extra');
        foreach (range(1, 4) as $i) {
            $this->tgSend('tomate');
        }
        $this->assertStringContainsString('último intento', $this->tg->last()['caption']);
        $this->assertArrayNotHasKey('reply_markup', $this->tg->last());
        $this->tgSend('tomate');
        $this->assertSame(['lost', 0], [PuzzlePlay::sole()->status, PuzzlePlay::sole()->score]);
    }

    public function test_whole_photo_is_shown_at_the_end_if_the_steps_never_got_there(): void
    {
        $game = $this->zoom();
        $game->update(['payload' => ['levels' => [2, 4, 7, 12, 20], 'gray' => 0, 'whole' => str_repeat('w', 40).'.jpg'] + $game->payload]);
        $this->tgSend('/extra');
        foreach (range(1, 5) as $i) {
            $this->tgSend('tomate');
        }
        $photos = array_column($this->tg->calls, 'photo');
        $this->assertStringContainsString(str_repeat('w', 40), end($photos));
    }

    public function test_old_photos_without_steps_can_be_edited(): void
    {
        $this->actingAs($this->admin, 'admin');
        $this->post('/admin/acertijos/nuevo/zoom', ['x' => .5, 'y' => .5, 'levels' => [12, 22, 38, 62, 100], 'answer' => 'Peine', 'image' => UploadedFile::fake()->image('a.jpg', 800, 600)]);
        $game = ZoomGame::sole();
        Storage::disk('local')->delete('fotos/'.$game->payload['whole']);
        $game->update(['payload' => array_diff_key($game->payload, ['levels' => 1, 'gray' => 1, 'whole' => 1])]);
        $this->get("/admin/acertijos/{$game->id}")->assertOk();
        $this->put("/admin/acertijos/{$game->id}", ['x' => .5, 'y' => .5, 'levels' => [2, 4, 7, 12, 20], 'answer' => 'Peine'])->assertSessionHasNoErrors();
        $this->assertSame([2, 4, 7, 12, 20], $game->refresh()->payload['levels']);
        $this->assertCount(7, Storage::disk('local')->allFiles());
    }

    public function test_crops_stay_inside_the_photo(): void
    {
        $this->assertSame([440, 220, 120, 60], PuzzleController::area(1000, 500, .5, .5, .12));
        $this->assertSame([0, 440, 120, 60], PuzzleController::area(1000, 500, 0, 1, .12));
        $this->assertSame([0, 0, 1000, 500], PuzzleController::area(1000, 500, 1, 1, 1));
    }

    public function test_admin_loads_a_close_up(): void
    {
        $this->actingAs($this->admin, 'admin');
        $this->get('/admin/acertijos/nuevo/zoom')->assertOk();
        $data = ['x' => .2, 'y' => .8, 'levels' => [4, 7, 12, 20, 35], 'gray' => 2, 'question' => '', 'answer' => 'Cepillo', 'aliases' => 'Cepillo de dientes, '];
        $this->post('/admin/acertijos/nuevo/zoom', $data)->assertSessionHasErrors('image');
        $this->post('/admin/acertijos/nuevo/zoom', ['answer' => 'Racha', 'image' => UploadedFile::fake()->image('a.jpg', 800, 600)] + $data)->assertSessionHasErrors('answer');
        $this->assertSame([], Storage::disk('local')->allFiles());

        $this->post('/admin/acertijos/nuevo/zoom', $data + ['image' => UploadedFile::fake()->image('a.jpg', 800, 600)])->assertSessionHasNoErrors();
        $game = ZoomGame::sole();
        $this->assertSame(['Cepillo', ['Cepillo de dientes'], '¿Qué es?'], [$game->payload['answer'], $game->payload['aliases'], $game->payload['question']]);
        $this->assertCount(count(CloseUp::POINTS), array_unique($game->payload['crops']));
        $this->assertCount(7, Storage::disk('local')->allFiles());
        $this->assertSame([[4, 7, 12, 20, 35], 2], [$game->payload['levels'], $game->payload['gray']]);
        $this->assertNotContains($game->imageUrl(), array_map($game->cropUrl(...), range(0, 4))); // entera, aunque ningún paso la muestre
        $this->get($game->cropUrl(0))->assertOk();

        $this->get("/admin/acertijos/{$game->id}")->assertOk()->assertSee('Cepillo');
        $this->put("/admin/acertijos/{$game->id}", ['answer' => 'Peine'] + $data)->assertSessionHasNoErrors();
        $this->assertSame($game->payload['crops'], $game->refresh()->payload['crops']); // no cambió la foto ni el punto
        $this->put("/admin/acertijos/{$game->id}", ['x' => .9] + $data)->assertSessionHasNoErrors();
        $this->assertNotSame($game->payload['crops'], $game->refresh()->payload['crops']);
        $this->put("/admin/acertijos/{$game->id}", ['levels' => [2, 4, 7, 12, 100]] + $data)->assertSessionHasNoErrors();
        $this->assertNotSame($game->payload['crops'], $game->refresh()->payload['crops']);
        $this->put("/admin/acertijos/{$game->id}", ['levels' => [4, 4, 12, 20, 35]] + $data)->assertSessionHasErrors('levels');
        $this->put("/admin/acertijos/{$game->id}", ['levels' => [1, 4, 12, 20, 35]] + $data)->assertSessionHasErrors('levels.0');
        $this->assertCount(7, Storage::disk('local')->allFiles());

        $this->get('/admin/fotos')->assertOk()->assertSee('Cepillo')->assertSee('Miel, Manzana');
        $this->get('/admin/calendario/telegram')->assertOk()->assertSee('Cepillo');
        $this->delete("/admin/acertijos/{$game->id}")->assertSessionHasNoErrors();
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_admin_loads_and_schedules_common_words(): void
    {
        $this->actingAs($this->admin, 'admin');
        $round = ['words' => ['Uno', 'Dos', 'Tres'], 'answer' => 'Número', 'aliases' => 'Cifra', 'explanation' => ''];
        $this->get('/admin/acertijos/nuevo/common')->assertOk();
        $this->post('/admin/acertijos/nuevo/common', ['rounds' => array_fill(0, 4, $round)])->assertSessionHasErrors('rounds');
        $this->post('/admin/acertijos/nuevo/common', ['rounds' => array_fill(0, 5, ['answer' => 'Liga'] + $round)])->assertSessionHasErrors('rounds');
        $this->post('/admin/acertijos/nuevo/common', ['rounds' => array_fill(0, 5, $round)])->assertSessionHasNoErrors();
        $game = CommonGame::latest('id')->first();

        $this->post('/admin/calendario/telegram/dia', ['game_day' => '2026-11-30', 'game' => 'common', 'item_id' => $game->id])->assertSessionHasNoErrors();
        $this->tgSend('/extra');
        $this->assertStringContainsString('UNO · DOS · TRES', $this->tg->last()['text']);
        $this->put("/admin/acertijos/{$game->id}", ['rounds' => array_fill(0, 5, $round)])->assertSessionHasErrors('answer'); // ya lo juegan
        $this->get('/admin/calendario/telegram')->assertOk();
        $this->get('/admin/acertijos/'.LiarGame::create(['payload' => ['cases' => []]])->id)->assertNotFound();
    }

    public function test_joining_accounts_keeps_puzzle_plays(): void
    {
        $this->common();
        $this->tgSend('/extra');
        $whatsapp = $this->player('Ana WA', ['telegram_link_token' => 'tok']);
        app(TelegramLinker::class)->link('tok', '800');
        $this->assertSame($whatsapp->id, PuzzlePlay::sole()->user_id);
    }

    public function test_words_that_start_each_game(): void
    {
        $this->assertTrue(CommonWord::matches('Palabra en común') && CommonWord::matches('COMUN 3 1') && ! CommonWord::matches('comunidad'));
        $this->assertTrue(WhoLies::matches('¿quién miente?') && ! WhoLies::matches('miente Ana'));
        $this->assertTrue(CloseUp::matches('/foto de cerca') && CloseUp::matches('ZOOM 1 2') && ! CloseUp::matches('foto'));
        $this->assertTrue(DB::getSchemaBuilder()->hasColumn('extra_schedule', 'item_id'));
    }
}

<?php

namespace Tests\Feature;

use App\Duels\Duels;
use App\Duels\MineHunt;
use App\Duels\Tateti;
use App\Http\Controllers\DuelController;
use App\Models\Duel;
use App\Models\User;
use App\Support\Settings;
use App\Telegram\DuelTable;
use App\Telegram\TelegramBot;
use App\Telegram\TelegramClient;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeTelegramClient;

/** Los duelos 1 vs 1 (tateti y buscaminas): las reglas, la web, Telegram y una partida con uno en cada lado. */
class DuelsTest extends BotTestCase
{
    private FakeTelegramClient $tg;

    private int $updateId = 0;

    private User $ana;

    private const LUCAS = 'llllllllllllllllllllllllllllllllllllllll';

    private const MARTA = 'mmmmmmmmmmmmmmmmmmmmmmmmmmmmmmmmmmmmmmmm';

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
        config(['telegram.token' => '123:X']);
        $this->tg = new FakeTelegramClient;
        $this->app->instance(TelegramClient::class, $this->tg);
        app(Settings::class)->set('telegram_bot_username', 'bocho_test_bot');
        $this->ana = $this->player('Ana', ['wa_id' => null, 'telegram_id' => '800']);
    }

    private function tgSay(string $text, int $from = 800): void
    {
        $this->update(['message' => ['message_id' => 1, 'chat' => ['id' => $from, 'type' => 'private'], 'from' => ['id' => $from, 'first_name' => 'Persona'], 'text' => $text]]);
    }

    private function tap(Duel $duel, int|string $action, int $from = 800): void
    {
        $person = ['id' => $from, 'first_name' => 'Persona'];
        $this->update(['callback_query' => ['id' => 'cb', 'from' => $person, 'data' => "DUELO {$duel->code} $action",
            'message' => ['message_id' => 1, 'chat' => ['id' => $from, 'type' => 'private']]]]);
    }

    private function update(array $update): void
    {
        $this->postJson('/webhook/telegram', ['update_id' => ++$this->updateId] + $update,
            ['X-Telegram-Bot-Api-Secret-Token' => TelegramBot::webhookSecret()])->assertOk();
    }

    private function web(string $browser, string $method, string $path, array $data = []): TestResponse
    {
        return $this->withCookie(DuelController::COOKIE, $browser)->withCredentials()->json($method, $path, $data);
    }

    private function open(string $browser, Duel $duel): TestResponse
    {
        return $this->withCookie(DuelController::COOKIE, $browser)->get("/tateti/{$duel->code}");
    }

    /** Lo mandado a un chat con ese método, en orden. */
    private function sent(string $method, int $to = 800): array
    {
        return array_values(array_filter($this->tg->calls, fn ($c) => $c['method'] === $method && (string) ($c['chat_id'] ?? '') === (string) $to));
    }

    // --- reglas

    public function test_the_fourth_mark_erases_the_oldest(): void
    {
        $state = Tateti::start(0);
        foreach ([[0, 0], [1, 1], [0, 4], [1, 8], [0, 2], [1, 6]] as [$seat, $cell]) {
            $state = Tateti::play($state, $seat, $cell);
        }
        $this->assertNull($state['winner']);
        $this->assertSame(0, Tateti::fading($state));
        $this->assertNull(Tateti::play($state, 0, 0)); // ni siquiera en la que se va a borrar
        $this->assertNull(Tateti::play($state, 1, 3)); // no es su turno
        $this->assertNull(Tateti::play($state, 0, 9));

        $state = Tateti::play($state, 0, 7);
        $this->assertSame([4, 2, 7], $state['marks'][0]);
        $this->assertSame(1, Tateti::fading($state));
    }

    public function test_a_line_needs_marks_that_are_still_there(): void
    {
        $state = ['marks' => [[0, 1, 5], [3, 4, 8]], 'turn' => 0, 'count' => 6, 'winner' => null, 'line' => null];
        $next = Tateti::play($state, 0, 2); // 0-1-2 no vale: la 0 se borró
        $this->assertNull($next['winner']);

        $state['marks'][0] = [5, 0, 1];
        $won = Tateti::play($state, 0, 2);
        $this->assertSame([0, [0, 1, 2]], [$won['winner'], $won['line']]);
        $this->assertNull(Tateti::play($won, 1, 5));
    }

    public function test_it_is_a_tie_after_too_many_moves(): void
    {
        $state = ['count' => Tateti::MAX_MOVES - 1, 'marks' => [[], []]] + Tateti::start(0);
        $end = Tateti::play($state, 0, 4);
        $this->assertTrue(Tateti::isOver($end));
        $this->assertNull($end['winner']);
    }

    // --- web

    private function webDuel(): Duel
    {
        $duels = app(Duels::class);

        return $duels->join($duels->create(self::LUCAS, 'Lucas'), self::MARTA, 'Marta');
    }

    public function test_two_browsers_play_and_ask_for_a_rematch(): void
    {
        $response = $this->post('/tateti', ['name' => '  Lucas ']);
        $duel = Duel::sole();
        $response->assertRedirect("/tateti/{$duel->code}")->assertCookie(DuelController::COOKIE);
        $lucas = $response->getCookie(DuelController::COOKIE)->getValue();
        $this->open($lucas, $duel)->assertOk()->assertSee('Mandale el duelo a tu rival')->assertSee('https://api.whatsapp.com/send?text=', false)
            ->assertSee("start=d-{$duel->code}-{$duel->seatKey(0)}", false);

        // La vista previa de WhatsApp abre la página y no ocupa el lugar.
        $this->flushSession();
        $this->defaultCookies = [];
        $this->get("/tateti/{$duel->code}")->assertOk()->assertSee('<meta property="og:title" content="Lucas te reta al tateti. ¿Te animás?">', false)
            ->assertDontSee($duel->seatKey(0))->assertDontSee($duel->seatKey(1));
        $this->assertSame('waiting', $duel->refresh()->status);

        $this->withCookie(DuelController::COOKIE, self::MARTA)->post("/tateti/{$duel->code}/aceptar", ['name' => 'Marta'])->assertRedirect("/tateti/{$duel->code}");
        $this->web($lucas, 'GET', "/tateti/{$duel->code}/estado?v=1")->assertOk()->assertJson(['status' => 'playing', 'me' => 0, 'turn' => 1, 'names' => ['Lucas', 'Marta']]);
        $this->web($lucas, 'POST', "/tateti/{$duel->code}/jugar", ['cell' => 0])->assertOk()->assertJson(['v' => 2, 'marks' => [[], []]]); // no le toca

        foreach ([[self::MARTA, 0], [$lucas, 3], [self::MARTA, 1], [$lucas, 4], [self::MARTA, 2]] as [$who, $cell]) {
            $last = $this->web($who, 'POST', "/tateti/{$duel->code}/jugar", ['cell' => $cell])->assertOk();
        }
        $last->assertJson(['status' => 'finished', 'winner' => 1, 'line' => [0, 1, 2], 'wins' => [0, 1]]);
        $this->assertStringContainsString('<b>Marta</b> le ganó a <b>Lucas</b>', $last->json('result.html'));
        $this->web(self::MARTA, 'GET', "/tateti/{$duel->code}/estado?v=".$last->json('v'))->assertNoContent();

        $this->web(self::MARTA, 'POST', "/tateti/{$duel->code}/revancha")->assertJson(['status' => 'playing', 'turn' => 0, 'marks' => [[], []], 'wins' => [0, 1]]);
        $this->web($lucas, 'POST', "/tateti/{$duel->code}/revancha")->assertJson(['status' => 'playing', 'marks' => [[], []]]);
        $this->assertSame([], $this->tg->calls);
    }

    public function test_a_third_person_cannot_join_or_play(): void
    {
        $duel = $this->webDuel();
        $other = str_repeat('x', 40);
        $this->open($other, $duel)->assertOk()->assertSee('Lucas y Marta ya están jugando');
        $this->withCookie(DuelController::COOKIE, $other)->post("/tateti/{$duel->code}/aceptar", ['name' => 'Colado'])->assertRedirect();
        $this->assertSame('Marta', $duel->refresh()->p1_name);
        $this->web($other, 'GET', "/tateti/{$duel->code}/estado?v=0")->assertForbidden();
        $this->web($other, 'POST', "/tateti/{$duel->code}/jugar", ['cell' => 0])->assertForbidden();
        $this->web(self::MARTA, 'POST', "/tateti/{$duel->code}/jugar", ['cell' => 9])->assertUnprocessable();
        $this->get('/tateti/ZZZZZZZZ')->assertRedirect('/tateti');
    }

    public function test_names_follow_the_alias_rules_but_can_repeat(): void
    {
        app(Settings::class)->set('alias_blacklist', ['tarado']);
        foreach (['Yo', '<b>Ana</b>', 'T a r a d o', ''] as $name) {
            $this->from('/tateti')->post('/tateti', ['name' => $name])->assertRedirect('/tateti')->assertSessionHasErrors('name');
        }
        $this->post('/tateti', ['name' => 'Ana'])->assertSessionHasNoErrors();
        $this->assertSame(1, Duel::count());
    }

    // --- Telegram

    public function test_a_telegram_player_against_one_on_the_web(): void
    {
        $this->tgSay('/tateti');
        $duel = Duel::sole();
        $buttons = array_merge(...$this->tg->last()['reply_markup']['inline_keyboard']);
        $text = rawurldecode(substr($buttons[0]['url'], strlen('https://api.whatsapp.com/send?text=')));
        $this->assertStringContainsString('*Ana* te reta al *tateti*', $text);
        $this->assertStringContainsString("/tateti/{$duel->code}", $text);
        $this->assertStringStartsWith('https://t.me/share/url?', $buttons[1]['url']);

        $this->withCookie(DuelController::COOKIE, self::LUCAS)->post("/tateti/{$duel->code}/aceptar", ['name' => 'Lucas']);
        $board = $this->tg->last();
        $this->assertStringContainsString('Le toca a <b>Lucas</b>', $board['text']);
        $this->assertCount(3, $board['reply_markup']['inline_keyboard']);
        $first = $duel->refresh()->p0_message_id;
        $this->assertNotNull($first);

        // Juega Lucas: hace rato que Ana no toca, así que le llega un tablero nuevo y se borra el anterior.
        $this->web(self::LUCAS, 'POST', "/tateti/{$duel->code}/jugar", ['cell' => 4])->assertOk();
        $this->assertSame($first, $this->sent('deleteMessage')[0]['message_id']);
        $board = $this->sent('sendMessage')[2];
        $this->assertStringContainsString('Te toca: ponés 🔵', $board['text']);
        $this->assertSame('🟠', $board['reply_markup']['inline_keyboard'][1][1]['text']);

        // Mientras juegan seguido, se actualiza el mismo mensaje.
        $this->tap($duel, 0);
        $this->web(self::LUCAS, 'POST', "/tateti/{$duel->code}/jugar", ['cell' => 2])->assertOk();
        $this->tap($duel, 1);
        $this->assertCount(3, $this->sent('sendMessage'));
        $this->assertCount(3, $this->sent('editMessageText'));
        $this->web(self::LUCAS, 'POST', "/tateti/{$duel->code}/jugar", ['cell' => 6])->assertJson(['status' => 'finished', 'winner' => 1]);

        $result = $this->sent('sendAnimation')[0];
        $this->assertStringEndsWith('/animaciones/gano.mp4', $result['animation']);
        $this->assertStringContainsString('<b>Lucas</b> le ganó a <b>Ana</b> al tateti. Van 1 a 0', $result['caption']);

        $this->tap($duel, 'OTRA');
        $this->assertSame(['playing', 0], [$duel->refresh()->status, $duel->state['turn']]);
        $this->assertCount(4, $this->sent('sendMessage'));
        $this->assertCount(1, $this->sent('sendAnimation'));
    }

    public function test_three_in_a_row_is_having_a_son(): void
    {
        $duel = $this->webDuel();
        $duel->update(['p0_user_id' => $this->ana->id, 'streak_seat' => 1, 'streak' => 2, 'p1_wins' => 2,
            'state' => ['marks' => [[3, 4], [0, 1]], 'turn' => 1, 'count' => 4, 'winner' => null, 'line' => null]]);
        $this->web(self::MARTA, 'POST', "/tateti/{$duel->code}/jugar", ['cell' => 2])->assertJson(['result' => ['streak' => true]]);
        $this->assertStringEndsWith('/animaciones/hijo.mp4', $this->sent('sendAnimation')[0]['animation']);
        $this->assertStringContainsString('tiene de hijo a', $this->sent('sendAnimation')[0]['caption']);
    }

    public function test_two_telegram_players_and_old_buttons(): void
    {
        $this->player('Beto', ['wa_id' => null, 'telegram_id' => '801']);
        $this->player('Caro', ['wa_id' => null, 'telegram_id' => '802']);
        $this->tgSay('tateti');
        $duel = Duel::sole();
        $this->tgSay("/start d-{$duel->code}");
        $this->assertStringContainsString('Ese link es para tu rival', $this->tg->last()['text']);

        $this->tgSay("/start d-{$duel->code}", 801);
        $this->assertStringContainsString('Te toca', $this->sent('sendMessage', 801)[0]['text']);
        $this->tgSay("/start d-{$duel->code}", 802);
        $this->assertStringContainsString('ya tiene a sus dos jugadores', $this->tg->last()['text']);

        $this->tap($duel, 0, 802);
        $this->tap($duel, 0);
        $this->assertSame(0, $duel->refresh()->state['count']);
        $this->tap($duel, 0, 801);
        $this->assertSame([[], [0]], $duel->refresh()->state['marks']);
        $this->assertSame('⭕ A1', $this->ana->messages()->where('direction', 'in')->where('type', 'button_reply')->first()->body);
    }

    public function test_someone_new_chooses_a_name_and_plays(): void
    {
        $this->tgSay('/tateti');
        $duel = Duel::sole();
        $this->tgSay("/start d-{$duel->code}", 900);
        $this->assertStringContainsString('Te retaron al <b>tateti</b>', $this->sent('sendMessage', 900)[0]['text']);
        $this->tgSay('ARRANCO', 900);
        $this->tgSay('Caro', 900);
        $caro = User::where('telegram_id', '900')->sole();
        $this->assertSame([$caro->id, 'Caro', 'playing'], [$duel->refresh()->p1_user_id, $duel->p1_name, $duel->status]);
        $this->assertSame($this->ana->id, $caro->referred_by_user_id);
        [$hello, $board] = array_slice($this->sent('sendMessage', 900), -2);
        $this->assertStringContainsString('¡Buenísimo, <b>Caro</b>!', $hello['text']);
        $this->assertStringContainsString('Te toca', $board['text']);
    }

    public function test_a_browser_seat_moves_to_telegram_with_its_key(): void
    {
        $duel = $this->webDuel();
        $this->tgSay("/start d-{$duel->code}-".str_repeat('a', 24));
        $this->assertNull($duel->refresh()->p0_user_id);
        $this->tgSay("/start d-{$duel->code}-{$duel->seatKey(1)}");
        $this->assertSame([$this->ana->id, 'Ana'], [$duel->refresh()->p1_user_id, $duel->p1_name]);
        $this->assertStringContainsString('Te toca', $this->tg->last()['text']);
        $this->assertSame('/start (duelo)', $this->ana->messages()->where('direction', 'in')->latest('id')->first()->body);

        // Ese lugar ya tiene cuenta: con la misma clave no entra otra.
        $this->player('Beto', ['wa_id' => null, 'telegram_id' => '801']);
        $this->tgSay("/start d-{$duel->code}-{$duel->seatKey(1)}", 801);
        $this->assertSame($this->ana->id, $duel->refresh()->p1_user_id);
        $this->web(self::MARTA, 'POST', "/tateti/{$duel->code}/jugar", ['cell' => 0])->assertJson(['marks' => [[], [0]]]); // el navegador sigue andando
    }

    public function test_whatsapp_gets_the_web_link_and_a_game_in_progress_is_not_interrupted(): void
    {
        $this->say('5491133334444', 'JUGAR'); // sin cuenta: la bienvenida, no el duelo
        $user = $this->player('Dani', ['wa_id' => '5491155556666']);
        $this->challengeOn('2026-11-30');
        $this->finished($user, $this->challengeOn('2026-11-30'), 50, '2026-11-30 09:00');
        $this->say('5491155556666', 'tateti');
        $this->assertStringContainsString(route('duels.create', 'tateti'), (string) $user->messages()->where('direction', 'out')->latest('id')->first()?->body);
        $this->assertSame(0, Duel::count());
    }

    public function test_home_links_to_it_and_old_duels_are_deleted(): void
    {
        $this->get('/')->assertSee(route('duels.create', 'tateti'));
        $duel = $this->webDuel();
        $this->assertSame(['created' => 1, 'mines' => 0, 'accepted' => 1, 'rounds' => 0], app(Duels::class)->summary(now()->toDateString()));

        Duel::whereKey($duel->id)->toBase()->update(['updated_at' => now()->subDays(61)]);
        $this->artisan('schedule:test', ['--name' => 'duels-prune'])->assertSuccessful();
        $this->assertSame(0, Duel::count());
    }

    // --- buscaminas

    /** Minas en la fila de arriba (0 a 6) y en 14 a 17. */
    private const MINES = [0, 1, 2, 3, 4, 5, 6, 14, 15, 16, 17];

    public function test_finding_a_mine_keeps_the_turn_and_six_win(): void
    {
        $state = MineHunt::start(0);
        $this->assertCount(MineHunt::MINES, array_unique($state['mines']));
        $this->assertNotSame($state['mines'], MineHunt::start(0)['mines']);

        $state = ['mines' => self::MINES] + $state;
        $state = MineHunt::play($state, 0, 0);
        $this->assertSame([[[0], []], 0], [$state['marks'], $state['turn']]);
        $this->assertNull(MineHunt::play($state, 0, 0));
        $this->assertNull(MineHunt::play($state, 1, 1));
        $this->assertNull(MineHunt::play($state, 0, 49));

        $state = MineHunt::play($state, 0, 7); // toca 0, 1, 14 y 15
        $this->assertSame([[7], 1], [$state['open'], $state['turn']]);
        $this->assertSame(4, MineHunt::view($state)['cells'][7]);

        $state = MineHunt::play($state, 1, 48); // sin minas alrededor: se abre toda la zona
        $this->assertGreaterThan(15, count($state['open']));
        $this->assertSame([], array_intersect($state['open'], self::MINES));

        foreach ([1, 2, 3, 4, 5] as $cell) {
            $this->assertFalse(MineHunt::isOver($state));
            $state = MineHunt::play($state, 0, $cell);
        }
        $this->assertSame(0, $state['winner']);
        $this->assertNull(MineHunt::play($state, 0, 6));
        $view = MineHunt::view($state);
        $this->assertSame([-1, MineHunt::LEFT, [6, 0]], [$view['cells'][5], $view['cells'][6], $view['found']]);
    }

    public function test_the_page_never_says_where_the_mines_are(): void
    {
        $this->withCookie(DuelController::COOKIE, self::LUCAS)->post('/buscaminas', ['name' => 'Lucas']);
        $duel = Duel::sole();
        $this->assertSame('buscaminas', $duel->game);
        $this->withCookie(DuelController::COOKIE, self::MARTA)->get("/buscaminas/{$duel->code}")->assertOk()
            ->assertSee('Lucas te reta al buscaminas')->assertDontSee('mines');
        $this->withCookie(DuelController::COOKIE, self::MARTA)->post("/buscaminas/{$duel->code}/aceptar", ['name' => 'Marta'])->assertRedirect("/buscaminas/{$duel->code}");
        $duel->refresh()->update(['state' => ['mines' => self::MINES] + $duel->state]);
        $this->open(self::MARTA, $duel)->assertRedirect("/buscaminas/{$duel->code}"); // con la dirección del tateti, va a la suya

        $json = $this->web(self::MARTA, 'POST', "/buscaminas/{$duel->code}/jugar", ['cell' => 0])->assertJson(['turn' => 1, 'found' => [0, 1], 'last' => 0]);
        $this->assertSame([-2, null], array_slice($json->json('cells'), 0, 2));
        $this->assertArrayNotHasKey('mines', $json->json());
        $this->assertNotContains(MineHunt::LEFT, $json->json('cells'));
        $this->web(self::MARTA, 'POST', "/buscaminas/{$duel->code}/jugar", ['cell' => 49])->assertUnprocessable();

        foreach ([1, 2, 3, 4, 5] as $cell) {
            $json = $this->web(self::MARTA, 'POST', "/buscaminas/{$duel->code}/jugar", ['cell' => $cell]);
        }
        $json->assertJson(['status' => 'finished', 'winner' => 1, 'wins' => [0, 1]]);
        $this->assertStringContainsString('al buscaminas', $json->json('result.html'));
        $this->assertStringContainsString('/buscaminas', rawurldecode($json->json('result.share')));
        $this->web(self::LUCAS, 'POST', "/buscaminas/{$duel->code}/revancha")->assertJson(['status' => 'playing', 'turn' => 0, 'found' => [0, 0]]);
        $this->assertSame(1, app(Duels::class)->summary(now()->toDateString())['mines']);
    }

    public function test_mines_on_telegram(): void
    {
        $this->player('Beto', ['wa_id' => null, 'telegram_id' => '801']);
        $this->tgSay('/minas');
        $duel = Duel::sole();
        $this->assertStringContainsString("/buscaminas/{$duel->code}", rawurldecode($this->tg->last()['reply_markup']['inline_keyboard'][0][0]['url']));
        $this->tgSay("/start d-{$duel->code}", 801);
        $duel->refresh()->update(['state' => ['mines' => self::MINES] + $duel->state]);

        $board = $this->sent('sendMessage', 801)[0];
        $this->assertStringContainsString('buscá una mina', $board['text']);
        $this->assertSame([7, 7], [count($board['reply_markup']['inline_keyboard']), count($board['reply_markup']['inline_keyboard'][0])]);
        $this->assertSame(['⬜'], array_values(array_unique(array_column(array_merge(...$board['reply_markup']['inline_keyboard']), 'text'))));

        $this->tap($duel, 10, 801); // dos cifras
        $this->assertSame([10], $duel->refresh()->state['open']);
        foreach ([0, 1, 2, 3, 4] as $cell) {
            $this->tap($duel, $cell);
        }
        $edit = $this->sent('editMessageText', 801);
        $this->assertStringContainsString('<b>Beto</b> 0 – 5 <b>Ana</b>', end($edit)['text']);
        $this->tap($duel, 5);
        $edit = $this->sent('editMessageText', 801);
        $keys = array_column(end($edit)['reply_markup']['inline_keyboard'][0], 'text');
        $this->assertSame(['🔵', '🔵', '🔵', '🔵', '🔵', '🔵', '💣'], $keys);
        foreach ([800, 801] as $chat) {
            $this->assertStringContainsString('<b>Ana</b> le ganó a <b>Beto</b> al buscaminas', $this->sent('sendAnimation', $chat)[0]['caption']);
        }
    }

    public function test_only_the_duel_games_have_pages(): void
    {
        foreach (['/ajedrez', '/ajedrez/ABCDEFGH', '/ajedrez/ABCDEFGH/estado'] as $path) {
            $this->get($path)->assertNotFound();
        }
        $this->get('/webhook/whatsapp')->assertForbidden();
    }

    public function test_which_words_start_a_duel(): void
    {
        foreach (['TATETI' => 'tateti', 'ta te ti' => 'tateti', 'minas' => 'buscaminas', 'Buscaminas 1 vs 1' => 'buscaminas', 'duelo' => '',
            'buscaminas' => null, 'mina 3 4' => null, 'jugar' => null] as $text => $game) {
            $this->assertSame($game, DuelTable::wanted($text), $text);
        }
        $this->tgSay('duelo');
        $this->assertSame(['TATETI', 'MINAS'], array_column($this->tg->last()['reply_markup']['inline_keyboard'][0], 'callback_data'));
        $this->tgSay('buscaminas');
        $this->assertSame(0, Duel::count());
    }
}

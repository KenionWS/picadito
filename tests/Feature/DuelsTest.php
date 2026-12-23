<?php

namespace Tests\Feature;

use App\Bot\OutboundMessage;
use App\Duels\Duels;
use App\Duels\FourInLine;
use App\Duels\MineHunt;
use App\Duels\Reversi;
use App\Duels\SecretCode;
use App\Duels\Tateti;
use App\Games\ResultsSummary;
use App\Http\Controllers\DuelController;
use App\Models\Duel;
use App\Models\MinesGame;
use App\Models\User;
use App\Support\BotTexts;
use App\Support\Settings;
use App\Telegram\DuelTable;
use App\Telegram\TelegramBot;
use App\Telegram\TelegramClient;
use App\Telegram\TelegramRanking;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeTelegramClient;

/** Los duelos 1 vs 1 (tateti, buscaminas, 4 en línea, Código secreto y Reversi): las reglas, la web, Telegram y una partida con uno en cada lado. */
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
        $this->assertCount(4, $board['reply_markup']['inline_keyboard']); // las tres filas y el zumbido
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
        $this->assertSame(['created' => 1, 'games' => ['tateti' => 1], 'accepted' => 1, 'rounds' => 0], app(Duels::class)->summary(now()->toDateString()));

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
        $this->assertSame(4, MineHunt::view($state, 0)['cells'][7]);

        $state = MineHunt::play($state, 1, 48); // sin minas alrededor: se abre toda la zona
        $this->assertGreaterThan(15, count($state['open']));
        $this->assertSame([], array_intersect($state['open'], self::MINES));

        foreach ([1, 2, 3, 4, 5] as $cell) {
            $this->assertFalse(MineHunt::isOver($state));
            $state = MineHunt::play($state, 0, $cell);
        }
        $this->assertSame(0, $state['winner']);
        $this->assertNull(MineHunt::play($state, 0, 6));
        $view = MineHunt::view($state, 0);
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
        $this->assertSame(1, app(Duels::class)->summary(now()->toDateString())['games']['buscaminas']);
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

    // --- 4 en línea

    public function test_pieces_fall_and_four_in_any_direction_win(): void
    {
        $state = FourInLine::start(0);
        $state = FourInLine::play($state, 0, 3); // se toca arriba y cae al fondo
        $this->assertSame([38, 1], [$state['last'], $state['turn']]);
        $state = FourInLine::play($state, 1, 38); // tocar una ocupada también vale: cae encima
        $this->assertSame(31, $state['last']);
        $this->assertNull(FourInLine::play($state, 1, 0));
        $this->assertNull(FourInLine::play($state, 0, 42));

        $at = fn (array $mine, array $rival, int $cell) => FourInLine::play(['marks' => [$mine, $rival]] + FourInLine::start(0), 0, $cell);
        $this->assertSame([35, 36, 37, 38], $at([35, 36, 38], [], 2)['line']);
        $this->assertSame([14, 21, 28, 35], $at([35, 28, 21], [], 0)['line']);
        $this->assertSame([17, 23, 29, 35], $at([35, 29, 23], [38, 31, 24], 3)['line']);
        $this->assertSame([14, 22, 30, 38], $at([38, 30, 22], [35, 28, 21], 0)['line']);
        // El final de una fila y el principio de la otra no son vecinas.
        $this->assertNull($at([39, 40, 41, 34, 33], [35], 0)['winner']);
        $this->assertNull($at([26, 27, 28], [35, 25], 1)['winner']);
    }

    public function test_a_full_board_is_a_tie_and_the_other_starts_the_rematch(): void
    {
        // De a dos columnas iguales y corridas: nadie junta cuatro. Queda libre la 6.
        $marks = [[], []];
        foreach (range(1, 41) as $cell) {
            $cell === 6 ?: $marks[(intdiv($cell % 7, 2) + intdiv($cell, 7)) % 2][] = $cell;
        }
        $full = ['marks' => $marks] + FourInLine::start(0);
        $full = FourInLine::play($full, 0, 0);
        $this->assertNull(FourInLine::play($full, 1, 7)); // columna llena
        $end = FourInLine::play($full, 1, 6);
        $this->assertTrue(FourInLine::isOver($end));
        $this->assertNull($end['winner']);

        $duels = app(Duels::class);
        $duel = $duels->join($duels->create(self::LUCAS, 'Lucas', FourInLine::CODE), self::MARTA, 'Marta');
        $this->assertSame(1, $duel->state['turn']);
        $duel->update(['state' => ['turn' => 1] + $full + ['first' => 1]]);
        $duel = $duels->play($duel, 1, 6);
        $this->assertSame(['finished', 1], [$duel->status, $duel->ties]);
        $this->assertSame(0, $duels->rematch($duel, 1)->state['turn']);
    }

    public function test_four_in_line_on_telegram(): void
    {
        $this->player('Beto', ['wa_id' => null, 'telegram_id' => '801']);
        $this->tgSay('4 en línea');
        $duel = Duel::sole();
        $this->tgSay("/start d-{$duel->code}", 801);
        $board = $this->sent('sendMessage', 801)[0]['reply_markup']['inline_keyboard'];
        $this->assertSame([6, 7], [count($board), count($board[0])]);

        foreach ([[0, 801], [1, 800], [0, 801], [1, 800], [0, 801], [1, 800]] as [$cell, $who]) {
            $this->tap($duel, $cell, $who);
        }
        $edits = $this->sent('editMessageText');
        $this->assertSame(['🟠', '🔷'], [end($edits)['reply_markup']['inline_keyboard'][3][0]['text'], end($edits)['reply_markup']['inline_keyboard'][3][1]['text']]);
        $this->tap($duel, 0, 801);
        $edits = $this->sent('editMessageText');
        $this->assertSame(['▫️', '▫️', '🟧', '🟧', '🟧', '🟧'], array_map(fn ($row) => $row[0]['text'], end($edits)['reply_markup']['inline_keyboard']));
        $this->assertStringContainsString('<b>Beto</b> le ganó a <b>Ana</b> al 4 en línea. Van 1 a 0', $this->sent('sendAnimation')[0]['caption']);
    }

    // --- uno por día, al mejor de 3

    /** Gana ese lugar la partida que está en juego. */
    private function wins(Duel $duel, int $seat): Duel
    {
        $marks = $seat === 0 ? [[0, 1], [3, 4]] : [[3, 4], [0, 1]];
        $duel->refresh()->update(['state' => ['marks' => $marks, 'turn' => $seat] + $duel->state]);

        return app(Duels::class)->play($duel, $seat, 2);
    }

    public function test_the_day_is_spent_when_someone_accepts_and_accepting_is_free(): void
    {
        $new = fn (string $who, string $game = 'tateti') => $this->withCookie(DuelController::COOKIE, $who)->post("/$game", ['name' => 'Alguien']);
        $new(self::LUCAS)->assertRedirect();
        $new(self::LUCAS, 'reversi')->assertRedirect(); // el primero no lo contestó nadie: puede armar otro
        $this->assertSame(2, Duel::count());

        [$first, $second] = Duel::orderBy('id')->get();
        $duels = app(Duels::class);
        $duels->join($first, self::MARTA, 'Marta');
        $this->withCookie(DuelController::COOKIE, self::LUCAS)->get('/reversi')->assertRedirect('/duelos');
        $new(self::LUCAS, 'reversi')->assertRedirect('/duelos');
        $this->assertSame(2, Duel::count());
        $this->withCookie(DuelController::COOKIE, self::LUCAS)->get('/duelos')->assertOk()->assertSee('Seguir el duelo')->assertSee('contra Marta')
            ->assertSee($first->url())->assertDontSee(route('duels.create', 'reversi'));

        // A Marta no le contó, y a quien recibió el otro link no se lo frena.
        $this->withCookie(DuelController::COOKIE, self::MARTA)->get('/duelos')->assertSee(route('duels.create', 'reversi'));
        $this->assertNotNull($duels->join($second, str_repeat('x', 40), 'Caro'));

        // Quien ya usó el suyo puede aceptar el de otro.
        $new(self::MARTA)->assertRedirect();
        $this->assertNotNull($duels->join(Duel::latest('id')->first(), self::LUCAS, 'Lucas'));

        // El día cambia con el juego diario, a las 8.
        $this->travelToBa('2026-12-01 07:59');
        $this->withCookie(DuelController::COOKIE, self::LUCAS)->get('/reversi')->assertRedirect('/duelos');
        $this->travelToBa('2026-12-01 08:00');
        $this->withCookie(DuelController::COOKIE, self::LUCAS)->get('/reversi')->assertOk();
    }

    public function test_best_of_three_and_the_rematch_is_tomorrow(): void
    {
        $duel = $this->webDuel();
        $state = fn (string $who) => $this->web($who, 'GET', "/tateti/{$duel->code}/estado?v=0")->assertOk();
        $rematch = fn (string $who) => $this->web($who, 'POST', "/tateti/{$duel->code}/revancha")->assertOk();

        $this->wins($duel, 0);
        $state(self::MARTA)->assertJson(['wins' => [1, 0], 'over' => false, 'rematch' => 'next']);
        $rematch(self::MARTA)->assertJson(['status' => 'playing', 'rematch' => null]);
        $this->wins($duel, 1);
        $rematch(self::LUCAS)->assertJson(['status' => 'playing', 'wins' => [1, 1]]);
        $this->wins($duel, 0);
        $end = $state(self::LUCAS)->assertJson(['wins' => [2, 1], 'over' => true, 'rematch' => 'tomorrow', 'result' => ['streak' => false]]);
        $this->assertStringContainsString('<b>Lucas</b> se llevó el duelo del día, 2 a 1', $end->json('result.html'));
        $rematch(self::LUCAS)->assertJson(['status' => 'finished']);
        $rematch(self::MARTA)->assertJson(['status' => 'finished']);
        $this->withCookie(DuelController::COOKIE, self::LUCAS)->get('/duelos')->assertSee('Ya jugaste el duelo de hoy')->assertSee('Jugar el juego del día');

        // Al otro día la pide Marta: le cuenta a ella, y Lucas puede armar otro. La cuenta de siempre sigue.
        $this->travelToBa('2026-12-01 10:00');
        $state(self::LUCAS)->assertJson(['rematch' => 'again']);
        $rematch(self::MARTA)->assertJson(['status' => 'playing', 'wins' => [0, 0]]);
        $duels = app(Duels::class);
        $this->assertSame($duel->id, $duels->spent(self::MARTA)?->id);
        $this->assertNull($duels->spent(self::LUCAS));
        $this->assertSame([2, 1], [$duel->refresh()->wins(0), $duel->wins(1)]);

        // Quedó por la mitad: se termina otro día, y quien ya usó el de ese día no puede pedir la revancha.
        $this->travelToBa('2026-12-02 10:00');
        $this->wins($duel, 1);
        $duels->join($duels->create(self::MARTA, 'Marta'), str_repeat('x', 40), 'Caro');
        $rematch(self::MARTA)->assertJson(['status' => 'playing', 'wins' => [0, 1]]);
        $won = $this->wins($duel, 1);
        $this->assertSame(['tomorrow', 'again'], [$duels->canRematch($won, 1), $duels->canRematch($won, 0)]);
    }

    public function test_ties_count_for_the_three_games(): void
    {
        $duel = $this->webDuel();
        $duels = app(Duels::class);
        $tie = fn () => $duels->play(tap($duel->refresh())->update(['state' => ['count' => Tateti::MAX_MOVES - 1] + $duel->state]), $duel->state['turn'], 4);
        $tie();
        $duels->rematch($duel, 0);
        $this->wins($duel, 1);
        $this->assertSame('next', $duels->canRematch($duel->refresh(), 0));
        $duels->rematch($duel, 0);
        $end = $tie();
        $this->assertSame([[0, 1, 2], true, 1], [$end->series(), $end->isSeriesOver(), $end->seriesWinner()]);
        $this->assertStringContainsString('*Marta* se llevó el duelo del día, 1 a 0', app(DuelTable::class)->outcome($end)[1]);
        $end->series = [1, 1, 1];
        $this->assertStringContainsString('terminó empatado, 1 a 1', app(DuelTable::class)->outcome($end)[1]);
    }

    public function test_one_duel_a_day_on_telegram(): void
    {
        $this->player('Beto', ['wa_id' => null, 'telegram_id' => '801']);
        $keys = fn (array $call) => array_column(array_merge(...$call['reply_markup']['inline_keyboard']), 'callback_data');
        $this->tgSay('tateti');
        $this->assertStringContainsString('al mejor de 3', $this->tg->last()['text']);
        $duel = Duel::sole();
        $this->tgSay("/start d-{$duel->code}", 801);

        foreach (['duelo', 'reversi'] as $text) {
            $this->tgSay($text);
            $this->assertStringContainsString('Ya tuviste tu duelo de hoy, contra <b>Beto</b>', $this->tg->last()['text']);
            $this->assertSame(["DUELO {$duel->code}"], $keys($this->tg->last()));
        }
        $this->assertSame(1, Duel::count());

        // Beto gana dos seguidas: la primera ofrece la siguiente y la segunda cierra el duelo, 2 a 0.
        foreach ([1, 2] as $n) {
            $duel->refresh()->update(['state' => ['marks' => [[3, 4], [0, 1]], 'turn' => 1] + $duel->state]);
            $this->tap($duel, 2, 801);
            $n === 1 && $this->tap($duel, 'OTRA');
        }
        [$first, $second] = $this->sent('sendAnimation');
        $this->assertStringContainsString('vamos con la siguiente', $first['caption']);
        $this->assertSame(["DUELO {$duel->code} OTRA"], $keys($first));
        $this->assertStringEndsWith('/animaciones/hijo.mp4', $second['animation']);
        $this->assertStringContainsString('se llevó el duelo del día, 2 a 0', $second['caption']);
        $this->assertStringContainsString('Mañana hay revancha', $second['caption']);
        $this->assertSame(["DUELO {$duel->code} OTRA", 'JUGAR'], $keys($second));

        $this->tap($duel, 'OTRA');
        $this->assertStringContainsString('Mañana tocá el mismo botón', $this->tg->last()['text']);
        $this->tgSay('duelo');
        $this->assertSame(['JUGAR'], $keys($this->tg->last()));
        $this->tgSay('tateti', 801); // a Beto, que aceptó, no le contó
        $this->assertSame(2, Duel::count());

        $this->travelToBa('2026-12-01 10:00');
        $this->tap($duel, 'OTRA');
        $this->assertSame(['playing', 0, [0, 0, 0]], [$duel->refresh()->status, $duel->day_seat, $duel->series()]);
    }

    // --- zumbido

    public function test_buzzing_the_one_who_has_to_play(): void
    {
        $duel = $this->webDuel(); // le toca a Marta
        $buzz = fn (string $who) => $this->web($who, 'POST', "/tateti/{$duel->code}/zumbido")->assertOk();
        $buzz(self::MARTA)->assertJson(['v' => 2, 'buzz' => null]); // no se apura a sí misma

        $buzz(self::LUCAS)->assertJson(['v' => 3, 'turn' => 1, 'buzz' => ['from' => 0, 'n' => 1, 'wait' => Duels::BUZZ_WAIT, 'left' => 2]]);
        $this->web(self::MARTA, 'GET', "/tateti/{$duel->code}/estado?v=2")->assertOk()->assertJson(['buzz' => ['from' => 0]]);
        $buzz(self::LUCAS)->assertJson(['v' => 3]); // muy seguido

        foreach ([2, 3] as $n) {
            $this->travel(Duels::BUZZ_WAIT)->seconds();
            $buzz(self::LUCAS)->assertJson(['buzz' => ['n' => $n, 'left' => 3 - $n]]);
        }
        $this->travel(10)->minutes();
        $buzz(self::LUCAS)->assertJson(['v' => 5]); // ya mandó los tres

        $this->web(self::MARTA, 'POST', "/tateti/{$duel->code}/jugar", ['cell' => 4])->assertJson(['turn' => 0, 'buzz' => null, 'marks' => [[], [4]]]);
        $buzz(self::MARTA)->assertJson(['buzz' => ['from' => 1, 'n' => 1]]);
        $this->web(str_repeat('x', 40), 'POST', "/tateti/{$duel->code}/zumbido")->assertForbidden();

        $duel->refresh()->update(['status' => 'finished']);
        $this->travel(1)->minutes();
        $buzz(self::MARTA)->assertJson(['v' => $duel->version]);
        $this->assertSame([], $this->tg->calls);
    }

    public function test_the_buzz_crosses_between_telegram_and_the_web(): void
    {
        $this->tgSay('4 en línea');
        $duel = Duel::sole();
        $this->withCookie(DuelController::COOKIE, self::LUCAS)->post("/cuatro-en-linea/{$duel->code}/aceptar", ['name' => 'Lucas']); // empieza Lucas
        $rows = $this->tg->last()['reply_markup']['inline_keyboard'];
        $this->assertSame(['📳 Mandar un zumbido'], array_column(end($rows), 'text'));

        // De Telegram a la web: la página se entera al preguntar, y Ana ve que salió.
        $this->tap($duel, 'ZUMBIDO');
        $this->web(self::LUCAS, 'GET', "/cuatro-en-linea/{$duel->code}/estado?v=2")->assertJson(['buzz' => ['from' => 0, 'n' => 1]]);
        $edits = $this->sent('editMessageText');
        $this->assertStringContainsString('Zumbido enviado (1 de 3)', end($edits)['text']);
        $this->tap($duel, 'ZUMBIDO'); // muy seguido: no pasa nada
        $this->assertCount(count($edits), $this->sent('editMessageText'));
        $this->assertSame([], $this->sent('sendAnimation'));

        // De la web a Telegram: la carita y, abajo, el tablero de nuevo.
        $this->web(self::LUCAS, 'POST', "/cuatro-en-linea/{$duel->code}/jugar", ['cell' => 3]);
        $before = count($this->tg->calls);
        $this->web(self::LUCAS, 'POST', "/cuatro-en-linea/{$duel->code}/zumbido")->assertJson(['buzz' => ['from' => 1]]);
        $buzz = $this->sent('sendAnimation')[0];
        $this->assertStringEndsWith('/animaciones/zumbido.mp4', $buzz['animation']);
        $this->assertFileExists(public_path('animaciones/zumbido.mp4'));
        $this->assertStringContainsString('<b>Lucas</b> te mandó un zumbido', $buzz['caption']);
        $this->assertArrayNotHasKey('reply_markup', $buzz);
        $this->assertSame(['sendAnimation', 'sendMessage', 'deleteMessage'], array_column(array_slice($this->tg->calls, $before), 'method'));
        $board = $this->tg->calls[$before + 1];
        $this->assertStringContainsString('Te toca', $board['text']);
        $this->assertCount(6, $board['reply_markup']['inline_keyboard']); // a quien le toca no se le ofrece
    }

    // --- Reversi

    public function test_reversi_turns_over_what_it_surrounds(): void
    {
        $state = Reversi::start(0);
        $this->assertSame([9, 16, 19, 26], Reversi::moves($state, 0));
        $this->assertNull(Reversi::play($state, 0, 0)); // no encierra nada
        $this->assertNull(Reversi::play($state, 0, 14)); // ocupada
        $this->assertNull(Reversi::play($state, 0, 36));
        $this->assertNull(Reversi::play($state, 1, 8)); // no le toca

        $state = Reversi::play($state, 0, 9);
        $this->assertEqualsCanonicalizing([9, 14, 15, 21], $state['marks'][0]);
        $this->assertSame([[20], 1, 9], [$state['marks'][1], $state['turn'], $state['last']]);
        $this->assertSame(Reversi::moves($state, 1), Reversi::view($state, 0)['moves']);

        // No encierra dando la vuelta por el borde: 5 y 6 no son vecinas.
        $edge = ['marks' => [[7], [5, 6]]] + Reversi::start(0);
        $this->assertNotContains(4, Reversi::moves($edge, 0));
    }

    public function test_reversi_passes_alone_and_ends_when_nobody_can_play(): void
    {
        // Azul juega en la 2 y da vuelta la 1; a naranja le queda la 6, que no puede encerrar nada, y azul todavía puede la 12.
        $state = ['marks' => [[0], [1, 6]]] + Reversi::start(0);
        $state = Reversi::play($state, 0, 2);
        $this->assertSame([0, 1, false], [$state['turn'], $state['passed'], $state['over']]);

        $state = Reversi::play($state, 0, 12);
        $this->assertSame([true, 0, null], [$state['over'], $state['winner'], $state['passed']]);
        $this->assertSame([], Reversi::view($state, 1)['moves']);
        $this->assertNull(Reversi::play($state, 0, 20));

        // Al azar siempre termina, y con todas las fichas en su lugar.
        for ($round = 0; $round < 30; $round++) {
            $state = Reversi::start($round % 2);
            for ($moves = 0; ! Reversi::isOver($state); $moves++) {
                $can = Reversi::moves($state, $state['turn']);
                $state = Reversi::play($state, $state['turn'], $can[array_rand($can)]);
            }
            $all = array_merge(...$state['marks']);
            $this->assertCount($moves + 4, array_unique($all));
            $this->assertCount($moves + 4, $all);
        }
    }

    public function test_reversi_on_telegram_shows_where_to_play_only_to_who_has_the_turn(): void
    {
        $this->player('Beto', ['wa_id' => null, 'telegram_id' => '801']);
        $this->tgSay('reversi');
        $duel = Duel::sole();
        $this->tgSay("/start d-{$duel->code}", 801);
        $texts = fn (array $call) => array_count_values(array_column(array_merge(...$call['reply_markup']['inline_keyboard']), 'text'));
        $beto = $this->sent('sendMessage', 801);
        $ana = $this->sent('sendMessage');
        $this->assertSame(4, $texts(end($beto))['➕']);
        $this->assertArrayNotHasKey('➕', $texts(end($ana)));

        $duel->refresh()->update(['state' => ['marks' => [[1, 6], [0]]] + $duel->state]);
        $this->tap($duel, 2, 801);
        $beto = $this->sent('editMessageText', 801);
        $ana = $this->sent('editMessageText') ?: $this->sent('sendMessage');
        $this->assertStringContainsString('<b>Ana</b> no tiene dónde jugar: te toca otra vez', end($beto)['text']);
        $this->assertStringContainsString('No tenés dónde jugar', end($ana)['text']);
    }

    // --- Código secreto

    /** @param  array<int,array{0:int,1:int}>  $moves  quién y qué número */
    private function code(array $moves): array
    {
        $state = SecretCode::start(1);
        foreach ($moves as [$seat, $number]) {
            $state = SecretCode::play($state, $seat, $number) ?? $this->fail("No se pudo jugar $number");
        }

        return $state;
    }

    public function test_each_one_hides_a_number_and_guesses_the_other(): void
    {
        $state = $this->code([[1, 42]]);
        $this->assertSame([[null, '0042'], 0], [$state['secrets'], $state['turn']]);
        $this->assertTrue(SecretCode::isHiding($state));

        $state = $this->code([[1, 42], [0, 1123], [1, 1211], [0, 2400]]);
        $this->assertSame([['1211', '🟢🟡🟡⚫']], SecretCode::tries($state, 1));
        $this->assertSame([['2400', '🟡🟡🟡🟡']], SecretCode::tries($state, 0));
        $this->assertNull(SecretCode::play($state, 1, 1211)); // ya lo probó
        $this->assertNull(SecretCode::play($state, 0, 1));
        $this->assertNull(SecretCode::play($state, 1, 10000));
        $this->assertSame([null, '0042'], SecretCode::view($state, 1)['secrets']);
        $this->assertSame(['1123', null], SecretCode::view($state, 0)['secrets']);
    }

    public function test_both_have_the_same_number_of_guesses(): void
    {
        $start = [[1, 1111], [0, 2222]];
        $chance = $this->code([...$start, [1, 2222]]);
        $this->assertTrue(SecretCode::isLastChance($chance));
        $this->assertFalse(SecretCode::isOver($chance));

        $won = SecretCode::play($chance, 0, 1234);
        $this->assertSame([true, 1], [$won['over'], $won['winner']]);
        $this->assertSame(['2222', '1111'], SecretCode::view($won, 0)['secrets']);
        $tie = SecretCode::play($chance, 0, 1111);
        $this->assertSame([true, null], [$tie['over'], $tie['winner']]);
        // Quien juega segundo ya usó los mismos intentos: gana ahí.
        $this->assertSame(0, $this->code([...$start, [1, 9999], [0, 1111]])['winner']);

        foreach (range(1, SecretCode::MAX_GUESSES) as $n) {
            array_push($start, [1, 3000 + $n], [0, 3000 + $n]);
        }
        $end = $this->code($start);
        $this->assertSame([true, null], [$end['over'], $end['winner']]);
    }

    public function test_the_page_never_says_the_other_number(): void
    {
        $this->withCookie(DuelController::COOKIE, self::LUCAS)->post('/codigo-secreto', ['name' => 'Lucas']);
        $duel = Duel::sole();
        $this->withCookie(DuelController::COOKIE, self::MARTA)->post("/codigo-secreto/{$duel->code}/aceptar", ['name' => 'Marta']);
        $play = fn (string $who, int $number) => $this->web($who, 'POST', "/codigo-secreto/{$duel->code}/jugar", ['cell' => $number])->assertOk();

        $play(self::MARTA, 7391)->assertJson(['hiding' => true, 'turn' => 0, 'secrets' => [null, '7391']]);
        $seen = $this->web(self::LUCAS, 'GET', "/codigo-secreto/{$duel->code}/estado?v=0");
        $this->assertStringNotContainsString('7391', $seen->getContent());
        $page = $this->withCookie(DuelController::COOKIE, self::LUCAS)->get("/codigo-secreto/{$duel->code}")->assertOk()->assertSee('data-key="send"', false);
        $this->assertStringNotContainsString('7391', $page->getContent());

        $play(self::LUCAS, 58)->assertJson(['hiding' => false, 'secrets' => ['0058', null]]);
        $play(self::MARTA, 5800)->assertJson(['tries' => [[], [['5800', '🟡🟡🟡🟡']]], 'secrets' => [null, '7391']]);
        $play(self::LUCAS, 7391)->assertJson(['status' => 'finished', 'winner' => 0, 'secrets' => ['0058', '7391']]);
        $this->web(self::LUCAS, 'POST', "/codigo-secreto/{$duel->code}/jugar", ['cell' => 10000])->assertUnprocessable();
        $this->web(self::LUCAS, 'POST', "/codigo-secreto/{$duel->code}/revancha")->assertJson(['hiding' => true, 'turn' => 1, 'secrets' => [null, null]]);
    }

    public function test_the_secret_code_keypad_on_telegram(): void
    {
        $this->player('Beto', ['wa_id' => null, 'telegram_id' => '801']);
        $this->tgSay('código secreto');
        $duel = Duel::sole();
        $this->tgSay("/start d-{$duel->code}", 801);
        $ana = $this->sent('sendMessage');
        $this->assertSame([["DUELO {$duel->code} ZUMBIDO"]], array_map(fn ($row) => array_column($row, 'callback_data'), end($ana)['reply_markup']['inline_keyboard'])); // no le toca: sin teclado
        $type = function (string $number, int $who) use ($duel) {
            foreach (str_split($number) as $digit) {
                $this->tap($duel, $digit, $who);
            }
        };
        $last = function (int $who = 801) {
            $all = array_filter($this->tg->calls, fn ($c) => in_array($c['method'], ['sendMessage', 'editMessageText'], true) && (string) $c['chat_id'] === (string) $who);

            return end($all);
        };

        $version = $duel->refresh()->version;
        $type('123', 801);
        $this->tap($duel, SecretCode::SEND, 801); // faltan cifras
        $this->tap($duel, 5); // Ana toca sin que le toque
        $this->assertSame([null, '123', $version], [$duel->refresh()->state['secrets'][1], $duel->state['draft'], $duel->version]);
        $this->assertStringContainsString('👉 1 2 3 _', $last()['text']);
        $this->tap($duel, SecretCode::ERASE, 801);
        $type('45', 801);
        $this->assertSame(['⌫ Borrar', '✅ Listo'], array_column($last()['reply_markup']['inline_keyboard'][2], 'text'));
        $this->tap($duel, SecretCode::SEND, 801);
        $this->assertSame('1245', $duel->refresh()->state['secrets'][1]);
        $this->assertStringContainsString('Tu número: <b>1245</b>', $last()['text']);
        $this->assertStringContainsString('Elegí el número que vas a esconder', $last(800)['text']);
        $this->assertStringNotContainsString('1245', $last(800)['text']);

        $type('0007', 800);
        $this->tap($duel, SecretCode::SEND);
        $type('0007', 801);
        $this->tap($duel, SecretCode::SEND, 801);
        $this->assertStringContainsString('<b>Beto</b> ya descubrió tu número', $last(800)['text']);
        $this->assertStringContainsString("0007  🟢🟢🟢🟢", $last(800)['text']);
        $type('1240', 800);
        $this->tap($duel, SecretCode::SEND);
        $this->assertSame(['finished', 1], [$duel->refresh()->status, $duel->state['winner']]);
        $this->assertStringContainsString('El de Beto: <b>1245</b>', $last(800)['text']);
        $this->assertStringContainsString('al Código secreto', $this->sent('sendAnimation')[0]['caption']);
    }

    public function test_every_game_has_its_page_texts_and_help(): void
    {
        $keys = ['created', 'invite', 'invite_telegram', 'board', 'your_turn', 'result', 'result_streak', 'welcome', 'alias_ok', 'whatsapp', 'help'];
        foreach (Duels::GAMES as $code => $rules) {
            $this->get("/$code")->assertOk()->assertSee($rules::NAME);
            $this->get('/')->assertSee(route('duels.create', $code));
            $this->get('/duelos')->assertOk()->assertSee(route('duels.create', $code));
            foreach ([...array_map(fn ($key) => $rules::TEXTS.$key, $keys), 'btn_'.strtolower($rules::COMMAND)] as $key) {
                $this->assertNotEmpty(config("bot_texts.$key"), $key);
            }
            $this->assertSame($code, DuelTable::wanted($rules::COMMAND));
        }
        $this->tgSay('/ayuda');
        $this->assertStringContainsString('<b>SECRETO</b>', $this->tg->last()['text']);
    }

    public function test_only_the_duel_games_have_pages(): void
    {
        foreach (['/ajedrez', '/ajedrez/ABCDEFGH', '/ajedrez/ABCDEFGH/estado'] as $path) {
            $this->get($path)->assertNotFound();
        }
        $this->get('/webhook/whatsapp')->assertForbidden();
    }

    public function test_telegram_offers_a_duel_after_any_game(): void
    {
        $keys = fn (OutboundMessage $m) => [...array_column($m->buttons, 'id'), ...array_column(array_merge([], ...$m->board), 'id')];
        $texts = app(BotTexts::class);
        $this->assertSame(['DUELO', 'RANKING TELEGRAM', 'LIGAS'], array_keys(TelegramRanking::finishedButtons($texts)));
        foreach (['ColorTubes', 'LightsOut', 'LittlePath', 'Minesweeper', 'PhotoFlash', 'PuzzleFlow'] as $class) {
            $code = file_get_contents(app_path("Telegram/$class.php"));
            $this->assertStringContainsString('TelegramRanking::finishedButtons(', $code, $class);
        }

        $challenge = $this->challengeOn('2026-11-30');
        $this->finished($this->ana, $challenge, 80, '2026-11-30 09:00');
        foreach (['JUGAR', 'RANKING', 'RANKING TELEGRAM'] as $command) {
            $this->tgSay($command);
            $this->assertContains('DUELO', array_column(array_merge(...$this->tg->last()['reply_markup']['inline_keyboard']), 'callback_data'), $command);
        }

        // Un juego extra que ya jugó.
        MinesGame::whereDate('game_day', '2026-11-30')->sole()->plays()
            ->create(['user_id' => $this->ana->id, 'status' => 'won', 'score' => 90, 'finished_at' => now(), 'opened' => [], 'flags' => []]);
        $this->tgSay('buscaminas');
        $this->assertSame([['DUELO']], array_map(fn ($row) => array_column($row, 'callback_data'), $this->tg->last()['reply_markup']['inline_keyboard']));

        // En WhatsApp el resumen y el ranking no suman botones.
        $wa = $this->player('Dani', ['wa_id' => '5491155556666'])->refresh();
        $summary = app(ResultsSummary::class);
        $message = $summary->message($challenge, $wa, $summary->sharedContent($challenge));
        $this->assertContains('DUELO', $keys($message));
        $this->assertStringNotContainsString('DUELO', json_encode($message->toCloudApi('1')));
    }

    public function test_which_words_start_a_duel(): void
    {
        foreach (['TATETI' => 'tateti', 'ta te ti' => 'tateti', 'minas' => 'buscaminas', 'Buscaminas 1 vs 1' => 'buscaminas', 'duelo' => '',
            '4 en línea' => 'cuatro-en-linea', 'Cuatro' => 'cuatro-en-linea', 'CUATRO EN RAYA' => 'cuatro-en-linea', 'secreto' => 'codigo-secreto',
            'Código secreto' => 'codigo-secreto', 'reversi' => 'reversi',
            'buscaminas' => null, 'mina 3 4' => null, 'jugar' => null, '4' => null, 'codigo' => null, '4 en 1' => null] as $text => $game) {
            $this->assertSame($game, DuelTable::wanted($text), $text);
        }
        $this->tgSay('duelo');
        $this->assertSame([['TATETI', 'MINAS'], ['CUATRO', 'SECRETO'], ['REVERSI']],
            array_map(fn ($row) => array_column($row, 'callback_data'), $this->tg->last()['reply_markup']['inline_keyboard']));
        $this->tgSay('buscaminas');
        $this->assertSame(0, Duel::count());
    }
}

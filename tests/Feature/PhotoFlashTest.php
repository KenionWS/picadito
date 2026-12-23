<?php

namespace Tests\Feature;

use App\Bot\BotUi;
use App\Games\DailyNoticeSender;
use App\Models\PhotoGame;
use App\Models\PhotoPlay;
use App\Models\User;
use App\Support\Settings;
use App\Telegram\TelegramBot;
use App\Telegram\TelegramClient;
use App\Telegram\TelegramException;
use App\Telegram\TelegramRanking;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeTelegramClient;

/** Foto flash: el extra de Telegram. */
class PhotoFlashTest extends BotTestCase
{
    private FakeTelegramClient $tg;

    private int $updateId = 0;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['telegram.token' => '123:X']);
        $this->tg = new FakeTelegramClient;
        $this->app->instance(TelegramClient::class, $this->tg);
        app(Settings::class)->set('telegram_bot_username', 'bocho_test_bot');
        app(Settings::class)->set('whatsapp_new_players', true); // estos jugadores de prueba no tienen partidas
        $this->user = $this->player('Ana', ['wa_id' => null, 'telegram_id' => '800']);
    }

    private function photo(): PhotoGame
    {
        return PhotoGame::create(['image' => fake()->unique()->regexify('[a-z]{40}').'.jpg', 'questions' => array_map(
            fn ($n) => ['text' => "Pregunta $n", 'options' => ['Rojo', 'Azul', 'Verde', 'Negro'], 'answer' => 1], range(1, 5))]);
    }

    private function tgSend(string $text, bool $button = false): void
    {
        $from = ['id' => 800, 'first_name' => 'Ana'];
        $message = ['message_id' => 1, 'chat' => ['id' => 800, 'type' => 'private'], 'from' => $from, 'text' => $text];
        $this->postJson('/webhook/telegram', ['update_id' => ++$this->updateId] + ($button
            ? ['callback_query' => ['id' => 'c', 'from' => $from, 'data' => $text, 'message' => $message]]
            : ['message' => $message]), ['X-Telegram-Bot-Api-Secret-Token' => TelegramBot::webhookSecret()])->assertOk();
    }

    private function tap(string $id): void
    {
        $this->tgSend($id, true);
    }

    public function test_full_game_shows_the_photo_once_and_deletes_it(): void
    {
        $game = $this->photo();
        $this->tgSend('/foto');
        $this->assertStringContainsString('una sola vez', $this->tg->last()['text']);

        $this->tap('FOTO VER');
        $photo = $this->tg->last();
        $photoId = count($this->tg->calls);
        $this->assertSame(['sendPhoto', true, $game->imageUrl()], [$photo['method'], $photo['protect_content'], $photo['photo']]);
        $this->assertSame("FOTO LISTO {$game->id}", $photo['reply_markup']['inline_keyboard'][0][0]['callback_data']);

        $this->travel(10)->seconds();
        $this->tap("FOTO LISTO {$game->id}");
        $delete = $this->tg->calls[$photoId];
        $this->assertSame(['deleteMessage', '800', $photoId], [$delete['method'], $delete['chat_id'], $delete['message_id']]);
        $this->assertStringContainsString('Pregunta 1', $this->tg->last()['text']);
        $this->assertCount(4, $this->tg->last()['reply_markup']['inline_keyboard']);

        // Volver a entrar no muestra la foto de nuevo, y un botón viejo no cambia nada.
        $this->tap('FOTO VER');
        $this->assertStringContainsString('Pregunta 1', $this->tg->last()['text']);
        $this->tap("FOTO {$game->id} 0 0");
        $this->assertStringContainsString('No: <b>Azul</b>', $this->tg->last()['text']);
        $this->tap("FOTO {$game->id} 0 1");
        $this->assertSame([0], PhotoPlay::sole()->answers);

        foreach (range(1, 4) as $n) {
            $this->tap("FOTO {$game->id} $n 1");
        }
        $this->assertStringContainsString('4 de 5', $this->tg->last()['text']);
        $play = PhotoPlay::sole();
        $this->assertSame(['finished', 80, 10], [$play->status, $play->score, $play->seconds]);
        $this->assertCount(1, array_filter($this->tg->calls, fn ($c) => $c['method'] === 'sendPhoto'));

        // Es un extra: ni partidas ni racha.
        $this->assertSame([0, 0], [$this->user->plays()->count(), $this->user->refresh()->current_streak]);
        $this->tgSend('foto');
        $this->assertStringContainsString('Ya jugaste esta foto: 80', $this->tg->last()['text']);
        $this->assertSame([], app(BotUi::class)->extraButton($this->user));
    }

    public function test_telegram_ranking_adds_up_every_telegram_game(): void
    {
        $ranking = app(TelegramRanking::class);
        $beto = $this->player('Beto', ['wa_id' => null, 'telegram_id' => '801']);
        $caro = $this->player('Caro', ['wa_id' => null, 'telegram_id' => '802']);
        $ranking->record($beto, 'photo', '2026-11-30', 60);
        $ranking->record($beto, 'photo', '2026-11-30', 100);    // vale la primera
        $ranking->record($beto, 'otro', '2026-11-30', 40);      // un juego que todavía no existe
        $ranking->record($caro, 'photo', '2026-11-29', 100);    // la semana pasada
        $ranking->record($this->player('Test', ['is_test' => true]), 'photo', '2026-11-30', 100);

        $game = $this->photo();
        $this->tap('FOTO VER');
        $this->tap("FOTO LISTO {$game->id}");
        foreach (range(0, 4) as $n) {
            $this->tap("FOTO {$game->id} $n 1");
        }
        $end = $this->tg->last();
        $this->assertStringContainsString("🥇 Ana · 100 👈\n🥇 Beto · 100", $end['text']);
        $this->assertSame(['DUELO', 'RANKING TELEGRAM', 'LIGAS'], array_column(array_merge(...$end['reply_markup']['inline_keyboard']), 'callback_data'));

        $this->travelToBa('2026-12-01 12:00');
        $ranking->record($beto, 'photo', '2026-12-01', 20);
        $this->tgSend('/jugar');
        $this->tgSend('/ranking_telegram');
        $this->assertStringContainsString("<b>Hoy</b>\n🥇 Beto · 20\n\n<b>Semana</b> (30/11 al 06/12)\n🥇 Beto · 120\n🥈 Ana · 100 👈", $this->tg->last()['text']);
        $this->assertStringNotContainsString('Caro', $this->tg->last()['text']);
        $this->tap('RANKING TELEGRAM');
        $this->assertSame(0, $this->user->plays()->sole()->moves()->count());

        // Por WhatsApp manda a Telegram, y en el admin se ve completo.
        $wa = $this->player('Dani');
        $this->say($wa->wa_id, 'ranking telegram');
        $this->assertStringContainsString('start=r-', last($this->wa->bodies($wa->wa_id)));
        $this->actingAs($this->admin, 'admin')->get('/admin/estadisticas')->assertOk()->assertSee('Extras: ranking semanal')->assertSee('120');

        // Al unir cuentas, los puntos pasan sin repetir juego y día.
        $ranking->record($wa, 'photo', '2026-12-01', 80);
        preg_match('/start=(r-\w+)/', last($this->wa->bodies($wa->wa_id)), $m);
        $this->postJson('/webhook/telegram', ['update_id' => 999, 'message' => ['message_id' => 1, 'chat' => ['id' => 801, 'type' => 'private'],
            'from' => ['id' => 801, 'first_name' => 'B'], 'text' => '/start '.$m[1]]], ['X-Telegram-Bot-Api-Secret-Token' => TelegramBot::webhookSecret()])->assertOk();
        $this->assertNull(User::find($beto->id));
        $this->assertSame(180, $ranking->week('2026-12-01')->firstWhere('user_id', $wa->id)->points);
    }

    public function test_admin_button_announces_the_photo_only_on_telegram(): void
    {
        $this->actingAs($this->admin, 'admin');
        $game = $this->photo();
        $both = $this->player('Beto', ['telegram_id' => '801', 'last_inbound_at' => now()]);
        $this->player('SoloWa', ['last_inbound_at' => now()]);
        $this->player('Bloqueo', ['telegram_id' => '802', 'telegram_blocked' => true, 'last_inbound_at' => now()]);
        $this->player('SinAvisos', ['telegram_id' => '803', 'notify_daily' => false]);
        $this->player('Test', ['telegram_id' => '804', 'is_test' => true]);
        $played = $this->player('YaJugo', ['telegram_id' => '805']);
        $this->get('/admin/fotos')->assertOk()->assertSee('0 avisados hoy · 3 por avisar');
        $this->assertNull($game->refresh()->game_day); // mirar la pantalla no la saca de la fila

        $game->update(['game_day' => '2026-11-30']);
        PhotoPlay::create(['photo_game_id' => $game->id, 'user_id' => $played->id, 'shown_at' => now(), 'answers' => []]);
        $this->post('/admin/fotos/aviso')->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/admin/fotos/aviso');

        $this->assertSame(['800', $both->telegram_id], array_column($this->tg->calls, 'chat_id'));
        $this->assertCount(0, $this->wa->sent);
        $this->assertSame('FOTO', $this->tg->last()['reply_markup']['inline_keyboard'][0][0]['callback_data']);
        $this->get('/admin/fotos')->assertSee('2 avisados hoy · 0 por avisar');

        $this->tap('FOTO');
        $this->assertStringContainsString('una sola vez', $this->tg->last()['text']);
    }

    public function test_used_photos_can_be_played_again(): void
    {
        $this->actingAs($this->admin, 'admin');
        $disk = Storage::disk('local');
        [$unplayed, $played, $queued] = [$this->photo(), $this->photo(), $this->photo()];
        $unplayed->update(['game_day' => '2026-11-29']);
        $played->update(['game_day' => '2026-11-28']);
        PhotoPlay::create(['photo_game_id' => $played->id, 'user_id' => $this->user->id, 'status' => 'finished', 'score' => 60, 'answers' => []]);

        // Sin partidas, se mueve la misma.
        $this->post("/admin/fotos/{$unplayed->id}/hoy")->assertSessionHasNoErrors();
        $this->assertSame('2026-11-30', $unplayed->refresh()->game_day->toDateString());
        $this->post("/admin/fotos/{$unplayed->id}/fila")->assertSessionHasErrors('reuse');

        // Ya jugada: sin el archivo no se puede y no cambia nada; con el archivo sale una copia.
        $this->post("/admin/fotos/{$played->id}/hoy")->assertSessionHasErrors('reuse');
        $this->assertNotNull($unplayed->refresh()->game_day);
        $disk->put('fotos/'.$played->image, 'x');
        $this->post("/admin/fotos/{$played->id}/hoy")->assertSessionHasNoErrors();
        $today = PhotoGame::whereDate('game_day', '2026-11-30')->sole();
        $this->assertNull($unplayed->refresh()->game_day);
        $this->assertSame('2026-11-28', $played->refresh()->game_day->toDateString());
        $this->assertNotSame($played->image, $today->image);
        $disk->assertExists('fotos/'.$today->image);

        // Quien la jugó aquel día puede jugarla de nuevo, y empezada ya no se cambia.
        $this->tap('FOTO VER');
        $this->assertSame($today->imageUrl(), $this->tg->last()['photo']);
        $this->post("/admin/fotos/{$queued->id}/hoy")->assertSessionHasErrors('reuse');

        $this->post("/admin/fotos/{$played->id}/fila")->assertSessionHasNoErrors();
        $this->get('/admin/fotos')->assertOk()->assertSee('en la fila (3)')->assertSee('A la fila');
    }

    public function test_looking_too_long_costs_points_and_the_cron_removes_forgotten_photos(): void
    {
        $game = $this->photo();
        $this->tap('FOTO VER');
        $this->travel(20)->seconds();
        $this->artisan('photos:expire');
        $this->assertSame('watching', PhotoPlay::sole()->status);

        $this->travel(50)->seconds();
        $this->artisan('photos:expire')->assertSuccessful();
        $this->artisan('photos:expire')->assertSuccessful();
        $this->assertSame(['sendPhoto', 'deleteMessage', 'sendMessage'], array_column($this->tg->calls, 'method'));
        $this->assertStringContainsString('−40 puntos', $this->tg->last()['text']);

        foreach (range(0, 4) as $n) {
            $this->tap("FOTO {$game->id} $n 1");
        }
        $this->assertSame(60, PhotoPlay::sole()->score);
    }

    public function test_photos_forgotten_for_hours_are_removed_in_silence(): void
    {
        $this->photo();
        $this->tap('FOTO VER');
        $this->travel(5)->hours();
        $this->artisan('photos:expire')->assertSuccessful();
        $this->assertSame('deleteMessage', $this->tg->last()['method']);
        $this->assertSame('answering', PhotoPlay::sole()->status);
    }

    public function test_photos_go_in_order_and_take_turns_with_the_other_games(): void
    {
        [$first, $second] = [$this->photo(), $this->photo()];
        $this->tap('FOTO VER');
        $this->assertSame('2026-11-30', $first->refresh()->game_day->toDateString());
        $this->assertNull($second->refresh()->game_day);

        // Se turna con los otros, que sin fotos siguen la ronda entre ellos.
        $this->travelToBa('2026-12-01 12:00');
        $this->tgSend('/foto');
        $this->assertStringContainsString('Hoy no toca', $this->tg->last()['text']);
        $this->assertSame('BUSCAMINAS', $this->tg->last()['reply_markup']['inline_keyboard'][0][0]['callback_data']);
        $this->assertNull($second->refresh()->game_day);

        $this->travelToBa('2026-12-02 12:00');
        $this->tgSend('/extra');
        $this->assertStringContainsString('Apagá las luces', $this->tg->last()['text']);

        $this->travelToBa('2026-12-03 12:00');
        $this->tgSend('/extra');
        $this->assertStringContainsString('Tubos de colores', $this->tg->last()['text']);

        $this->travelToBa('2026-12-04 12:00');
        $this->tgSend('/extra');
        $this->assertStringContainsString('Palabra en común', $this->tg->last()['text']);

        $this->travelToBa('2026-12-05 12:00');
        $this->tgSend('/extra');
        $this->assertStringContainsString('¿Quién miente?', $this->tg->last()['text']);

        $this->travelToBa('2026-12-06 12:00'); // de Foto de cerca no hay ninguna cargada
        $this->tgSend('/extra');
        $this->assertStringContainsString('El caminito', $this->tg->last()['text']);

        $this->travelToBa('2026-12-07 12:00');
        $this->tgSend('/extra');
        $this->assertStringContainsString('una sola vez', $this->tg->last()['text']);
        $this->assertSame('2026-12-07', $second->refresh()->game_day->toDateString());

        // Si un día nadie entra, sigue donde había quedado.
        foreach (['2026-12-08' => 'Buscaminas', '2026-12-09' => 'Apagá las luces', '2026-12-10' => 'Tubos de colores', '2026-12-11' => 'Palabra en común'] as $day => $name) {
            $this->travelToBa($day.' 12:00');
            $this->tgSend('/extra');
            $this->assertStringContainsString($name, $this->tg->last()['text']);
        }
    }

    public function test_failed_photo_can_be_tried_again(): void
    {
        $this->photo();
        $this->tg->fail = new TelegramException('Telegram respondió 400', ['code' => 400, 'description' => 'failed to get HTTP URL content']);
        $this->tap('FOTO VER');
        $this->assertSame(0, PhotoPlay::count());
        $this->tg->fail = null;
        $this->tap('FOTO VER');
        $this->assertSame('sendPhoto', $this->tg->last()['method']);
    }

    public function test_photo_button_does_not_count_as_a_move_and_whatsapp_gets_the_telegram_link(): void
    {
        $this->photo();
        $this->tgSend('/jugar');
        $this->tap('FOTO');
        $this->assertStringContainsString('Foto flash', $this->tg->last()['text']);
        $this->assertSame(0, $this->user->plays()->sole()->moves()->count());

        $wa = $this->player('Beto');
        $this->assertSame([], app(BotUi::class)->extraButton($wa));
        $this->say($wa->wa_id, 'foto');
        $this->assertStringContainsString('entrás directo al juego', last($this->wa->bodies($wa->wa_id)));
        $this->assertStringContainsString('start=e-', last($this->wa->bodies($wa->wa_id)));

        $challenge = $this->challengeOn('2026-12-01');
        $sender = app(DailyNoticeSender::class);
        $this->assertStringContainsString('En Telegram se vienen', $sender->message($challenge, $wa)->body);
        $this->assertStringNotContainsString('En Telegram se vienen', $sender->message($challenge, $this->user)->body);
        $this->assertSame(['JUGAR', 'FOTO'], array_column($sender->message($challenge, $this->user)->buttons, 'id'));
    }

    public function test_written_answers(): void
    {
        $answers = [['answer' => 'Rojo'], ['answer' => '3'], ['answer' => 'Un perro'], ['answer' => 'Bicicleta', 'aliases' => ['bici']], ['answer' => 'Azul']];
        $game = PhotoGame::create(['image' => 'a.jpg', 'questions' => array_map(fn ($a) => ['text' => '¿Qué había?', 'aliases' => []] + $a, $answers)]);
        $game->update(['questions' => array_map(fn ($a) => $a + ['text' => '¿Qué había?'], $answers)]);
        $this->tap('FOTO VER');
        $this->tap("FOTO LISTO {$game->id}");
        $this->assertStringContainsString('Escribí tu respuesta', $this->tg->last()['text']);
        $this->assertArrayNotHasKey('reply_markup', $this->tg->last());

        $this->tgSend('roja');
        $this->assertStringContainsString('¡Bien!', $this->tg->last()['text']);
        $this->tgSend('ayuda'); // un comando no es una respuesta
        $this->assertCount(1, PhotoPlay::sole()->answers);
        $this->tgSend('eran tres');
        $this->tgSend('el gato');
        $this->assertStringContainsString('No: <b>Un perro</b>', $this->tg->last()['text']);
        $this->tgSend('/jugar'); // se va al juego del día y vuelve
        $this->tgSend('A E O R S');
        $this->assertCount(3, PhotoPlay::sole()->answers);
        $this->tgSend('/foto');
        $this->tgSend('la bici');
        $this->tgSend('azules');

        $this->assertSame(['finished', 80], [PhotoPlay::sole()->status, PhotoPlay::sole()->score]);
        $this->assertSame('idle', $this->user->session()->first()->state);
        $this->tgSend('rojo');
        $this->assertCount(5, PhotoPlay::sole()->answers);
    }

    public function test_written_questions_do_not_interrupt_the_daily_game(): void
    {
        PhotoGame::create(['image' => 'a.jpg', 'questions' => [['text' => '¿Color?', 'answer' => 'Rojo'], ['text' => '¿Otro?', 'answer' => 'Azul']]]);
        $this->tap('FOTO VER');
        $this->tgSend('/jugar');
        $this->travel(70)->seconds();
        $this->artisan('photos:expire')->assertSuccessful();
        $this->assertSame('FOTO', $this->tg->last()['reply_markup']['inline_keyboard'][0][0]['callback_data']);
        $this->assertSame('in_game', $this->user->session()->first()->state);
        $this->tap('FOTO');
        $this->assertStringContainsString('1/2', $this->tg->last()['text']);

        $this->travelToBa('2026-12-01 12:00'); // al otro día ya no espera esa respuesta
        $this->tgSend('rojo');
        $this->assertSame([], PhotoPlay::sole()->answers);
    }

    public function test_admin_loads_photos_with_written_answers(): void
    {
        $form = ['mode' => 'written', 'image' => UploadedFile::fake()->image('a.png', 300, 200),
            'questions' => array_fill(0, 5, ['text' => '¿Color?', 'written' => ' Rojo ', 'aliases' => 'bordó, colorado,'])];
        $this->actingAs($this->admin, 'admin')->post('/admin/fotos', $form)->assertRedirect('/admin/fotos');
        $photo = PhotoGame::sole();
        $this->assertSame(['text' => '¿Color?', 'answer' => 'Rojo', 'aliases' => ['bordó', 'colorado']], $photo->questions[0]);
        $this->get("/admin/fotos/{$photo->id}")->assertOk()->assertSee('bordó, colorado');
        $this->get('/admin/fotos')->assertOk()->assertSee('Escribiendo')->assertSee('Sale el 30/11');
        $form['questions'][2]['written'] = '';
        $this->put("/admin/fotos/{$photo->id}", $form)->assertSessionHasErrors('questions.2.written');
    }

    public function test_admin_loads_edits_and_deletes_photos(): void
    {
        $form = fn (array $extra = []) => $extra + ['questions' => array_fill(0, 5, ['text' => '¿Color?', 'options' => ['Rojo', '', 'Azul', ''], 'answer' => 2])];
        $this->actingAs($this->admin, 'admin')->get('/admin/fotos')->assertOk()->assertSee('No hay fotos');
        $this->get('/admin/fotos/nueva')->assertOk();
        $this->post('/admin/fotos', $form())->assertSessionHasErrors('image');
        $this->post('/admin/fotos', $form(['image' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')]))->assertSessionHasErrors('image');

        $this->post('/admin/fotos', $form(['image' => UploadedFile::fake()->image('grande.png', 3000, 1500)]))->assertRedirect('/admin/fotos');
        $photo = PhotoGame::sole();
        $this->assertSame(['text' => '¿Color?', 'options' => ['Rojo', 'Azul'], 'answer' => 1], $photo->questions[0]);
        [$width, $height] = getimagesize(Storage::disk('local')->path('fotos/'.$photo->image));
        $this->assertSame([1280, 640], [$width, $height]);
        $this->get($photo->imageUrl())->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get('/foto/'.str_repeat('a', 40).'.jpg')->assertNotFound();

        $this->get('/admin/fotos')->assertOk()->assertSee('en la fila (1)');
        $this->get("/admin/fotos/{$photo->id}")->assertOk()->assertSee('Azul');
        $bad = $form();
        $bad['questions'][3]['answer'] = 1; // la vacía
        $this->put("/admin/fotos/{$photo->id}", $bad)->assertSessionHasErrors('questions');

        $play = PhotoPlay::create(['photo_game_id' => $photo->id, 'user_id' => $this->user->id, 'answers' => []]);
        $this->put("/admin/fotos/{$photo->id}", $form())->assertSessionHasErrors('questions');
        $this->delete("/admin/fotos/{$photo->id}")->assertSessionHasErrors('questions');
        $play->delete();
        $this->delete("/admin/fotos/{$photo->id}")->assertRedirect('/admin/fotos');
        Storage::disk('local')->assertMissing('fotos/'.$photo->image);
    }
}

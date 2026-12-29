<?php

namespace Tests\Feature;

use App\Admin\MessageUsage;
use App\Admin\Statistics;
use App\Bot\BotUi;
use App\Games\ResultsSummary;
use App\Jobs\ProcessInboundMessage;
use App\Jobs\SendResultsBroadcast;
use App\Models\DailyNotice;
use App\Models\LightsGame;
use App\Models\Message;
use App\Models\Play;
use App\Models\ResultsBroadcast;
use App\Models\User;
use App\Support\Settings;
use App\Telegram\HttpTelegramClient;
use App\Telegram\LightsBoard;
use App\Telegram\TelegramBot;
use App\Telegram\TelegramClient;
use App\Telegram\TelegramException;
use App\Telegram\TelegramFormat;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeTelegramClient;

/** Telegram al lado de WhatsApp: misma cuenta, mismo ranking. */
class TelegramTest extends BotTestCase
{
    private FakeTelegramClient $tg;

    private int $updateId = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['telegram.token' => '123:SECRETO']);
        $this->tg = new FakeTelegramClient;
        $this->app->instance(TelegramClient::class, $this->tg);
        app(Settings::class)->set('telegram_bot_username', 'bocho_test_bot');
        app(Settings::class)->set('whatsapp_new_players', true); // estos jugadores de prueba no tienen partidas
    }

    private function update(array $update, ?string $secret = null): TestResponse
    {
        return $this->postJson('/webhook/telegram', $update + ['update_id' => ++$this->updateId],
            ['X-Telegram-Bot-Api-Secret-Token' => $secret ?? TelegramBot::webhookSecret()]);
    }

    private function tgSay(int $from, string $text, string $name = 'Ana'): TestResponse
    {
        return $this->update(['message' => ['message_id' => 1, 'chat' => ['id' => $from, 'type' => 'private'],
            'from' => ['id' => $from, 'is_bot' => false, 'first_name' => $name], 'text' => $text]]);
    }

    private function tgPress(int $from, string $data, string $title): TestResponse
    {
        return $this->update(['callback_query' => ['id' => 'cb9', 'from' => ['id' => $from, 'first_name' => 'Ana'], 'data' => $data,
            'message' => ['message_id' => 1, 'chat' => ['id' => $from, 'type' => 'private'],
                'reply_markup' => ['inline_keyboard' => [[['text' => $title, 'callback_data' => $data]]]]]]]);
    }

    /** Pide el link por WhatsApp y devuelve lo que va después de ?start= */
    private function askLink(User $user): string
    {
        $this->say($user->wa_id, 'telegram');
        $this->assertSame(1, preg_match('/t\.me\/bocho_test_bot\?start=(u-\w{40})/', last($this->wa->bodies($user->wa_id)), $m));

        return $m[1];
    }

    public function test_new_player_signs_up_and_plays_from_telegram(): void
    {
        $this->tgSay(700, '/start')->assertOk();
        $this->assertSame('sendSticker', $this->tg->calls[0]['method']);
        $this->assertStringContainsString('<b>Bocho</b>', $this->tg->last()['text']);
        $this->assertSame('HTML', $this->tg->last()['parse_mode']);
        $this->assertSame('ARRANCO', $this->tg->last()['reply_markup']['inline_keyboard'][0][0]['callback_data']);

        $this->tgPress(700, 'ARRANCO', 'Arranco')->assertExactJson(['method' => 'answerCallbackQuery', 'callback_query_id' => 'cb9']);
        $this->assertStringContainsString('nombre de perfil', $this->tg->last()['text']);
        $this->tgSay(700, 'Anita');

        $user = User::where('telegram_id', '700')->sole();
        $this->assertSame(['Anita', 'active', null], [$user->alias, $user->status, $user->wa_id]);
        $this->assertSame('in_progress', $user->plays()->sole()->status);
        $this->assertCount(0, $this->wa->sent);
        $this->assertSame(['telegram'], Message::where('user_id', $user->id)->distinct()->pluck('channel')->all());
        $this->assertSame('Arranco', Message::where('type', 'button_reply')->sole()->body);

        // Un /comando no gasta una jugada; un texto, sí.
        $this->tgSay(700, '/ranking');
        $this->tgSay(700, '/jugar');
        $this->assertSame(0, $user->plays()->sole()->moves()->count());
        $this->tgSay(700, 'A E O R S');
        $this->assertSame(1, $user->plays()->sole()->moves()->count());
    }

    public function test_webhook_rejects_wrong_secret_and_ignores_duplicates_and_groups(): void
    {
        $this->update(['message' => ['text' => 'hola']], 'otra')->assertStatus(401);
        config(['telegram.token' => null]);
        $this->update(['message' => ['text' => 'hola']])->assertStatus(401); // sin token queda apagado
        config(['telegram.token' => '123:SECRETO']);

        $this->tgSay(701, 'hola');
        $sent = count($this->tg->calls);
        $this->updateId--;
        $this->tgSay(701, 'hola')->assertOk();
        $this->assertCount($sent, $this->tg->calls);

        $this->update(['message' => ['chat' => ['id' => -5, 'type' => 'group'], 'from' => ['id' => 702, 'first_name' => 'G'], 'text' => 'hola']])->assertOk();
        $this->update(['edited_message' => ['text' => 'x']])->assertOk();
        $this->assertSame(1, User::count());
    }

    public function test_whatsapp_player_moves_to_telegram_keeping_the_account(): void
    {
        $user = $this->player('Beto', ['current_streak' => 4]);
        $start = $this->askLink($user);

        $this->tgSay(710, '/start '.$start, 'Alberto');
        $this->assertStringContainsString('<b>Beto</b>', $this->tg->last()['text']);

        $user->refresh();
        $this->assertSame(['710', null, 4, 'Beto'], [$user->telegram_id, $user->telegram_link_token, $user->current_streak, $user->alias]);
        $this->assertSame(1, User::count());
        $this->assertSame('telegram', $user->channel());
        $this->assertStringNotContainsString(substr($start, 2), json_encode(Message::where('channel', 'telegram')->get()));

        // El link sirve una sola vez: otra persona que lo tenga no entra a la cuenta.
        $this->tgSay(711, '/start '.$start, 'Intruso');
        $this->assertStringContainsString('ya se usó', $this->tg->last()['text']);
        $this->assertSame('710', $user->refresh()->telegram_id);

        // Si escribe por WhatsApp se le contesta por WhatsApp.
        $before = count($this->tg->calls);
        $this->say($user->wa_id, 'RACHA');
        $this->assertStringContainsString('Racha actual: 4', last($this->wa->bodies($user->wa_id)));
        $this->assertCount($before, $this->tg->calls);
    }

    public function test_ranking_button_takes_whatsapp_players_to_telegram(): void
    {
        $ui = app(BotUi::class);
        $user = $this->player('Rita');
        $this->finished($user, $this->challengeOn('2026-11-30'), 90, '2026-11-30 09:00');
        $this->assertSame(['TELEGRAM RANKING' => 'Ranking en Telegram'], $ui->rankingButton($user));

        $this->press($user->wa_id, 'TELEGRAM RANKING', 'Ranking en Telegram');
        $this->assertSame(1, preg_match('/start=(r-\w{40})/', last($this->wa->bodies($user->wa_id)), $m));
        $this->tgSay(715, '/start '.$m[1]);
        [$linked, $ranking] = $this->tg->texts();
        $this->assertStringContainsString('Rita', $linked);
        $this->assertStringContainsString('Ranking de hoy', $ranking);
        $this->assertStringContainsString('Rita · 90', $ranking);
        $this->assertSame(['RANKING' => 'Ranking'], $ui->rankingButton($user->refresh()));

        // En WhatsApp, el botón viejo y RANKING escrito mandan al de allá, salvo que se apague en Configuración.
        $this->press($user->wa_id, 'TELEGRAM RANKING', 'Ranking en Telegram');
        $this->assertStringContainsString('?start=ranking', last($this->wa->bodies($user->wa_id)));
        $this->tgSay(715, '/start ranking');
        $this->assertStringContainsString('Rita · 90', $this->tg->last()['text']);
        $this->say($user->wa_id, 'RANKING');
        $this->assertStringContainsString('?start=ranking', last($this->wa->bodies($user->wa_id)));
        app(Settings::class)->set('telegram_invite_enabled', false);
        $this->say($user->wa_id, 'RANKING');
        $this->assertStringContainsString('Rita · 90', last($this->wa->bodies($user->wa_id)));
    }

    public function test_finished_message_starts_with_todays_extra_and_its_button_opens_it(): void
    {
        LightsGame::create(['game_day' => '2026-11-30', 'start' => LightsBoard::tap(0, 0), 'min_taps' => 1]);
        $this->challengeOn('2026-11-30'); // Mate
        $user = $this->player('Rita');
        foreach (['JUGAR', 'A E O R S', 'mate'] as $text) {
            $this->say($user->wa_id, $text);
        }
        $final = collect($this->wa->sent)->last(fn ($m) => isset($m['interactive']));
        $this->assertStringStartsWith('🎮 *¿Jugás otro?* Hoy en Telegram: *💡 Apagá las luces*. Cada toque', $final['interactive']['body']['text']);
        $this->assertStringContainsString('¡Ganaste!', $final['interactive']['body']['text']);
        $this->assertSame(['TELEGRAM EXTRA', 'DUELO', 'INVITAR'], array_map(fn ($b) => $b['reply']['id'], $final['interactive']['action']['buttons']));

        $this->press($user->wa_id, 'DUELO', '⚔️ Duelo 1 vs 1');
        $this->assertStringContainsString(route('duels.index'), last($this->wa->bodies($user->wa_id)));
        $this->press($user->wa_id, 'TELEGRAM EXTRA', 'Jugar otro juego');
        $this->assertSame(1, preg_match('/start=(e-\w{40})/', last($this->wa->bodies($user->wa_id)), $m));
        $this->tgSay(716, '/start '.$m[1]);
        $this->assertSame('716', $user->refresh()->telegram_id);
        [$linked, $board] = $this->tg->texts();
        $this->assertStringContainsString('Rita', $linked);
        $this->assertStringContainsString('Se puede en 1 toques', $board);

        // Ya unido, el botón viejo manda al mismo juego; y cuando lo termina no se lo invita más.
        $this->press($user->wa_id, 'TELEGRAM EXTRA', 'Jugar otro juego');
        $this->assertStringContainsString('?start=extra', last($this->wa->bodies($user->wa_id)));
        $this->assertSame(['LUCES'], array_keys(app(BotUi::class)->extraInvite($user)[1]));
        $this->tgPress(716, 'LUZ '.LightsGame::sole()->id.' 0', '💡');
        $this->assertSame(['', []], app(BotUi::class)->extraInvite($user));
    }

    public function test_finished_message_has_no_invitation_when_it_is_turned_off(): void
    {
        app(Settings::class)->set('telegram_invite_enabled', false);
        $this->assertSame(['', []], app(BotUi::class)->extraInvite($this->player('Rita')));
    }

    public function test_linking_merges_a_previous_telegram_account(): void
    {
        $monday = $this->challengeOn('2026-11-30');
        $sunday = $this->challengeOn('2026-11-29');
        $wa = $this->player('Caro');
        $tg = $this->player('CaroTG', ['wa_id' => null, 'telegram_id' => '720']);
        $friend = $this->player('Amigo', ['referred_by_user_id' => $tg->id]);
        $this->finished($wa, $monday, 80, '2026-11-30 09:00');
        $this->finished($tg, $monday, 100, '2026-11-30 09:30');
        $this->finished($tg, $sunday, 60, '2026-11-29 09:30');

        $this->tgSay(720, '/start '.$this->askLink($wa));

        $this->assertNull(User::find($tg->id));
        $wa->refresh();
        $this->assertSame(['Caro', '720', 2], [$wa->alias, $wa->telegram_id, $wa->current_streak]);
        $this->assertEqualsCanonicalizing([80, 60], Play::where('user_id', $wa->id)->pluck('score')->all()); // una por día
        $this->assertSame($wa->id, $friend->refresh()->referred_by_user_id);
    }

    public function test_invite_button_only_for_whatsapp_players_without_telegram(): void
    {
        $ui = app(BotUi::class);
        $this->assertSame(['TELEGRAM' => 'Seguir en Telegram'], $ui->telegramButton($this->player('Wa')));
        $linked = $this->player('Ambos', ['telegram_id' => '730']);
        $this->assertSame([], $ui->telegramButton($linked));
        $this->assertSame(url('/d/'.$linked->referral_code), $ui->shareLink($linked));

        // Invitado por Telegram: queda como referido.
        $this->tgSay(731, '/start j-'.$linked->referral_code);
        $this->assertSame($linked->id, User::where('telegram_id', '731')->sole()->referred_by_user_id);

        app(Settings::class)->set('telegram_invite_enabled', false);
        $this->assertSame([], $ui->telegramButton($this->player('Wa2')));
    }

    public function test_telegram_stays_off_until_setup(): void
    {
        app(Settings::class)->set('telegram_bot_username', '');
        $user = $this->player('Dana');
        $this->assertSame([], app(BotUi::class)->telegramButton($user));
        $this->say($user->wa_id, 'TELEGRAM');
        $this->assertStringContainsString('No te entendí', last($this->wa->bodies($user->wa_id)));
        $this->get('/')->assertOk()->assertDontSee('Jugar en Telegram');
    }

    public function test_asking_for_telegram_skips_the_after_game_limit_and_the_button_is_not_a_move(): void
    {
        $user = $this->player('Eva');
        $this->say($user->wa_id, 'JUGAR');
        $this->press($user->wa_id, 'TELEGRAM', 'Seguir en Telegram');
        $this->assertStringContainsString('start=u-', last($this->wa->bodies($user->wa_id)));
        $this->assertSame(0, $user->plays()->sole()->moves()->count());

        $user->plays()->sole()->update(['status' => 'won', 'score' => 50, 'finished_at' => now()]);
        $user->session->set('idle');
        $user->refresh()->update(['last_played_day' => '2026-11-30']);
        foreach (range(1, 6) as $i) {
            $this->say($user->wa_id, 'RACHA');
        }
        $this->assertCount(6, $this->wa->bodies($user->wa_id)); // juego, link, 3 respuestas y el aviso de silencio
        $this->say($user->wa_id, 'TELEGRAM');
        $this->assertStringContainsString('start=u-', last($this->wa->bodies($user->wa_id)));
    }

    public function test_daily_notice_and_results_reach_telegram_without_the_24_hour_limit(): void
    {
        app(Settings::class)->set('release_hour', '10:00');
        app(Settings::class)->set('daily_notice_whatsapp', true);
        $this->player('Viejo', ['wa_id' => null, 'telegram_id' => '740', 'last_inbound_at' => now()->subDays(9)]);
        $this->player('Bloqueo', ['wa_id' => null, 'telegram_id' => '741', 'telegram_blocked' => true, 'last_inbound_at' => now()]);
        $this->player('ViejoWa', ['last_inbound_at' => now()->subDays(9)]);
        $wa = $this->player('Wa', ['last_inbound_at' => now()->addHour()]);

        $this->travelToBa('2026-12-01 10:00');
        $this->artisan('daily:notify')->assertSuccessful();

        $this->assertSame(['740'], array_column($this->tg->calls, 'chat_id'));
        $this->assertSame([['JUGAR'], ['BUSCAMINAS']], array_map(fn ($row) => array_column($row, 'callback_data'), $this->tg->last()['reply_markup']['inline_keyboard']));
        $this->assertSame([$wa->wa_id], array_column($this->wa->sent, 'to'));
        $this->assertSame(['JUGAR', 'TELEGRAM'], array_map(fn ($b) => $b['reply']['id'], $this->wa->sent[0]['interactive']['action']['buttons']));

        $challenge = $this->challengeOn('2026-12-01');
        $user = User::where('telegram_id', '740')->sole();
        $this->finished($user, $challenge, 70, '2026-12-01 12:00');
        $this->assertSame([$user->id], app(ResultsSummary::class)->eligible($challenge)->pluck('id')->all());
    }

    public function test_automatic_messages_go_only_to_telegram_unless_enabled(): void
    {
        app(Settings::class)->set('release_hour', '10:00');
        $wa = $this->player('Wa', ['last_inbound_at' => now()->addHour()]);
        $this->player('Tg', ['wa_id' => null, 'telegram_id' => '745', 'last_inbound_at' => now()->subDay()]);

        $this->travelToBa('2026-12-01 10:00');
        $this->artisan('daily:notify');
        $challenge = $this->challengeOn('2026-12-01');
        foreach (User::all() as $user) {
            $user->update(['last_inbound_at' => now()]);
            $this->finished($user, $challenge, 70, '2026-12-01 12:00');
        }
        $this->artisan('results:send');
        $this->assertSame(['745', '745'], array_column($this->tg->calls, 'chat_id'));
        $this->assertCount(0, $this->wa->sent);

        // El botón del admin manda a los dos lados.
        app(ResultsSummary::class)->start('2026-12-01', 'admin', $this->admin->id);
        $this->assertSame([$wa->wa_id], array_column($this->wa->sent, 'to'));

        $this->actingAs($this->admin, 'admin')->get('/admin/configuracion')->assertSee('También por WhatsApp');
        $this->post('/admin/configuracion/envios', ['results_hour' => '21:00', 'weekly_hour' => '20:00', 'daily_notice_whatsapp' => '1'])->assertSessionHasNoErrors();
        $this->assertTrue(app(Settings::class)->get('daily_notice_whatsapp'));
    }

    public function test_jobs_that_waited_too_long_are_dropped_when_the_cron_comes_back(): void
    {
        $user = $this->player('Lia', ['telegram_id' => '746']);
        $this->finished($user, $this->challengeOn('2026-11-30'), 70, '2026-11-30 09:00');
        $message = Message::create(['user_id' => $user->id, 'direction' => 'in', 'type' => 'text', 'body' => 'RACHA', 'payload' => [], 'sent_by' => 'user']);
        $broadcast = ResultsBroadcast::create(['game_day' => '2026-11-30', 'triggered_by' => 'admin', 'status' => 'queued']);
        $job = new SendResultsBroadcast($broadcast->id);

        $this->travel(3)->hours();
        ProcessInboundMessage::dispatchSync($message->id);
        app()->call([$job, 'handle']);

        $this->assertSame('expired', $message->refresh()->intent);
        $this->assertSame('failed', $broadcast->refresh()->status);
        $this->assertCount(0, $this->tg->calls);
        $this->assertCount(0, $this->wa->sent);
    }

    public function test_blocked_bot_is_remembered_and_not_written_again(): void
    {
        app(Settings::class)->set('release_hour', '10:00');
        app(Settings::class)->set('daily_notice_whatsapp', true);
        $user = $this->player('Fede', ['wa_id' => null, 'telegram_id' => '750', 'last_inbound_at' => now()->subDay()]);
        $this->tg->fail = new TelegramException('Telegram respondió 403', ['code' => 403, 'description' => 'Forbidden: bot was blocked by the user']);

        $this->travelToBa('2026-12-01 10:00');
        $this->artisan('daily:notify');
        $this->assertSame('failed', DailyNotice::sole()->status);
        $this->assertFalse($user->refresh()->isReachable());

        $this->tg->fail = null;
        $this->tgSay(750, 'hola'); // volvió
        $this->assertTrue($user->refresh()->isReachable());
    }

    public function test_usage_counts_only_whatsapp_and_statistics_count_telegram_as_arrived(): void
    {
        app(Settings::class)->set('release_hour', '10:00');
        app(Settings::class)->set('daily_notice_whatsapp', true);
        $this->player('Gabi', ['wa_id' => null, 'telegram_id' => '760', 'last_inbound_at' => now()->subDay()]);
        $this->player('Hugo', ['last_inbound_at' => now()->addHour()]);
        $this->travelToBa('2026-12-01 10:00');
        $this->artisan('daily:notify');

        $usage = app(MessageUsage::class)->current();
        $this->assertSame([1, 1], [$usage['total'], $usage['telegram']]);

        $stats = app(Statistics::class);
        $challenge = $this->challengeOn('2026-12-01');
        $notice = $stats->day($challenge)['notice'];
        $this->assertSame([2, 1, 0, 1], [$notice['sent'], $notice['arrived'], $notice['read'], $notice['telegram']]);
        $this->assertSame(1, $stats->evolution()->last()->notice_arrived);
        $this->assertSame(1, $stats->community('2026-12-01')['telegram']);
        $this->actingAs($this->admin, 'admin')->get('/admin/estadisticas/evolucion')->assertOk()->assertSee('tienen Telegram');
        $this->get('/admin/desafio')->assertOk()->assertSee('1 por Telegram');
    }

    public function test_admin_sees_the_channel_and_replies_by_telegram_after_24_hours(): void
    {
        $user = $this->player('Ines', ['wa_id' => null, 'telegram_id' => '770', 'last_inbound_at' => now()->subDays(5)]);
        $this->player('Solo WhatsApp');
        $this->actingAs($this->admin, 'admin')->get('/admin/conversaciones?canal=telegram')->assertOk()->assertSee('Ines')->assertDontSee('Solo WhatsApp');
        $this->get('/admin/conversaciones?canal=whatsapp')->assertOk()->assertSee('Solo WhatsApp')->assertDontSee('Ines');
        $this->get("/admin/conversaciones/{$user->id}")->assertOk()->assertSee('Juega por');

        $this->postJson("/admin/conversaciones/{$user->id}/responder", ['text' => 'Hola *Ines* <3'])->assertOk();
        $this->assertSame('Hola <b>Ines</b> &lt;3', $this->tg->last()['text']);

        $user->update(['telegram_blocked' => true]);
        $this->postJson("/admin/conversaciones/{$user->id}/responder", ['text' => 'Hola'])->assertStatus(422);

        $this->get('/admin/configuracion')->assertOk()->assertSee('t.me/bocho_test_bot');
        $this->post('/admin/configuracion/telegram')->assertRedirect();
        $this->assertFalse(app(Settings::class)->get('telegram_invite_enabled'));
        $this->get('/')->assertOk()->assertSee('https://t.me/bocho_test_bot?start=jugar');
    }

    public function test_admin_finds_who_owns_an_invitation_code_and_who_came_with_it(): void
    {
        $host = $this->player('Ines', ['referral_code' => 'RE22J9']);
        $this->player('Ajeno', ['wa_id' => '5491122900229']); // tiene los números del código, pero no es un teléfono
        $this->update(['message' => ['message_id' => 1, 'from' => ['id' => 771, 'first_name' => 'Beto', 'username' => 'beto_tg'],
            'chat' => ['id' => 771, 'type' => 'private'], 'text' => '/start j-RE22J9']])->assertOk();
        $guest = User::where('telegram_id', '771')->first();
        $this->assertSame($host->id, $guest->referred_by_user_id);

        $this->actingAs($this->admin, 'admin');
        foreach (['RE22J9', 'j-re22j9', 'j-RE22J9-142', '/start j-RE22J9'] as $q) {
            $this->get('/admin/conversaciones?lista=1&q='.urlencode($q))->assertOk()->assertSee('Ines')->assertSee('Beto')->assertDontSee('Ajeno');
        }
        $this->get('/admin/conversaciones?lista=1&q=900229')->assertOk()->assertSee('Ajeno')->assertDontSee('Ines');

        $url = "/admin/conversaciones/{$guest->id}?panel=1";
        $this->admin->update(['role' => 'owner']);
        $this->get($url)->assertOk()->assertSee('@beto_tg')->assertSee('Vino por')->assertSee("/admin/conversaciones/{$host->id}");
        $this->tgPress(771, 'ARRANCO', 'Arranco')->assertOk(); // lo último ya no trae @usuario
        $this->get($url)->assertOk()->assertSee('no tiene');

        $this->admin->update(['role' => 'editor']); // como el teléfono completo, es solo para el owner
        $this->get($url)->assertOk()->assertDontSee('Usuario de Telegram')->assertSee('Vino por');
    }

    public function test_setup_command_registers_the_webhook(): void
    {
        app(Settings::class)->set('telegram_bot_username', '');
        config(['app.url' => 'http://localhost']);
        $this->artisan('telegram:setup')->assertFailed();
        $this->assertCount(0, $this->tg->calls);

        config(['app.url' => 'https://juegos.test']);
        $this->artisan('telegram:setup')->assertSuccessful();
        $this->assertSame(['getMe', 'setWebhook', 'setMyCommands'], array_column($this->tg->calls, 'method'));
        $this->assertSame('https://juegos.test/webhook/telegram', $this->tg->calls[1]['url']);
        $this->assertSame(TelegramBot::webhookSecret(), $this->tg->calls[1]['secret_token']);
        $this->assertTrue(app(TelegramBot::class)->enabled());
    }

    public function test_http_client_reads_errors_and_never_leaks_the_token(): void
    {
        Http::fake(['*/getMe' => Http::response(['ok' => true, 'result' => ['username' => 'x']]),
            '*/sendMessage' => Http::response(['ok' => false, 'error_code' => 403, 'description' => 'Forbidden'], 403),
            '*/sendPhoto' => fn ($request) => throw new ConnectionException('cURL error 28 for '.$request->url())]);
        $client = new HttpTelegramClient;
        $this->assertSame('x', $client->call('getMe')['username']);

        foreach (['sendMessage', 'sendPhoto'] as $method) {
            try {
                $client->call($method, ['chat_id' => 1]);
                $this->fail('Tenía que fallar');
            } catch (TelegramException $e) {
                $this->assertStringNotContainsString('SECRETO', (string) $e);
                $this->assertSame($method === 'sendMessage', $e->isBlocked());
            }
        }
    }

    public function test_whatsapp_format_becomes_safe_html(): void
    {
        $this->assertSame('<b>A</b> y <b>B C</b>, 2*3*4, _ _ _, a &amp; b &lt;i&gt;', TelegramFormat::html('*A* y *B C*, 2*3*4, _ _ _, a & b <i>'));
        $this->assertSame('https://t.me/bocho_test_bot?start=u-a_b_c', TelegramFormat::html('https://t.me/bocho_test_bot?start=u-a_b_c'));
        $this->assertSame(['text' => 'Hola A & <b>'], TelegramFormat::plain(['text' => TelegramFormat::html('Hola *A* & <b>'), 'parse_mode' => 'HTML']));
    }
}

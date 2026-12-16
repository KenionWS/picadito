<?php

namespace Tests\Feature;

use App\Admin\MessageUsage;
use App\Bot\BotUi;
use App\Models\Message;
use App\Models\User;
use App\Support\Settings;
use App\Telegram\TelegramBot;
use App\Telegram\TelegramClient;
use App\WhatsApp\Comeback;
use Tests\Support\FakeTelegramClient;

/** Jugadores nuevos solo por Telegram, y la plantilla para invitar a volver a los de WhatsApp. */
class NewPlayersAndComebackTest extends BotTestCase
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
    }

    private function tgSay(int $from, string $text): void
    {
        $this->postJson('/webhook/telegram', ['update_id' => ++$this->updateId, 'message' => ['message_id' => 1,
            'chat' => ['id' => $from, 'type' => 'private'], 'from' => ['id' => $from, 'first_name' => 'Ana'], 'text' => $text]],
            ['X-Telegram-Bot-Api-Secret-Token' => TelegramBot::webhookSecret()])->assertOk();
    }

    public function test_new_whatsapp_contact_is_sent_to_telegram_and_stays_there(): void
    {
        $friend = $this->player('Amigo');
        $from = '5491155550001';
        $this->say($from, 'JUGAR '.$friend->referral_code);

        $this->assertCount(1, $this->wa->bodies($from));
        $this->assertSame(1, preg_match('/start=(u-\w{40})/', $this->wa->bodies($from)[0], $m));
        $user = User::where('wa_id', $from)->sole();
        $this->assertSame($friend->id, $user->referred_by_user_id);

        // Entra por el link: elige nombre y juega en Telegram, con la misma cuenta.
        $this->tgSay(900, '/start '.$m[1]);
        $this->tgSay(900, 'ARRANCO');
        $this->tgSay(900, 'Nuevita');
        $this->assertSame(['Nuevita', '900', 1], [$user->refresh()->alias, $user->telegram_id, $user->plays()->count()]);

        // Aunque ya jugó, fue en Telegram: por WhatsApp no sigue.
        $this->say($from, 'A E O R S');
        $this->assertStringContainsString('ya está en Telegram', last($this->wa->bodies($from)));
        $this->assertSame(0, $user->plays()->sole()->moves()->count());
    }

    public function test_replies_are_capped_and_opt_out_still_works(): void
    {
        $from = '5491155550002';
        foreach (range(1, 5) as $i) {
            $this->say($from, 'hola');
        }
        $this->assertCount(3, $this->wa->bodies($from));
        $this->say($from, 'BAJA');
        $this->assertStringContainsString('te diste de baja', last($this->wa->bodies($from)));
        $this->assertSame('unsubscribed', User::where('wa_id', $from)->value('status'));
    }

    public function test_existing_whatsapp_players_keep_playing(): void
    {
        $user = $this->player('Vieja');
        $this->finished($user, $this->challengeOn('2026-11-20'), 80, '2026-11-20 10:00');
        $this->say($user->wa_id, 'JUGAR');
        $this->assertSame(2, $user->plays()->count());

        // Aunque se pase a Telegram o le borren las partidas, por WhatsApp se le sigue contestando.
        $user->update(['telegram_id' => '901']);
        $user->plays()->delete();
        $this->assertTrue($user->refresh()->playedOnWhatsApp());
    }

    public function test_setting_turns_it_off_and_links_follow(): void
    {
        $ui = app(BotUi::class);
        $user = $this->player('Wa');
        $this->assertStringStartsWith('https://t.me/bocho_test_bot?start=j-', $ui->shareLink($user));
        $this->get('/')->assertSee('Jugar en Telegram')->assertDontSee('Jugar en WhatsApp')->assertSee('Ya jugabas por WhatsApp');

        $this->actingAs($this->admin, 'admin')->post('/admin/configuracion/telegram', ['telegram_invite_enabled' => '1'])->assertSessionHasNoErrors();
        $this->assertStringStartsWith('https://wa.me/', app(BotUi::class)->shareLink($user));
        $this->get('/')->assertSee('Jugar en WhatsApp');
        $this->say('5491155550003', 'hola');
        $this->assertSame('onboarding_welcome', User::where('wa_id', '5491155550003')->sole()->session->state);

        $this->post('/admin/configuracion/telegram', ['new_only_telegram' => '1']);
        $this->assertTrue(app(TelegramBot::class)->onlyForNewPlayers());

        // Sin Telegram conectado no hay adónde mandarlos.
        config(['telegram.token' => null]);
        $this->assertFalse(app(TelegramBot::class)->onlyForNewPlayers());
    }

    /** @return User[] */
    private function inactive(int $n): array
    {
        $challenge = $this->challengeOn('2026-11-20');

        return array_map(function ($i) use ($challenge) {
            $user = $this->player('Inactivo'.$i, ['last_inbound_at' => now()->subDays($i + 1)]);
            $this->finished($user, $challenge, 50, '2026-11-20 10:00');

            return $user;
        }, range(1, $n));
    }

    public function test_comeback_template_reaches_only_who_it_should(): void
    {
        [$ana, $tg, $off, $paused, $recent, $gone] = $this->inactive(6);
        $tg->update(['telegram_id' => '910']);
        $off->update(['notify_daily' => false]);
        $paused->update(['bot_paused' => true]);
        $recent->update(['last_inbound_at' => now()->subHours(23)]);
        $gone->update(['status' => 'unsubscribed']);
        $never = $this->player('Nunca jugó', ['last_inbound_at' => now()->subDays(3)]);
        $all = [$ana->id, $tg->id, $off->id, $paused->id, $recent->id, $gone->id, $never->id]; // aunque se pidan todos, sale solo quien corresponde

        $this->actingAs($this->admin, 'admin')->get('/admin/reactivar')->assertOk()->assertSee('1 persona para invitar')
            ->assertSee('¡Hola, {{1}}!')->assertSee('<code>{{2}}</code>', false)->assertSee('/t/{{1}}')->assertDontSee('Mandar por WhatsApp');
        $this->post('/admin/reactivar', ['users' => $all])->assertSessionHasErrors('users');
        $this->assertCount(0, $this->wa->sent);

        $this->post('/admin/reactivar/plantilla', ['template' => 'Con Espacios'])->assertSessionHasErrors('template');
        $this->post('/admin/reactivar/plantilla', ['template' => 'bocho_volver'])->assertSessionHasNoErrors();
        $this->get('/admin/reactivar')->assertSee('Mandar por WhatsApp');
        $usage = app(MessageUsage::class)->current()['total'];
        $this->post('/admin/reactivar', ['users' => $all])->assertRedirect()->assertSessionHasNoErrors();

        $sent = collect($this->wa->sent)->sole();
        $token = $ana->refresh()->telegram_link_token;
        $this->assertSame($ana->wa_id, $sent['to']);
        $this->assertSame(['name' => 'bocho_volver', 'language' => ['code' => 'es_AR'], 'components' => [
            ['type' => 'body', 'parameters' => [['type' => 'text', 'text' => 'Inactivo1'], ['type' => 'text', 'text' => '🔤 Palabra oculta']]],
            ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [['type' => 'text', 'text' => $token]]],
            ['type' => 'button', 'sub_type' => 'quick_reply', 'index' => '1', 'parameters' => [['type' => 'payload', 'payload' => 'JUGAR']]],
        ]], $sent['template']);
        $this->assertStringContainsString('¡Hola, Inactivo1!', Message::where('intent', Comeback::INTENT)->sole()->body);
        $this->assertSame($usage, app(MessageUsage::class)->current()['total']); // no cuenta para los gratis
        $this->get('/admin/conversaciones/'.$ana->id)->assertOk()->assertSee('Jugar por ac');

        // No se repite.
        $this->post('/admin/reactivar', ['users' => $all]);
        $this->assertCount(1, $this->wa->sent);

        // El botón de Telegram lleva al link personal; usado, al bot.
        $this->get('/t/'.$token)->assertRedirect('https://t.me/bocho_test_bot?start=u-'.$token);
        $this->get('/t/cualquiera')->assertRedirect('https://t.me/bocho_test_bot?start=jugar');

        // El otro botón arranca el juego por WhatsApp.
        $this->travel(5)->minutes();
        $this->webhook($this->inboundPayload($ana->wa_id, ['type' => 'button', 'button' => ['payload' => 'JUGAR', 'text' => 'Jugar por acá']]));
        $this->assertSame(2, $ana->plays()->count());
        $this->assertSame(['sent' => 1, 'read' => 0, 'failed' => 0, 'telegram' => 0, 'played' => 1], app(Comeback::class)->results());
    }

    public function test_admin_picks_who_gets_it_and_it_stops_when_meta_rejects(): void
    {
        $users = $this->inactive(6);
        $ids = array_column($users, 'id');
        app(Settings::class)->set('comeback_template', 'bocho_volver');
        $this->actingAs($this->admin, 'admin')->post('/admin/reactivar')->assertSessionHasErrors('users');
        $this->post('/admin/reactivar', ['users' => [$ids[1], $ids[4]]])->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing([$users[1]->wa_id, $users[4]->wa_id], array_column($this->wa->sent, 'to'));

        $this->wa->fail = true;
        $this->post('/admin/reactivar', ['users' => $ids])->assertSessionHasErrors('users');
        $this->assertSame(3, Message::where('intent', Comeback::INTENT)->where('delivery_status', 'failed')->count());
        $this->assertCount(1, app(Comeback::class)->candidates());
        $this->travel(25)->hours();
        $this->assertCount(4, app(Comeback::class)->candidates()); // los fallidos se pueden reintentar
    }

    public function test_warns_about_people_who_seem_to_have_a_telegram_account(): void
    {
        [$gaston, $ana, $beto] = $this->inactive(3);
        $gaston->update(['alias' => 'Gastón']);
        $ana->update(['alias' => 'Anita', 'profile_name' => 'Ana Paz']);
        $beto->update(['alias' => 'Beto']);
        $this->player('Gaston L', ['wa_id' => null, 'telegram_id' => '920']);
        $this->player('Pazita', ['wa_id' => null, 'telegram_id' => '921', 'profile_name' => 'ana paz']);
        $this->player('Betina', ['wa_id' => null, 'telegram_id' => '922']);

        $found = app(Comeback::class)->candidates()->mapWithKeys(fn (User $u) => [$u->alias => $u->possible_telegram?->alias])->all();
        $this->assertSame(['Gastón' => 'Gaston L', 'Anita' => 'Pazita', 'Beto' => null], $found);
        $this->actingAs($this->admin, 'admin')->get('/admin/reactivar')->assertOk()->assertSee('Gaston L')->assertDontSee('Betina');
    }
}

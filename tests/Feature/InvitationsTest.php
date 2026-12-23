<?php

namespace Tests\Feature;

use App\Admin\Invitations;
use App\Bot\BotUi;
use App\Bot\OutboundMessage;
use App\Models\League;
use App\Models\User;
use App\Support\Settings;
use App\Telegram\TelegramBot;
use App\Telegram\TelegramClient;
use App\Telegram\TelegramFormat;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Tests\Support\FakeTelegramClient;

/** Se juega en Telegram y se invita por WhatsApp: los botones, las páginas que abre el invitado y su medición. */
class InvitationsTest extends BotTestCase
{
    private const PHONE = ['User-Agent' => 'Mozilla/5.0 (Linux; Android 14) Chrome/126.0 Mobile'];

    private FakeTelegramClient $tg;

    private int $updateId = 0;

    private User $ana;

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
        $person = ['id' => $from, 'first_name' => 'Persona'];
        $this->postJson('/webhook/telegram', ['update_id' => ++$this->updateId, 'message' => [
            'message_id' => 1, 'chat' => ['id' => $from, 'type' => 'private'], 'from' => $person, 'text' => $text,
        ]], ['X-Telegram-Bot-Api-Secret-Token' => TelegramBot::webhookSecret()])->assertOk();
    }

    /** El texto que queda escrito en WhatsApp al tocar el botón con ese título, en cualquier mensaje mandado. */
    private function whatsAppText(string $title): string
    {
        $buttons = array_merge([], ...array_map(fn ($c) => array_merge([], ...($c['reply_markup']['inline_keyboard'] ?? [])), $this->tg->calls));
        $url = array_column($buttons, 'url', 'text')[$title] ?? '';
        $this->assertStringStartsWith('https://api.whatsapp.com/send?text=', $url);
        $this->assertLessThanOrEqual(2000, strlen($url));

        return rawurldecode(substr($url, strlen('https://api.whatsapp.com/send?text=')));
    }

    private function league(): League
    {
        $league = League::create(['name' => 'Los Primos', 'code' => 'ABC234', 'owner_user_id' => $this->ana->id, 'status' => 'active']);
        $league->members()->attach($this->ana->id, ['joined_at' => now()]);

        return $league;
    }

    public function test_finishing_on_telegram_offers_to_challenge_by_whatsapp(): void
    {
        $challenge = $this->challengeOn('2026-11-30');
        foreach (['JUGAR', 'A E O R S', 'mate'] as $text) {
            $this->tgSay($text);
        }

        $score = $this->ana->plays()->sole()->score;
        $text = $this->whatsAppText('💬 Desafiar por WhatsApp');
        $this->assertStringContainsString("Hice *$score puntos* en *Palabra oculta*. ¿Me ganás?", $text);
        $this->assertStringEndsWith("/d/{$this->ana->referral_code}/{$challenge->number}", $text);
        $this->assertStringNotContainsStringIgnoringCase('mate', $text);
        $final = collect($this->tg->calls)->last(fn ($c) => str_contains($c['text'] ?? '', '¡Ganaste!'));
        $this->assertNotContains('INVITAR', array_column(array_merge(...$final['reply_markup']['inline_keyboard']), 'callback_data'));

        // Abajo de todo, el botón para armar un duelo: al tocarlo se elige el juego.
        $rows = $final['reply_markup']['inline_keyboard'];
        $this->assertSame([['text' => 'Ranking', 'callback_data' => 'RANKING']], end($rows));
        $this->assertContains([['text' => '⚔️ Duelo 1 vs 1', 'callback_data' => 'DUELO']], $rows);
        $this->postJson('/webhook/telegram', ['update_id' => ++$this->updateId, 'callback_query' => ['id' => 'cb', 'data' => 'DUELO',
            'from' => ['id' => 800, 'first_name' => 'Persona'], 'message' => ['message_id' => 1, 'chat' => ['id' => 800, 'type' => 'private']]]],
            ['X-Telegram-Bot-Api-Secret-Token' => TelegramBot::webhookSecret()])->assertOk();
        $this->assertSame(['TATETI', 'MINAS'], array_column($this->tg->last()['reply_markup']['inline_keyboard'][0], 'callback_data'));
    }

    public function test_whatsapp_does_not_get_the_duel_button(): void
    {
        $message = OutboundMessage::buttons('Listo', ['A' => 'Uno', 'B' => 'Dos', 'C' => 'Tres'], [], [['id' => 'DUELO', 'title' => 'Duelo']]);
        $this->assertCount(3, $message->toCloudApi('549')['interactive']['action']['buttons']);
        $this->assertCount(4, TelegramFormat::payload($message, '1')['reply_markup']['inline_keyboard']);
    }

    public function test_invite_command_on_telegram_and_on_whatsapp(): void
    {
        $this->tgSay('/invitar');
        $this->assertStringEndsWith('/d/'.$this->ana->referral_code, $this->whatsAppText('💬 Mandar por WhatsApp'));

        $rita = $this->player('Rita');
        $this->finished($rita, $this->challengeOn('2026-11-29'), 80, '2026-11-29 10:00');
        $this->say($rita->wa_id, 'INVITAR');
        $this->assertStringEndsWith('/d/'.$rita->referral_code, last($this->wa->bodies($rita->wa_id)));
    }

    public function test_challenge_page_shows_the_result_and_leads_to_telegram(): void
    {
        $challenge = $this->challengeOn('2026-11-30');
        $this->finished($this->ana, $challenge, 85, '2026-11-30 09:30');
        $url = "/d/{$this->ana->referral_code}/{$challenge->number}";

        $this->get($url)->assertOk()
            ->assertSee('<meta property="og:title" content="Ana hizo 85 puntos en Palabra oculta. ¿Le ganás?">', false)
            ->assertSee('noindex')
            ->assertSee('https://t.me/bocho_test_bot?start=j-'.$this->ana->referral_code)
            ->assertDontSee('ya pasó')->assertDontSee('Mate');

        // Al otro día el resultado sigue, y avisa que hoy se juega otra cosa.
        $this->travelToBa('2026-12-01 10:00');
        $this->get(strtolower($url))->assertOk()->assertSee('Ana hizo 85 puntos')->assertSee('ya pasó')->assertSee('Hoy se juega');
    }

    public function test_challenge_page_without_a_valid_result(): void
    {
        $challenge = $this->challengeOn('2026-11-30');
        $this->get("/d/{$this->ana->referral_code}/{$challenge->number}")->assertOk()->assertSee('Ana te invita a jugar a Bocho');
        $this->get('/d/'.$this->ana->referral_code)->assertOk()->assertSee('Ana te invita');

        $this->finished($this->ana, $challenge, 0, '2026-11-30 09:30', 'lost');
        $this->get("/d/{$this->ana->referral_code}/{$challenge->number}")->assertSee('A Ana le ganó Palabra oculta. ¿Vos podés?');

        $this->get('/d/ZZZZZZ')->assertRedirect('/');
        $this->ana->update(['status' => 'blocked']);
        $this->get('/d/'.$this->ana->referral_code)->assertRedirect('/');
    }

    public function test_page_never_shows_a_phone_and_escapes_the_name(): void
    {
        $user = $this->player('x', ['wa_id' => '5491155667788', 'alias' => null]);
        $this->get('/d/'.$user->referral_code)->assertSee('Un amigo te invita')->assertDontSee('5667788')->assertDontSee('788');
        $user->update(['alias' => '<b>"Ñ']);
        $this->get('/d/'.$user->referral_code)->assertDontSee('<b>"Ñ', false);
    }

    public function test_league_page_and_new_player_counts_for_the_owner(): void
    {
        $league = $this->league();
        $this->tgSay('/liga ABC234 invitar');
        $this->assertStringContainsString('/liga/ABC234', $this->whatsAppText('💬 Mandar por WhatsApp'));

        $this->get('/liga/ABC234')->assertOk()->assertSee('Te invitaron a la liga Los Primos')->assertSee('Ya hay 1 persona')
            ->assertSee('https://t.me/bocho_test_bot?start=l-ABC234');
        $this->get('/liga/ZZZZZZ')->assertRedirect('/');

        $this->tgSay('/start l-ABC234', 801);
        $this->assertSame($this->ana->id, User::where('telegram_id', '801')->sole()->referred_by_user_id);

        $league->update(['status' => 'hidden']);
        $this->get('/liga/ABC234')->assertRedirect('/');
    }

    public function test_visits_count_once_per_browser_and_skip_robots(): void
    {
        $url = '/d/'.$this->ana->referral_code;
        $this->withHeaders(['User-Agent' => 'WhatsApp/2.23.20.0 A'])->get($url)->assertOk();
        $this->assertSame(0, DB::table('invitation_visits')->count());

        $this->withHeaders(self::PHONE)->get($url);
        $this->get($url);
        $this->post('/invitacion/challenge/jugar')->assertNoContent();
        $this->flushSession();
        $this->get($url); // otro navegador
        $this->post('/invitacion/otra/jugar')->assertNotFound();

        $friend = $this->player('Beto', ['referred_by_user_id' => $this->ana->id]);
        $this->player('Caro', ['referred_by_user_id' => $this->ana->id]);
        $this->finished($friend, $this->challengeOn('2026-11-30'), 70, '2026-11-30 09:30');

        $this->assertSame(['opens' => 2, 'clicks' => 1, 'arrived' => 2, 'finished' => 1], app(Invitations::class)->summary('2026-11-30'));
        $this->assertSame(['opens' => 0, 'clicks' => 0, 'arrived' => 0, 'finished' => 0], app(Invitations::class)->summary('2026-11-29'));
        $this->actingAs($this->admin, 'admin')->get('/admin/estadisticas/evolucion')->assertOk()->assertSee('📣 Invitaciones');
    }

    public function test_a_very_long_result_is_left_out_of_the_button(): void
    {
        $challenge = $this->challengeOn('2026-11-30');
        $play = $this->finished($this->ana, $challenge, 85, '2026-11-30 09:30');
        $url = app(BotUi::class)->challengeButton($this->ana, $play, $challenge, str_repeat('🟩', 300))['url'];
        $this->assertLessThanOrEqual(2000, strlen($url));
        $this->assertStringContainsString('/d/'.$this->ana->referral_code, rawurldecode($url));
    }
}

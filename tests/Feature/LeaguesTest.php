<?php

namespace Tests\Feature;

use App\Models\League;
use App\Models\LightsGame;
use App\Models\User;
use App\Models\UserSession;
use App\Support\Settings;
use App\Telegram\Leagues;
use App\Telegram\LightsBoard;
use App\Telegram\TelegramBot;
use App\Telegram\TelegramClient;
use App\Telegram\TelegramLinker;
use App\Telegram\TelegramRanking;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Tests\Support\FakeTelegramClient;

/** Ligas privadas de Telegram. */
class LeaguesTest extends BotTestCase
{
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
        app(Settings::class)->set('whatsapp_new_players', true); // estos jugadores de prueba no tienen partidas
        $this->ana = $this->player('Ana', ['wa_id' => null, 'telegram_id' => '800']);
    }

    private function tgSend(string $text, bool $button = false, int $from = 800): void
    {
        $person = ['id' => $from, 'first_name' => 'Persona'];
        $message = ['message_id' => 1, 'chat' => ['id' => $from, 'type' => 'private'], 'from' => $person, 'text' => $text];
        $this->postJson('/webhook/telegram', ['update_id' => ++$this->updateId] + ($button
            ? ['callback_query' => ['id' => 'c', 'from' => $person, 'data' => $text, 'message' => $message]]
            : ['message' => $message]), ['X-Telegram-Bot-Api-Secret-Token' => TelegramBot::webhookSecret()])->assertOk();
    }

    private function tap(string $id, int $from = 800): void
    {
        $this->tgSend($id, true, $from);
    }

    private function lastText(): string
    {
        return $this->tg->last()['text'];
    }

    /** @return string[] */
    private function lastButtons(): array
    {
        return array_column(array_merge(...$this->tg->last()['reply_markup']['inline_keyboard']), 'callback_data');
    }

    private function league(string $name = 'Los del fútbol', ?User $owner = null, User ...$members): League
    {
        $owner ??= $this->ana;
        $league = League::create(['name' => $name, 'code' => 'ABC'.random_int(222, 999), 'owner_user_id' => $owner->id, 'status' => 'active']);
        foreach ([$owner, ...$members] as $i => $user) {
            $league->members()->attach($user->id, ['joined_at' => now()->addSeconds($i)]);
        }

        return $league;
    }

    private function nico(): User
    {
        return $this->player('Nico', ['wa_id' => null, 'telegram_id' => '801']);
    }

    private function isMember(League $league, User $user): bool
    {
        return $league->members()->where('users.id', $user->id)->exists();
    }

    public function test_create_a_league_and_share_its_link(): void
    {
        $this->tgSend('LIGAS');
        $this->assertStringContainsString('Armá una liga', $this->lastText());
        $this->assertSame(['LIGA CREAR'], $this->lastButtons());

        $this->tap('LIGA CREAR');
        $this->tgSend('ab');
        $this->assertStringContainsString('entre 3 y 30', $this->lastText());
        $this->tgSend('mirá www.algo.com');
        $this->assertStringContainsString('solo letras', $this->lastText());
        $this->tgSend('Liga de los jueves ⚽'); // empieza como un comando, pero es el nombre

        $league = League::sole();
        $this->assertSame('Liga de los jueves ⚽', $league->name);
        $this->assertTrue($this->isMember($league, $this->ana));
        $texts = $this->tg->texts();
        $this->assertNotEmpty(array_filter($texts, fn ($t) => str_contains($t, "https://t.me/bocho_test_bot?start=l-{$league->code}")));
        $this->assertSame(['LIGA '.$league->code, 'JUGAR'], $this->lastButtons());
        $this->assertSame('idle', UserSession::find($this->ana->id)->state);

        $this->tgSend('/liga_crear Los Primos');
        $this->assertTrue(League::where('name', 'Los Primos')->exists());
    }

    public function test_naming_is_cancelled_by_another_command(): void
    {
        $this->tap('LIGA CREAR');
        $this->tgSend('ranking');
        $this->assertStringContainsString('Ranking de hoy', $this->lastText());
        $this->tgSend('cualquier cosa');
        $this->assertSame(0, League::count());
    }

    public function test_blacklisted_names_are_rejected(): void
    {
        app(Settings::class)->set('alias_blacklist', ['feo']);
        $this->tgSend('/liga_crear Los Feos');
        $this->assertStringContainsString('no está permitido', $this->lastText());
        $this->assertSame(0, League::count());
    }

    public function test_table_adds_daily_game_and_extras_of_this_week_only(): void
    {
        $nico = $this->nico();
        $caro = $this->player('Caro');
        $league = $this->league('Los del fútbol', null, $nico, $caro);
        DB::table('league_members')->whereIn('user_id', [$this->ana->id, $nico->id])->update(['joined_at' => '2026-11-20 10:00:00']);

        $this->finished($this->ana, $this->challengeOn('2026-11-27'), 90, '2026-11-27 10:00'); // semana pasada
        $this->finished($caro, $this->challengeOn('2026-11-26'), 100, '2026-11-26 10:00');      // todavía no estaba en la liga
        $monday = $this->challengeOn('2026-11-30');
        $this->finished($this->ana, $monday, 50, '2026-11-30 09:00');
        $this->finished($nico, $monday, 70, '2026-11-30 09:00');
        app(TelegramRanking::class)->record($this->ana, 'lights', '2026-11-30', 80);

        $this->tap("LIGA {$league->code}");
        $this->assertStringContainsString("🥇 Ana · 130 👈\n🥈 Nico · 70\n🥉 Caro · 0", $this->lastText());
        $this->assertStringContainsString('(30/11 al 06/12)', $this->lastText());

        $this->tap("LIGA {$league->code} PASADA");
        $this->assertStringContainsString("🥇 Ana · 90 👈\n🥈 Nico · 0", $this->lastText());
        $this->assertStringNotContainsString('Caro', $this->lastText());
    }

    public function test_link_adds_an_existing_player_even_in_the_middle_of_a_game(): void
    {
        $nico = $this->nico();
        $league = $this->league();
        $this->tgSend('/jugar', from: 801);
        $this->tgSend("/start l-{$league->code}", from: 801);

        $this->assertTrue($this->isMember($league, $nico));
        $this->assertStringContainsString('2 en la liga', $this->lastText());
        $this->assertNotContains("LIGA {$league->code} SACAR", $this->lastButtons());
        $this->assertSame('in_game', UserSession::find($nico->id)->state);

        $this->tgSend("/start l-{$league->code}", from: 801); // dos veces no rompe nada
        $this->assertSame(2, $league->members()->count());
    }

    public function test_link_lets_new_people_choose_a_name_and_then_join(): void
    {
        $league = $this->league();
        $this->tgSend("/start l-{$league->code}", from: 900);
        $texts = $this->tg->texts();
        $this->assertStringContainsString('Te invitaron a la liga <b>Los del fútbol</b>', $texts[0]);
        $this->tap('ARRANCO', 900);
        $this->tgSend('Lucho', from: 900);

        $this->assertTrue($this->isMember($league, User::where('alias', 'Lucho')->sole()));
        $this->assertStringContainsString('Lucho · 0 👈', $this->lastText());
        $this->assertContains('JUGAR', $this->lastButtons());

        $this->tgSend('/start l-ZZZZZZ', from: 901); // no existe: igual puede empezar
        $this->tap('ARRANCO', 901);
        $this->tgSend('Sofi', from: 901);
        $this->assertSame('in_game', UserSession::find(User::where('alias', 'Sofi')->value('id'))->state);
    }

    public function test_limits_per_person_and_per_league(): void
    {
        $nico = $this->nico();
        $league = $this->league();
        for ($i = 2; $i <= Leagues::MAX_MEMBERS; $i++) {
            $league->members()->attach($this->player('Gente '.$i)->id, ['joined_at' => now()]);
        }
        $this->tgSend("/start l-{$league->code}", from: 801);
        $this->assertStringContainsString('está completa: entran hasta 50', $this->lastText());

        for ($i = 1; $i < Leagues::MAX_PER_USER; $i++) {
            $this->league('Liga '.$i);
        }
        $this->tgSend('LIGAS');
        $this->assertNotContains('LIGA CREAR', $this->lastButtons());
        $this->tap('LIGA CREAR');
        $this->assertStringContainsString('Ya estás en 5 ligas', $this->lastText());
        $other = $this->league('La de Nico', $nico);
        $this->tgSend("/start l-{$other->code}");
        $this->assertStringContainsString('Ya estás en 5 ligas', $this->lastText());
    }

    public function test_owner_removes_someone_who_cannot_come_back(): void
    {
        $nico = $this->nico();
        $league = $this->league('Los del fútbol', null, $nico);

        $this->tap("LIGA {$league->code} SACAR {$this->ana->id} SI", 801); // Nico no la maneja
        $this->assertTrue($this->isMember($league, $this->ana));

        $this->tap("LIGA {$league->code} SACAR");
        $this->assertSame(["LIGA {$league->code} SACAR {$nico->id}", "LIGA {$league->code}"], $this->lastButtons());
        $this->tap("LIGA {$league->code} SACAR {$nico->id}");
        $this->assertTrue($this->isMember($league, $nico)); // falta confirmar
        $this->tap("LIGA {$league->code} SACAR {$nico->id} SI");
        $this->assertFalse($this->isMember($league, $nico));

        $this->tgSend("/start l-{$league->code}", from: 801);
        $this->assertStringContainsString('No podés entrar', $this->lastText());
        $this->assertFalse($this->isMember($league, $nico));
    }

    public function test_leaving_hands_over_the_league_and_the_last_one_deletes_it(): void
    {
        $nico = $this->nico();
        $league = $this->league('Los del fútbol', null, $nico);

        $this->tap("LIGA {$league->code} SALIR");
        $this->assertTrue($this->isMember($league, $this->ana));
        $this->tap("LIGA {$league->code} SALIR SI");
        $this->assertFalse($this->isMember($league, $this->ana));
        $this->assertSame($nico->id, $league->fresh()->owner_user_id);

        $this->tap("LIGA {$league->code}"); // un botón viejo no la vuelve a meter
        $this->assertStringContainsString('No estás en', $this->lastText());
        $this->assertFalse($this->isMember($league, $this->ana));

        $this->tap("LIGA {$league->code} SALIR SI", 801);
        $this->assertSame(0, League::count());
    }

    public function test_finishing_a_game_shows_the_leagues(): void
    {
        $nico = $this->nico();
        $league = $this->league('Los del fútbol', null, $nico);
        $this->league('La chica');
        $game = LightsGame::create(['game_day' => '2026-11-30', 'start' => LightsBoard::tap(0, 0), 'min_taps' => 1]);
        $this->tgSend('/luces');
        $this->tap("LUZ {$game->id} 0");

        $this->assertStringContainsString("<b>Los del fútbol</b> · esta semana\n🥇 Ana · 100 👈\n🥈 Nico · 0", $this->lastText());
        $this->assertStringContainsString('<b>La chica</b>: puesto #1 de 1', $this->lastText());
        $this->assertContains('LIGA '.$league->code, $this->lastButtons());
    }

    public function test_daily_game_on_telegram_also_shows_the_leagues(): void
    {
        $this->league();
        $this->challengeOn('2026-11-30');
        $this->tgSend('/jugar');
        $this->tgSend('A E O R S');
        for ($i = 0; $i < 4 && ! str_contains((string) ($this->tg->last()['text'] ?? ''), 'esta semana'); $i++) {
            $this->tgSend('mate');
        }
        $this->assertStringContainsString('<b>Los del fútbol</b> · esta semana', $this->lastText());
    }

    public function test_whatsapp_points_to_telegram(): void
    {
        $juan = $this->player('Juan', ['wa_id' => '5491100000001']);
        $this->say('5491100000001', 'LIGAS');
        $sent = json_encode(end($this->wa->sent), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->assertStringContainsString('se juegan en Telegram', $sent);
        $this->assertStringContainsString('start=u-'.$juan->fresh()->telegram_link_token, $sent);
    }

    public function test_joining_accounts_keeps_leagues_and_bans(): void
    {
        $juan = $this->player('Juan', ['telegram_link_token' => 'tok']);
        $nico = $this->nico();
        $mine = $this->league('La de Nico', $nico);
        $banned = $this->league();
        DB::table('league_bans')->insert(['league_id' => $banned->id, 'user_id' => $nico->id]);

        app(TelegramLinker::class)->link('tok', '801');

        $this->assertNull(User::find($nico->id));
        $this->assertTrue($this->isMember($mine, $juan));
        $this->assertSame($juan->id, $mine->fresh()->owner_user_id);
        $this->assertSame([$juan->id], DB::table('league_bans')->pluck('user_id')->all());
    }

    public function test_admin_sees_and_hides_leagues(): void
    {
        $this->actingAs($this->admin, 'admin')->get('/admin/ligas')->assertOk()->assertSee('Todavía nadie creó una liga');
        $league = $this->league();
        $this->get('/admin/ligas')->assertOk()->assertSee('Los del fútbol')->assertSee('Ana');

        $this->post(route('admin.leagues.toggle', $league))->assertRedirect();
        $this->get('/admin/ligas')->assertSee('Oculta');
        $this->tgSend('LIGAS');
        $this->assertSame(['LIGA CREAR'], $this->lastButtons());
        $this->tgSend("/start l-{$league->code}");
        $this->assertStringContainsString('ya no está disponible', $this->lastText());
    }
}

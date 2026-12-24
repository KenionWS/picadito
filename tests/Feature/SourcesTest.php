<?php

namespace Tests\Feature;

use App\Admin\Sources;
use App\Admin\StatisticsExclusions;
use App\Duels\Duels;
use App\Http\Controllers\DuelController;
use App\Models\AdminUser;
use App\Models\Duel;
use App\Models\Source;
use App\Models\User;
use App\Support\Settings;
use App\Telegram\TelegramBot;
use App\Telegram\TelegramClient;
use App\Telegram\TelegramRanking;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Sleep;
use Tests\Support\FakeTelegramClient;

/** Difusión: un link por lugar, y lo que trae cada uno a la web y a Telegram. */
class SourcesTest extends BotTestCase
{
    private const PERSON = ['User-Agent' => 'Mozilla/5.0 (iPhone)'];

    private Source $reddit;

    private int $updateId = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
        config(['telegram.token' => '123:X']);
        $this->app->instance(TelegramClient::class, new FakeTelegramClient);
        app(Settings::class)->set('telegram_bot_username', 'bocho_test_bot');
        $this->reddit = Source::create(['code' => 'reddit', 'name' => 'Reddit']);
    }

    private function tgSay(string $text, int $from): void
    {
        $this->postJson('/webhook/telegram', ['update_id' => ++$this->updateId, 'message' => ['message_id' => 1, 'chat' => ['id' => $from, 'type' => 'private'],
            'from' => ['id' => $from, 'first_name' => 'Persona'], 'text' => $text]], ['X-Telegram-Bot-Api-Secret-Token' => TelegramBot::webhookSecret()])->assertOk();
    }

    /** visitas, duelos, aceptados, nuevos, jugaron, volvieron */
    private function counts(): array
    {
        $row = app(Sources::class)->summary()->firstWhere('source.id', $this->reddit->id);

        return [$row->visits, $row->duels, $row->accepted, $row->joined, $row->played, $row->returned];
    }

    public function test_a_visit_is_remembered_and_counts_once_a_day(): void
    {
        $this->get('/duelos?de=REDDIT', self::PERSON)->assertOk()->assertCookie(Sources::COOKIE, 'reddit');
        $this->get('/?de=reddit', self::PERSON)->assertOk()->assertSee('?start=o-reddit', false);
        $this->get('/tateti?de=reddit', self::PERSON)->assertOk();
        $this->assertSame(1, $this->counts()[0]);
        $this->travelToBa('2026-12-01 10:00');
        $this->get('/?de=reddit', self::PERSON);
        $this->assertSame(2, $this->counts()[0]);

        $this->flushSession();
        $this->get('/?de=reddit', ['User-Agent' => 'WhatsApp/2.23'])->assertOk(); // la vista previa
        Cookie::flushQueuedCookies(); // entre pedidos de un mismo test, la cola no se vacía sola
        foreach (['/?de=otro', '/?de[]=reddit', '/?de=%27', '/'] as $path) {
            $this->get($path, self::PERSON)->assertOk()->assertCookieMissing(Sources::COOKIE)->assertSee('?start=jugar', false);
        }
        $this->assertSame(2, $this->counts()[0]);
    }

    public function test_web_duels_and_whoever_they_bring_count_for_the_source(): void
    {
        $lucas = str_repeat('l', 40);
        $this->withCookies([DuelController::COOKIE => $lucas, Sources::COOKIE => 'reddit'])->post('/tateti', ['name' => 'Lucas'])->assertRedirect();
        $duel = Duel::sole();
        $this->assertSame([$this->reddit->id, [0, 1, 0, 0, 0, 0]], [$duel->source_id, $this->counts()]);

        // La rival entra por Telegram y es nueva: también la trajo ese lugar.
        $this->tgSay("/start d-{$duel->code}", 900);
        $this->tgSay('ARRANCO', 900);
        $this->tgSay('Caro', 900);
        $this->assertSame($this->reddit->id, User::where('telegram_id', '900')->sole()->source_id);
        $this->assertSame([0, 1, 1, 1, 0, 0], $this->counts());

        // Lo que arme ella después también cuenta; lo de quien no vino de ahí, no.
        app(Duels::class)->create(User::where('telegram_id', '900')->sole(), 'Caro');
        app(Duels::class)->create(str_repeat('z', 40), 'Otro');
        $this->assertSame(2, $this->counts()[1]);

        Duel::query()->delete();
        $this->assertSame([0, 2, 1, 1, 0, 0], $this->counts());
    }

    public function test_new_telegram_accounts_and_if_they_come_back(): void
    {
        $old = $this->player('Vieja', ['wa_id' => null, 'telegram_id' => '800']);
        $this->tgSay('/start o-reddit', 800);
        $this->assertNull($old->refresh()->source_id);

        $this->tgSay('/start o-reddit', 901);
        $this->tgSay('/start o-noexiste', 902);
        $new = User::where('telegram_id', '901')->sole();
        $this->assertSame([$this->reddit->id, null], [$new->source_id, User::where('telegram_id', '902')->sole()->source_id]);
        $this->assertSame([0, 0, 0, 1, 0, 0], $this->counts());

        $this->finished($new, $this->challengeOn('2026-11-30'), 70, '2026-11-30 11:00');
        app(TelegramRanking::class)->record($new, 'mines', '2026-11-30', 50); // el mismo día: todavía no volvió
        $this->assertSame([1, 0], array_slice($this->counts(), 4));
        app(TelegramRanking::class)->record($new, 'lights', '2026-12-01', 50);
        $this->assertSame([1, 1], array_slice($this->counts(), 4));

        app(StatisticsExclusions::class)->toggle($new);
        $this->assertSame([0, 0, 0], array_slice($this->counts(), 3));
    }

    public function test_the_admin_creates_links_and_only_deletes_unused_ones(): void
    {
        $this->actingAs($this->admin, 'admin')->get(route('admin.sources'))->assertOk()->assertSee('/duelos?de=reddit', false)
            ->assertSee('https://t.me/bocho_test_bot?start=o-reddit', false)->assertSee('Borrar');
        foreach (['TikTok de Bocho ñandú', 'TikTok de Bocho ñandú', '¡¡!!', str_repeat('largo ', 10)] as $name) {
            $this->post(route('admin.sources.store'), ['name' => $name])->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->post(route('admin.sources.store'), ['name' => ''])->assertSessionHasErrors('name');
        $codes = Source::orderBy('id')->pluck('code')->all();
        $this->assertSame(['reddit', 'tiktok-de-bocho-nandu', 'tiktok-de-bocho-nandu-2', 'link'], array_slice($codes, 0, 4));
        foreach ($codes as $code) {
            $this->assertSame($code, Source::byCode($code)?->code);
        }

        app(Sources::class)->count($this->reddit->id, 'visits');
        $this->delete(route('admin.sources.destroy', $this->reddit))->assertSessionHas('warning');
        $this->delete(route('admin.sources.destroy', Source::byCode('link')))->assertSessionHas('status');
        $this->assertSame([true, false], [Source::byCode('reddit') !== null, Source::byCode('link') !== null]);

        $viewer = AdminUser::create(['email' => 'mira@example.com', 'password_hash' => 'x', 'role' => 'viewer']);
        $this->actingAs($viewer, 'admin')->get(route('admin.sources'))->assertOk()->assertDontSee('Crear links');
        $this->actingAs($viewer, 'admin')->post(route('admin.sources.store'), ['name' => 'X'])->assertForbidden();
    }
}

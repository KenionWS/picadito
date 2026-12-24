<?php

namespace Tests\Feature;

use App\Models\League;
use App\Models\ResultsBroadcast;
use App\Models\Setting;
use App\Models\User;
use App\Models\WeeklyNotice;
use App\Support\Settings;
use App\Telegram\TelegramClient;
use App\Telegram\TelegramRanking;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Sleep;
use Tests\Support\FakeTelegramClient;

/** Ranking de la semana de los domingos y horario de los envíos automáticos. */
class WeeklyRankingTest extends BotTestCase
{
    private FakeTelegramClient $tg;

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
        config(['telegram.token' => 'token', 'telegram.username' => 'BochoBot']);
        $this->tg = new FakeTelegramClient;
        $this->app->instance(TelegramClient::class, $this->tg);
        app(Settings::class)->set('release_hour', '10:00');
    }

    private function onTelegram(string $alias, string $id, array $attributes = []): User
    {
        return $this->player($alias, $attributes + ['wa_id' => null, 'telegram_id' => $id, 'last_inbound_at' => now()->subDays(5)]);
    }

    /** @return string[] */
    private function chats(): array
    {
        return array_map('strval', array_column($this->tg->calls, 'chat_id'));
    }

    public function test_goes_out_once_on_sunday_to_those_who_scored(): void
    {
        $monday = $this->challengeOn('2026-11-30');
        $this->finished($this->onTelegram('Ana', '801'), $monday, 90, '2026-11-30 12:00');
        $this->finished($this->onTelegram('Off', '802', ['notify_results' => false]), $monday, 80, '2026-11-30 12:00');
        $this->finished($this->onTelegram('Pausa', '803', ['bot_paused' => true]), $monday, 80, '2026-11-30 12:00');
        $this->finished($this->onTelegram('Bloqueo', '804', ['telegram_blocked' => true]), $monday, 80, '2026-11-30 12:00');
        $this->onTelegram('NoJugo', '805');
        $wa = $this->player('Wa');
        $this->finished($wa, $monday, 70, '2026-11-30 12:00');

        foreach (['2026-12-05 20:00', '2026-12-06 19:59', '2026-12-06 22:00', '2026-12-07 20:00'] as $moment) {
            $this->travelToBa($moment);
            $this->artisan('weekly:send')->assertSuccessful();
            $this->assertSame([], $this->chats(), $moment);
        }

        $this->travelToBa('2026-12-06 20:07'); // el cron se salteó unos minutos
        $wa->update(['last_inbound_at' => now()]);
        $this->artisan('weekly:send');
        $this->artisan('weekly:send');
        $this->assertSame(['801'], $this->chats());
        $this->assertCount(0, $this->wa->sent);
        $this->assertSame('2026-11-30', WeeklyNotice::sole()->week_start->toDateString());

        // Con WhatsApp prendido entra quien escribió en las últimas 24 h.
        app(Settings::class)->set('weekly_whatsapp', true);
        $this->artisan('weekly:send');
        $this->assertSame([$wa->wa_id], array_column($this->wa->sent, 'to'));
        $this->assertSame(['801'], $this->chats());
    }

    public function test_message_has_top_own_place_leagues_extras_and_play_button(): void
    {
        $monday = $this->challengeOn('2026-11-30');
        for ($i = 1; $i <= 11; $i++) {
            $this->finished($this->player("Jugador$i"), $monday, 100 - $i, '2026-11-30 12:00');
        }
        $ana = $this->onTelegram('Ana', '801');
        $this->finished($ana, $monday, 10, '2026-11-30 12:00');
        $league = League::create(['name' => 'Los Pibes', 'code' => 'ABC123', 'owner_user_id' => $ana->id, 'status' => 'active']);
        $league->members()->attach([$ana->id, User::where('alias', 'Jugador3')->value('id')], ['joined_at' => now()]);
        app(TelegramRanking::class)->record($ana, 'mines', '2026-12-01', 55);

        $this->travelToBa('2026-12-06 20:00');
        $this->artisan('weekly:send');

        $message = $this->tg->last();
        $text = $message['text'];
        foreach (['30/11 al 06/12', 'Jugador10', '12. Ana · 10', '#12 de 12 con 10 puntos', 'Los Pibes: puesto #2 de 2', 'Juegos de Telegram', 'Ana · 55', 'hasta mañana a las 10:00'] as $part) {
            $this->assertStringContainsString($part, $text);
        }
        $this->assertStringNotContainsString('Jugador11', $text);
        $this->assertStringNotContainsString('{', $text);
        $this->assertStringContainsString('JUGAR', json_encode($message['reply_markup']));
    }

    public function test_only_extras_also_counts_on_telegram(): void
    {
        app(TelegramRanking::class)->record($this->onTelegram('Extra', '806'), 'mines', '2026-12-01', 30);

        $this->travelToBa('2026-12-06 20:00');
        $this->artisan('weekly:send');

        $this->assertSame(['806'], $this->chats());
        $this->assertStringContainsString('Esta semana todavía no sumaste', $this->tg->last()['text']);
    }

    public function test_can_be_turned_off(): void
    {
        $this->finished($this->onTelegram('Ana', '801'), $this->challengeOn('2026-11-30'), 90, '2026-11-30 12:00');
        app(Settings::class)->set('weekly_auto', false);
        $this->travelToBa('2026-12-06 20:00');
        $this->artisan('weekly:send');
        $this->assertSame([], $this->chats());
    }

    public function test_daily_summary_still_goes_out_if_the_cron_was_late_and_only_once(): void
    {
        $this->finished($this->onTelegram('Ana', '801'), $this->challengeOn('2026-11-30'), 90, '2026-11-30 12:00');

        foreach (['2026-11-30 20:59', '2026-11-30 23:00'] as $moment) {
            $this->travelToBa($moment);
            $this->artisan('results:send', ['--auto' => true])->assertSuccessful();
            $this->assertSame(0, ResultsBroadcast::count(), $moment);
        }

        $this->travelToBa('2026-11-30 21:12');
        app(Settings::class)->set('results_auto', false);
        $this->artisan('results:send', ['--auto' => true]);
        $this->assertSame(0, ResultsBroadcast::count());

        app(Settings::class)->set('results_auto', true);
        $this->artisan('results:send', ['--auto' => true]);
        $this->artisan('results:send', ['--auto' => true]);
        $this->assertSame(1, ResultsBroadcast::count());
        $this->assertSame(['801'], $this->chats());
    }

    public function test_sends_are_set_from_the_admin(): void
    {
        $this->actingAs($this->admin, 'admin')->get(route('admin.settings'))->assertOk()
            ->assertSee('Envíos automáticos')->assertSee('Ranking de la semana')->assertSee('También por WhatsApp');

        $this->post(route('admin.settings.sends'), ['results_hour' => '09:00', 'weekly_hour' => '19:30'])->assertSessionHasErrors('results_hour');
        $this->post(route('admin.settings.sends'), ['results_hour' => '21:30', 'weekly_hour' => '19:30', 'weekly_auto' => '1', 'results_whatsapp' => '1'])->assertSessionHasNoErrors();

        $settings = app(Settings::class);
        $this->assertSame(['21:30', '19:30', true, false, true, false, false], array_map(fn ($key) => $settings->get($key),
            ['results_hour', 'weekly_hour', 'weekly_auto', 'weekly_whatsapp', 'results_whatsapp', 'results_auto', 'daily_notice_enabled']));
        $this->post(route('admin.settings.release'), ['release_hour' => '20:00'])->assertSessionHasErrors('release_hour');
    }

    public function test_migration_keeps_the_whatsapp_choice(): void
    {
        $migration = require database_path('migrations/2026_12_24_000001_ranking_semanal.php');
        Setting::updateOrCreate(['key' => 'whatsapp_auto_messages'], ['value' => true]);
        Schema::drop('weekly_notices');
        $migration->up();

        $settings = app(Settings::class);
        $settings->flush();
        $this->assertSame([true, true, false], array_map(fn ($key) => $settings->get($key), ['daily_notice_whatsapp', 'results_whatsapp', 'weekly_whatsapp']));
        $this->assertFalse(Setting::where('key', 'whatsapp_auto_messages')->exists());
    }
}

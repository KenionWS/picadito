<?php

namespace Tests\Feature;

use App\Admin\MessageUsage;
use App\Models\AdminUser;
use App\Models\DailyNotice;
use App\Models\Message;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Support\Facades\Cache;

/** Aviso diario a la hora de salida y contador de mensajes contra los gratis de Meta. */
class DailyNoticeTest extends BotTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        app(Settings::class)->set('release_hour', '10:00');
        app(Settings::class)->set('daily_notice_whatsapp', true);
    }

    public function test_notifies_at_release_everyone_who_wrote_in_the_last_24_hours_once(): void
    {
        $played = $this->player('Jugo', ['last_inbound_at' => now()->addMinutes(5), 'current_streak' => 3]); // lunes 10:05
        $this->player('Viejo', ['last_inbound_at' => now()->subHour()]);
        $this->player('SinAvisos', ['last_inbound_at' => now()->addHour(), 'notify_daily' => false]);
        $this->player('Baja', ['last_inbound_at' => now()->addHour(), 'status' => 'unsubscribed']);
        $this->player('Pausado', ['last_inbound_at' => now()->addHour(), 'bot_paused' => true]);
        $this->player('Test', ['last_inbound_at' => now()->addHour(), 'is_test' => true]);

        $this->travelToBa('2026-12-01 09:59');
        $this->artisan('daily:notify');
        $this->assertCount(0, $this->wa->sent);

        $this->travelToBa('2026-12-01 10:00');
        $this->artisan('daily:notify')->assertSuccessful();
        $this->artisan('daily:notify')->assertSuccessful();

        $this->assertCount(1, $this->wa->sent);
        $body = $this->wa->bodies($played->wa_id)[0];
        $this->assertStringContainsString('*Ordená*: ordená 5 cosas', $body);
        $this->assertStringContainsString('3 días de racha', $body);
        $this->assertSame('JUGAR', $this->wa->sent[0]['interactive']['action']['buttons'][0]['reply']['id']);
        $this->assertSame('sent', DailyNotice::sole()->status);
    }

    public function test_skips_who_already_wrote_after_release_and_stops_after_an_hour(): void
    {
        $this->travelToBa('2026-12-01 10:03');
        $this->player('Temprano', ['last_inbound_at' => now()->subMinute()]);
        $this->artisan('daily:notify');
        $this->assertCount(0, $this->wa->sent);

        $this->player('Tarde', ['last_inbound_at' => now()->subHours(5)]);
        $this->travelToBa('2026-12-01 11:00');
        $this->artisan('daily:notify');
        $this->assertCount(0, $this->wa->sent);
    }

    public function test_admin_button_sends_at_any_hour_to_active_people_who_have_not_played(): void
    {
        $this->travelToBa('2026-12-01 15:00');
        $challenge = $this->challengeOn('2026-12-01');
        $written = $this->player('EscribioHoy', ['last_inbound_at' => now()->subHour()]);
        $yesterday = $this->player('Ayer', ['last_inbound_at' => now()->subHours(20)]);
        $this->player('Viejo', ['last_inbound_at' => now()->subHours(30)]);
        $this->finished($this->player('YaJugo'), $challenge, 80, '2026-12-01 12:00');

        $this->actingAs($this->admin, 'admin')->get(route('admin.challenge'))->assertOk()->assertSee('Mandar el juego de hoy')->assertSee('2 por avisar');
        $this->post(route('admin.challenge.notice', $challenge))->assertSessionHas('status', 'Aviso: 2 enviados.');
        $this->post(route('admin.challenge.notice', $challenge))->assertSessionHas('status', 'Aviso: 0 enviados.');
        $this->assertEqualsCanonicalizing([$written->wa_id, $yesterday->wa_id], array_column($this->wa->sent, 'to'));

        $viewer = AdminUser::create(['email' => 'viewer@bocho.test', 'password_hash' => 'secret-123', 'role' => 'viewer']);
        $this->actingAs($viewer, 'admin')->post(route('admin.challenge.notice', $challenge))->assertForbidden();

        $this->travelToBa('2026-12-02 11:00');
        $this->actingAs($this->admin, 'admin')->post(route('admin.challenge.notice', $challenge))->assertSessionHasErrors('notice');
    }

    public function test_opening_the_page_publishes_todays_game_when_the_cron_did_not(): void
    {
        $this->travelToBa('2026-12-01 15:00');
        $this->actingAs($this->admin, 'admin')->get(route('admin.challenge'))->assertOk()->assertSee('Ordená #1')->assertSee('Mandar el juego de hoy');
    }

    public function test_can_be_turned_off_and_the_hour_changed_from_the_admin(): void
    {
        $this->actingAs($this->admin, 'admin')->post(route('admin.settings.release'), ['release_hour' => '22:00'])->assertSessionHasErrors('release_hour');
        $this->actingAs($this->admin, 'admin')->post(route('admin.settings.release'), ['release_hour' => '09:30'])->assertSessionHasNoErrors();
        $this->assertSame('09:30', app(Settings::class)->get('release_hour'));
        $this->post(route('admin.settings.sends'), ['results_hour' => '21:00', 'weekly_hour' => '20:00'])->assertSessionHasNoErrors();
        $this->assertFalse(app(Settings::class)->get('daily_notice_enabled'));

        $this->player('Jugo', ['last_inbound_at' => now()]);
        $this->travelToBa('2026-12-01 09:30');
        $this->artisan('daily:notify');
        $this->assertCount(0, $this->wa->sent);

        $this->actingAs($this->admin, 'admin')->get(route('admin.settings'))->assertSee('El cron del servidor no está corriendo');
        Cache::forever('bocho:cron-last-run', now()->timestamp);
        $this->actingAs($this->admin, 'admin')->get(route('admin.settings'))->assertSee('Cron funcionando');
    }

    public function test_opt_out_works_in_the_middle_of_a_game_and_can_be_undone(): void
    {
        $this->onboardSim();
        $this->assertSame('avisos_no', $this->sim('Avisos no')->json('intent'));
        $this->assertFalse($this->simUser()->notify_daily);
        $this->sim('menu');
        $this->assertSame('avisos_si', $this->sim('avisos sí')->json('intent'));
        $this->assertTrue($this->simUser()->notify_daily);
    }

    public function test_tapping_play_on_the_notice_starts_the_new_game_even_with_yesterdays_unfinished(): void
    {
        $this->onboardSim(); // deja la Palabra oculta del lunes a medias
        $this->travelToBa('2026-12-01 10:00');
        $this->assertStringContainsString('Ordená', json_encode($this->sim('JUGAR', 'Jugar')->json(), JSON_UNESCAPED_UNICODE));
    }

    public function test_counter_uses_this_months_real_messages_and_meta_pricing(): void
    {
        config(['whatsapp.free_service_messages' => 3]);
        $user = $this->player('Real');
        $make = fn (User $u, string $status, string $id, $at = null) => Message::create(['user_id' => $u->id, 'direction' => 'out', 'type' => 'text',
            'body' => 'x', 'sent_by' => 'bot', 'delivery_status' => $status, 'wa_message_id' => $id, 'created_at' => $at ?? now()]);
        foreach (range(1, 5) as $i) {
            $make($user, 'sent', "wamid.$i");
        }
        $make($user, 'failed', 'wamid.f');
        $make($user, 'sent', 'wamid.old', now()->subMonthNoOverflow());
        $make($this->player('Sim', ['is_test' => true]), 'sent', 'wamid.sim');

        $this->webhook(['entry' => [['changes' => [['field' => 'messages', 'value' => [
            'metadata' => ['phone_number_id' => config('whatsapp.phone_number_id')],
            'statuses' => [['id' => 'wamid.5', 'status' => 'delivered', 'pricing' => ['billable' => true, 'type' => 'regular', 'category' => 'service']]],
        ]]]]]])->assertOk();

        $usage = app(MessageUsage::class)->current();
        $this->assertSame([5, 2, 0, 1, 1, 100], [$usage['total'], $usage['extra'], $usage['left'], $usage['billed'], $usage['failed'], $usage['percent']]);
        $this->assertEqualsWithDelta(0.052, $usage['cost'], 0.0001);

        $this->actingAs($this->admin, 'admin')->get(route('admin.challenge'))->assertOk()
            ->assertSee('Mensajes de WhatsApp este mes')->assertSee('US$ 0,05')->assertSee('medio de pago');
    }
}

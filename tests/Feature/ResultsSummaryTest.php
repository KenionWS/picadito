<?php

namespace Tests\Feature;

use App\Games\ResultsSummary;
use App\Models\DailyChallenge;
use App\Models\League;
use App\Models\Message;
use App\Models\ResultsBroadcast;
use App\Models\ResultsDelivery;
use App\Support\Settings;
use Illuminate\Support\Sleep;

class ResultsSummaryTest extends BotTestCase
{
    private DailyChallenge $monday;

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
        app(Settings::class)->set('whatsapp_auto_messages', true);
        $this->travelToBa('2026-11-30 21:00');
        $this->monday = $this->challengeOn('2026-11-30');
    }

    public function test_sends_summary_only_to_eligible_players(): void
    {
        $ana = $this->player('Ana');
        $this->finished($ana, $this->monday, 90, '2026-11-30 09:00');
        $this->finished($this->player('Lost'), $this->monday, 0, '2026-11-30 09:00', 'lost');

        $this->finished($this->player('OptOut', ['notify_results' => false]), $this->monday, 80, '2026-11-30 09:00');
        $this->finished($this->player('Paused', ['bot_paused' => true]), $this->monday, 80, '2026-11-30 09:00');
        $this->finished($this->player('Tester', ['is_test' => true]), $this->monday, 80, '2026-11-30 09:00');
        $this->finished($this->player('Baja', ['status' => 'unsubscribed']), $this->monday, 80, '2026-11-30 09:00');
        $this->finished($this->player('Viejo', ['last_inbound_at' => now()->subHours(24)]), $this->monday, 80, '2026-11-30 09:00');
        $this->finished($this->player('Medias'), $this->monday, 0, '2026-11-30 09:00', 'in_progress');
        $this->player('NoJugo');

        $this->artisan('results:send')->assertSuccessful();

        $broadcast = ResultsBroadcast::sole();
        $this->assertSame('cron', $broadcast->triggered_by);
        $this->assertSame('done', $broadcast->status);
        $this->assertSame([2, 2, 0, 0], [$broadcast->eligible, $broadcast->sent, $broadcast->skipped, $broadcast->failed]);
        $this->assertCount(2, $this->wa->sent);

        $delivery = ResultsDelivery::where('user_id', $ana->id)->sole();
        $this->assertSame('sent', $delivery->status);
        $message = Message::findOrFail($delivery->message_id);
        $this->assertSame('results_summary', $message->intent);
        $this->assertSame('out', $message->direction);
    }

    public function test_content_has_top_5_position_streak_week_leagues_and_tomorrow_but_no_solution(): void
    {
        $ana = $this->player('Ana', ['current_streak' => 3]);
        foreach (['Beto' => 100, 'Caro' => 95, 'Dani' => 85, 'Euge' => 70, 'Fede' => 60] as $alias => $score) {
            $this->finished($this->player($alias), $this->monday, $score, '2026-11-30 09:00');
        }
        $this->finished($this->player('Gabi'), $this->monday, 0, '2026-11-30 09:00', 'lost');
        $this->finished($ana, $this->monday, 90, '2026-11-30 10:00');

        $league = League::create(['name' => 'Oficina', 'code' => 'OFI123', 'owner_user_id' => $ana->id]);
        $league->members()->attach([$ana->id => ['joined_at' => now()]]);

        $body = app(ResultsSummary::class)->message($this->monday, $ana)->body;

        $this->assertStringContainsString('📊 *Resultados de hoy* · Palabra oculta #1', $body);
        $this->assertStringContainsString('Jugaron 7 · 86% ganó', $body);
        $this->assertStringContainsString("🥇 Beto · 100\n🥈 Caro · 95\n🥉 Ana · 90\n4. Dani · 85\n5. Euge · 70", $body);
        $this->assertStringNotContainsString('Fede', $body);
        $this->assertStringContainsString('Vos: puesto #3 con 90 puntos', $body);
        $this->assertStringContainsString('Racha: 3 días', $body);
        $this->assertStringContainsString('Semana: puesto #3 de 7', $body);
        $this->assertStringContainsString('👥 Oficina: puesto #1 de 1', $body);
        $this->assertStringContainsString('Mañana: Ordená 🔢', $body);
        $this->assertStringContainsString("Usá el bocho.\n\nPara no recibir más este resumen", $body);
        $this->assertStringContainsString('RESULTADOS NO', $body);
        $this->assertStringNotContainsStringIgnoringCase($this->monday->snapshot['word'], $body);
    }

    public function test_second_run_only_sends_to_who_did_not_receive_it(): void
    {
        $this->finished($this->player('Ana'), $this->monday, 90, '2026-11-30 09:00');
        $this->artisan('results:send');

        $this->travelToBa('2026-11-30 22:30');
        $this->finished($this->player('Tarde', ['last_inbound_at' => now()]), $this->monday, 80, '2026-11-30 22:25');
        app(ResultsSummary::class)->start('2026-11-30', 'admin', $this->admin->id);

        $this->assertCount(2, $this->wa->sent);
        $this->assertSame(2, ResultsDelivery::count());
        $second = ResultsBroadcast::where('triggered_by', 'admin')->sole();
        $this->assertSame([1, 1], [$second->eligible, $second->sent]);
    }

    public function test_window_closed_at_send_time_is_skipped(): void
    {
        $ana = $this->player('Ana');
        $this->finished($ana, $this->monday, 90, '2026-11-30 09:00');

        // Entre que se arma la lista y se manda, la ventana de Ana se cierra.
        ResultsBroadcast::updated(function (ResultsBroadcast $b) use ($ana) {
            if ($b->status === 'sending') {
                $ana->update(['last_inbound_at' => now()->subHours(24)]);
            }
        });
        $this->artisan('results:send');

        $broadcast = ResultsBroadcast::sole();
        $this->assertSame([1, 0, 1], [$broadcast->eligible, $broadcast->sent, $broadcast->skipped]);
        $delivery = ResultsDelivery::sole();
        $this->assertSame(['skipped', 'window_closed'], [$delivery->status, $delivery->skip_reason]);
        $this->assertSame([], $this->wa->sent);
    }

    public function test_failed_send_is_counted(): void
    {
        $this->wa->fail = true;
        $this->finished($this->player('Ana'), $this->monday, 90, '2026-11-30 09:00');
        $this->artisan('results:send');

        $broadcast = ResultsBroadcast::sole();
        $this->assertSame([0, 1], [$broadcast->sent, $broadcast->failed]);
        $this->assertSame('failed', ResultsDelivery::sole()->status);
    }

    public function test_respects_rate_limit_of_20_per_second(): void
    {
        foreach (range(1, 3) as $i) {
            $this->finished($this->player("P$i"), $this->monday, 50, '2026-11-30 09:00');
        }
        $this->artisan('results:send');

        Sleep::assertSleptTimes(3); // una pausa de 50 ms por mensaje
    }

    public function test_resultados_no_turns_it_off(): void
    {
        $this->onboardSim();
        $this->sim('mate');
        $this->assertStringContainsString('no te mandamos más', $this->sim('RESULTADOS NO')->json('replies.0.body'));
        $this->assertFalse($this->simUser()->notify_results);

        $this->sim('resultados si');
        $this->assertTrue($this->simUser()->notify_results);
    }

    public function test_no_challenge_finishes_empty(): void
    {
        $this->artisan('results:send', ['--date' => '2026-12-01'])->assertSuccessful();

        $this->assertSame('done', ResultsBroadcast::sole()->status);
        $this->assertSame([], $this->wa->sent);
    }
}

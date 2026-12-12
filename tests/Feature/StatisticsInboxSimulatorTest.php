<?php

namespace Tests\Feature;

use App\Admin\Statistics;
use App\Games\ContentFingerprint;
use App\Models\AdminUser;
use App\Models\ContentItem;
use App\Models\DailyChallenge;
use App\Models\DailyNotice;
use App\Models\GameType;
use App\Models\Message;
use App\Models\Play;
use App\Models\User;
use Carbon\CarbonImmutable;

/** Estadísticas por día, bandeja de conversaciones y simulador con cualquier contenido. */
class StatisticsInboxSimulatorTest extends BotTestCase
{
    private function asAdmin(): static
    {
        return $this->actingAs($this->admin, 'admin');
    }

    private function notice(User $user, string $day, string $delivery, string $at): void
    {
        $at = CarbonImmutable::parse($at, 'America/Argentina/Buenos_Aires');
        $message = new Message(['user_id' => $user->id, 'direction' => 'out', 'type' => 'text', 'body' => 'aviso', 'sent_by' => 'bot', 'delivery_status' => $delivery]);
        $message->created_at = $at;
        $message->save();
        $notice = new DailyNotice(['game_day' => $day, 'user_id' => $user->id, 'message_id' => $message->id, 'status' => $delivery === 'failed' ? 'failed' : 'sent']);
        $notice->created_at = $at;
        $notice->save();
    }

    // --- Estadísticas -------------------------------------------------------------------------

    public function test_day_statistics_retention_and_notice_funnel(): void
    {
        $monday = $this->challengeOn('2026-11-30');
        [$ana, $beto, $caro, $dani] = array_map(fn ($a) => $this->player($a), ['Ana', 'Beto', 'Caro', 'Dani']);
        $this->finished($ana, $monday, 90, '2026-11-30 12:00');
        $this->finished($beto, $monday, 50, '2026-11-30 12:00');
        $this->finished($caro, $monday, 0, '2026-11-30 12:00', 'lost');
        $this->finished($this->player('Test', ['is_test' => true]), $monday, 100, '2026-11-30 12:00');

        $this->travelToBa('2026-12-01 20:00');
        $tuesday = $this->challengeOn('2026-12-01');
        $this->finished($beto, $tuesday, 80, '2026-12-01 08:30'); // antes del aviso: no cuenta como respuesta al aviso
        $this->notice($beto, '2026-12-01', 'read', '2026-12-01 10:00');
        $this->notice($ana, '2026-12-01', 'sent', '2026-12-01 10:00'); // sin confirmación de entrega, pero jugó
        $this->finished($ana, $tuesday, 60, '2026-12-01 11:00', 'lost');
        $this->notice($caro, '2026-12-01', 'delivered', '2026-12-01 10:00');
        $this->finished($dani, $tuesday, 100, '2026-12-01 11:30');

        $s = app(Statistics::class)->day($tuesday);
        $this->assertSame([3, 1, 3, 2, 67], [$s['players'], $s['new'], $s['previous_players'], $s['retained'], $s['retained_pct']]);
        $this->assertSame([67, 80], [$s['win_pct'], $s['avg_score']]);
        $this->assertSame(2, $s['hours'][11]);
        $n = $s['notice'];
        $this->assertSame([3, 3, 1, 33, ['Beto', 'Caro']], [$n['sent'], $n['arrived'], $n['played'], $n['played_pct'], $n['missing']->pluck('alias')->all()]);

        $rows = app(Statistics::class)->evolution();
        $this->assertSame([[3, 3, null, null], [3, 1, 67, 33]], $rows->map(fn ($r) => [$r->players, $r->new, $r->retained_pct, $r->notice_pct])->all());
        $this->assertSame([2, 67], [app(Statistics::class)->byGame($rows)->first()->days, app(Statistics::class)->byGame($rows)->first()->win_pct]);
    }

    public function test_new_and_total_users_follow_the_game_day(): void
    {
        foreach ([['Ana', '2026-11-30 12:00'], ['Beto', '2026-12-01 07:30'], ['Caro', '2026-12-01 08:30']] as [$alias, $at]) {
            $this->player($alias)->forceFill(['created_at' => CarbonImmutable::parse($at, 'America/Argentina/Buenos_Aires')])->save();
        }
        $this->player('SinNombre', ['alias' => null, 'status' => 'onboarding'])
            ->forceFill(['alias' => null, 'created_at' => CarbonImmutable::parse('2026-12-01 09:00', 'America/Argentina/Buenos_Aires')])->save();
        $this->player('Test', ['is_test' => true]);

        $users = app(Statistics::class)->users(['2026-11-29', '2026-11-30', '2026-12-01']);
        // Beto escribió a las 7:30, antes de que saliera el juego del 1/12: todavía es el día de juego anterior.
        $this->assertSame([[0, 0, 0], [2, 2, 2], [2, 1, 4]], array_map(fn ($u) => [$u->new, $u->named, $u->total], array_values($users)));

        $this->travelToBa('2026-12-01 20:00');
        $this->asAdmin()->get(route('admin.statistics'))->assertOk()->assertSee('usuarios nuevos')->assertSee('usuarios en total');
    }

    public function test_voided_days_do_not_count(): void
    {
        $challenge = $this->challengeOn('2026-11-30');
        $this->finished($this->player('Ana'), $challenge, 90, '2026-11-30 10:00');
        $challenge->update(['status' => 'voided']);
        Play::query()->update(['status' => 'voided']);

        $row = app(Statistics::class)->evolution()->sole();
        $this->assertTrue($row->voided);
        $this->assertSame(0, $row->players);
        $this->asAdmin()->get(route('admin.statistics'))->assertOk()->assertSee('se anuló');
    }

    public function test_statistics_page_shows_any_day_with_both_rankings(): void
    {
        $this->asAdmin()->get(route('admin.statistics'))->assertOk()->assertSee('No hay juego publicado');

        $monday = $this->challengeOn('2026-11-30');
        $this->finished($this->player('SoloLunes'), $monday, 90, '2026-11-30 12:00');
        $this->travelToBa('2026-12-01 20:00');
        $this->challengeOn('2026-12-01');

        $this->asAdmin()->get(route('admin.statistics', ['dia' => '2026-11-30']))->assertOk()
            ->assertViewHas('daily', fn ($d) => $d->pluck('alias')->all() === ['SoloLunes'])
            ->assertViewHas('weekly', fn ($w) => $w->pluck('points')->all() === [90])
            ->assertViewHas('nextDay', '2026-12-01')->assertSee('Ranking semanal');
        $this->get(route('admin.statistics'))->assertViewHas('daily', fn ($d) => $d->isEmpty())->assertViewHas('previousDay', '2026-11-30');
        $this->get(route('admin.statistics', ['dia' => 'cualquiera']))->assertOk()->assertViewHas('day', '2026-12-01');
        $this->get(route('admin.statistics', ['dia' => '2026-02-31']))->assertOk()->assertViewHas('day', '2026-12-01');
    }

    // --- Conversaciones -----------------------------------------------------------------------

    public function test_inbox_filters_panel_and_list_fragments(): void
    {
        [$ana, $beto] = [$this->player('Ana'), $this->player('Beto', ['bot_paused' => true])];
        Message::create(['user_id' => $ana->id, 'direction' => 'in', 'type' => 'text', 'body' => 'qué es esto', 'sent_by' => 'user', 'understood' => false]);
        Message::create(['user_id' => $ana->id, 'direction' => 'out', 'type' => 'text', 'body' => 'No te entendí', 'sent_by' => 'bot']);
        Message::create(['user_id' => $beto->id, 'direction' => 'in', 'type' => 'text', 'body' => 'jugar', 'sent_by' => 'user', 'understood' => true]);
        $this->sim('hola');

        $names = fn (array $params) => $this->asAdmin()->get(route('admin.conversations', $params))->assertOk()->viewData('users')->pluck('alias')->all();
        $this->assertSame(['Beto', 'Ana'], $names([]));
        $this->assertSame(['Ana'], $names(['estado' => 'sin_entender']));
        $this->assertSame(['Beto'], $names(['estado' => 'pausadas']));
        $this->assertSame([], $names(['estado' => 'bloqueadas']));
        $this->assertCount(1, $names(['estado' => 'prueba']));
        $this->assertSame(['Ana'], $names(['q' => 'an'])); // sin dígitos no busca por teléfono

        $this->get(route('admin.conversations', ['lista' => 1]))->assertSee('Bot: No te entendí')->assertDontSee('<html', false);
        $this->get(route('admin.conversations.show', [$ana, 'panel' => 1]))->assertSee('Últimas partidas')->assertDontSee('<html', false);
        $this->get(route('admin.conversations.show', $ana))->assertSee('<html', false)->assertSee('conv-data', false)->assertSee('Beto');
    }

    public function test_older_messages_and_json_reply(): void
    {
        $user = $this->player('Ana');
        foreach (range(1, 60) as $i) {
            $ids[] = Message::create(['user_id' => $user->id, 'direction' => 'in', 'type' => 'text', 'body' => "m$i", 'sent_by' => 'user'])->id;
        }

        $data = $this->asAdmin()->get(route('admin.conversations.show', [$user, 'panel' => 1]))->viewData('data');
        $this->assertSame([50, true, $ids[10]], [count($data['messages']), $data['has_older'], $data['messages'][0]['id']]);
        $this->getJson(route('admin.conversations.poll', [$user, 'before' => $ids[10]]))
            ->assertJsonCount(10, 'messages')->assertJsonPath('has_older', false)->assertJsonPath('messages.0.body', 'm1')->assertJsonPath('messages.0.day', 'Hoy');

        $this->postJson(route('admin.conversations.reply', $user), ['text' => 'Hola'])->assertOk();
        $this->assertSame(['Hola'], $this->wa->bodies($user->wa_id));
        $user->update(['last_inbound_at' => now()->subHours(25)]);
        $this->postJson(route('admin.conversations.reply', $user), ['text' => 'Hola'])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, '24 h'));
    }

    // --- Simulador ----------------------------------------------------------------------------

    public function test_simulator_plays_unpublished_content_of_every_game_without_side_effects(): void
    {
        $this->asAdmin()->get(route('admin.simulator'))->assertOk()->assertSee('Probar cualquier juego');

        foreach (GameType::all() as $game) {
            $item = ContentItem::where('game_type_id', $game->id)->firstOrFail();
            $status = $item->status;
            $this->postJson(route('admin.simulator.preview'), ['content_item_id' => $item->id])
                ->assertOk()->assertJsonPath('intent', 'preview_start')->assertJsonPath('previewing', fn ($p) => str_contains($p, $game->name));
            $this->assertStringStartsWith('preview_', $this->sim('hola')->json('intent'), $game->code);
            $this->assertStringContainsString($game->name, $this->sim('reglas')->json('replies.0.body'));
            $this->assertSame($status, $item->fresh()->status);
        }

        $this->assertSame([0, 0], [DailyChallenge::count(), Play::count()]);
        $this->assertCount(0, $this->wa->sent);
    }

    public function test_preview_finishes_like_the_real_game_and_returns_to_the_bot(): void
    {
        $this->onboardSim();
        $this->sim('gambeta'); // ya jugó el de hoy
        $streak = $this->simUser()->current_streak;

        $payload = ['word' => 'Bandurria', 'category' => 'Música'];
        $item = ContentItem::create(['game_type_id' => GameType::where('code', 'hangman')->value('id'), 'payload' => $payload, 'status' => 'draft',
            'fingerprint' => app(ContentFingerprint::class)->for('hangman', $payload)]);

        foreach ([1, 2] as $time) { // se puede repetir
            $this->asAdmin()->postJson(route('admin.simulator.preview'), ['content_item_id' => $item->id])->assertOk();
            $end = $this->sim('bandurria');
            $this->assertSame(['preview_finished', null], [$end->json('intent'), $end->json('previewing')]);
            $this->assertStringContainsString('BANDURRIA', json_encode($end->json('replies'), JSON_UNESCAPED_UNICODE));
        }
        $this->assertSame([1, $streak], [Play::count(), $this->simUser()->current_streak]);
        $this->assertSame('already_played', $this->sim('jugar')->json('intent'));

        // MENU y "Salir" cierran la prueba.
        $this->postJson(route('admin.simulator.preview'), ['content_item_id' => $item->id]);
        $this->assertNull($this->sim('menu')->json('previewing'));
        $this->postJson(route('admin.simulator.preview'), ['content_item_id' => $item->id]);
        $this->postJson(route('admin.simulator.preview.stop'))->assertOk();
        $this->assertStringStartsNotWith('preview_', (string) $this->sim('racha')->json('intent'));
    }

    public function test_preview_rejects_broken_content_and_viewers(): void
    {
        $item = ContentItem::create(['game_type_id' => GameType::where('code', 'hangman')->value('id'), 'payload' => ['word' => ''], 'status' => 'draft', 'fingerprint' => 'roto']);
        $this->asAdmin()->postJson(route('admin.simulator.preview'), ['content_item_id' => $item->id])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'falta algo'));

        $viewer = AdminUser::create(['email' => 'viewer@bocho.test', 'password_hash' => 'secret-123', 'role' => 'viewer']);
        $this->actingAs($viewer, 'admin')->postJson(route('admin.simulator.preview'), ['content_item_id' => $item->id])->assertForbidden();
        $this->actingAs($viewer, 'admin')->get(route('admin.statistics'))->assertOk();
    }
}

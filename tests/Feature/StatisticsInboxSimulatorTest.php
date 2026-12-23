<?php

namespace Tests\Feature;

use App\Admin\Invitations;
use App\Admin\Statistics;
use App\Duels\Duels;
use App\Games\ContentFingerprint;
use App\Models\AdminUser;
use App\Models\ContentItem;
use App\Models\DailyChallenge;
use App\Models\DailyNotice;
use App\Models\Duel;
use App\Models\GameType;
use App\Models\Message;
use App\Models\PhotoGame;
use App\Models\Play;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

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

    public function test_starting_over_ignores_what_came_before_and_can_be_undone(): void
    {
        $ba = fn (string $at) => CarbonImmutable::parse($at, 'America/Argentina/Buenos_Aires');
        $monday = $this->challengeOn('2026-11-30');
        [$yo, $ana, $beto] = array_map(fn ($a) => $this->player($a), ['Yo', 'Ana', 'Beto']);
        $yo->forceFill(['referred_by_user_id' => $ana->id, 'created_at' => $ba('2026-11-30 10:00')])->save();
        $this->finished($yo, $monday, 90, '2026-11-30 12:00');
        $this->travelToBa('2026-12-01 12:00');
        $tuesday = $this->challengeOn('2026-12-01');
        $this->finished($yo, $tuesday, 90, '2026-12-01 11:00');
        $this->notice($yo, '2026-12-01', 'read', '2026-12-01 10:00');
        $visits = fn (int $opens, int $clicks) => DB::table('invitation_visits')->updateOrInsert(['game_day' => '2026-12-01', 'kind' => 'challenge'], ['opens' => $opens, 'clicks' => $clicks]);
        $visits(5, 3);
        app(Duels::class)->create(str_repeat('a', 40), 'Prueba');
        Duel::query()->toBase()->update(['created_at' => $ba('2026-12-01 11:59')]);

        $this->asAdmin()->get(route('admin.statistics'))->assertViewHas('stats', fn ($s) => $s['players'] === 1);
        $this->get(route('admin.statistics.evolution'))->assertViewHas('duels', fn ($d) => $d['created'] === 1);
        $this->asAdmin()->post(route('admin.statistics.restart'))->assertRedirect(route('admin.statistics'));

        $this->travelToBa('2026-12-01 20:00');
        $this->finished($ana, $tuesday, 60, '2026-12-01 13:00');
        $ana->forceFill(['created_at' => $ba('2026-12-01 12:50')])->save();
        $beto->forceFill(['referred_by_user_id' => $ana->id, 'created_at' => $ba('2026-12-01 12:55')])->save();
        $visits(7, 4);
        app(Duels::class)->create(str_repeat('b', 40), 'Ana', 'reversi');

        $this->asAdmin()->get(route('admin.statistics'))->assertOk()->assertSee('Cuentan desde el <b>01/12/2026</b> a las <b>12:00</b>', false)
            ->assertViewHas('stats', fn ($s) => [$s['players'], $s['new'], $s['previous'], $s['notice']['sent']] === [1, 1, null, 0])
            ->assertViewHas('users', fn ($u) => [$u['2026-12-01']->new, $u['2026-12-01']->total] === [2, 3])
            ->assertViewHas('daily', fn ($d) => $d->count() === 2); // el ranking no cambia
        $this->get(route('admin.statistics.evolution'))->assertOk()->assertSee('Cuentan desde el')
            ->assertViewHas('evolution', fn ($e) => $e->pluck('day')->all() === ['2026-12-01'] && $e[0]->players === 1)
            ->assertViewHas('invitations', ['opens' => 2, 'clicks' => 1, 'arrived' => 1, 'finished' => 0])
            ->assertViewHas('duels', fn ($d) => $d['games'] === ['reversi' => 1])
            ->assertViewHas('community', fn ($c) => $c['active_week'] === 1);
        $this->asAdmin()->get(route('admin.statistics', ['dia' => '2026-11-30']))->assertOk()->assertSee('anterior a cuando empezaste de cero');
        $this->assertSame(['opens' => 0, 'clicks' => 0], array_slice(app(Invitations::class)->summary('2026-11-30'), 0, 2));

        // Quien ya había jugado antes no es "por primera vez" después.
        $this->finished($yo, $this->challengeOn('2026-12-02'), 50, '2026-12-02 09:00');
        $this->assertSame([1, 0], app(Statistics::class)->evolution()->where('day', '2026-12-02')->map(fn ($r) => [$r->players, $r->new])->first());

        $this->assertSame(3, Play::where('user_id', $yo->id)->count());
        $this->asAdmin()->delete(route('admin.statistics.restart.undo'))->assertRedirect();
        $this->asAdmin()->get(route('admin.statistics'))->assertDontSee('Cuentan desde el')->assertViewHas('stats', fn ($s) => $s['players'] === 2);
        $this->get(route('admin.statistics.evolution'))->assertViewHas('invitations', fn ($i) => $i['opens'] === 7);
    }

    public function test_team_accounts_play_but_do_not_count(): void
    {
        $monday = $this->challengeOn('2026-11-30');
        [$yo, $ana] = [$this->player('Yo'), $this->player('Ana')];
        $yo->forceFill(['referred_by_user_id' => $ana->id])->save();
        $this->finished($yo, $monday, 90, '2026-11-30 12:00');
        $this->finished($ana, $monday, 50, '2026-11-30 12:00');
        $duels = app(Duels::class);
        $duels->create($yo, 'Yo');
        $duels->join($duels->create($ana, 'Ana'), $yo, 'Yo');
        $duels->create($ana, 'Ana', 'reversi');
        $duels->create(str_repeat('w', 40), 'Web', 'reversi');

        $this->asAdmin()->get(route('admin.conversations.show', $yo))->assertSee('No contar en estadísticas');
        $this->asAdmin()->from('/admin/conversaciones')->post(route('admin.conversations.stats', $yo))->assertRedirect('/admin/conversaciones');
        $this->asAdmin()->get(route('admin.conversations.show', $yo))->assertSee('Volver a contar en estadísticas');
        $this->asAdmin()->get(route('admin.statistics'))->assertOk()->assertSee('No cuentan:')
            ->assertViewHas('stats', fn ($s) => $s['players'] === 1)
            ->assertViewHas('users', fn ($u) => reset($u)->total === 1)
            ->assertViewHas('daily', fn ($d) => $d->count() === 2);
        $this->get(route('admin.statistics.evolution'))->assertOk()->assertSee('No cuentan:')
            ->assertViewHas('community', fn ($c) => [$c['registered'], $c['active_week']] === [1, 1])
            ->assertViewHas('invitations', fn ($i) => $i['arrived'] === 0)
            ->assertViewHas('duels', fn ($d) => $d['games'] === ['reversi' => 2]);

        $this->asAdmin()->post(route('admin.conversations.stats', $yo));
        $this->asAdmin()->get(route('admin.statistics'))->assertDontSee('No cuentan:')->assertViewHas('stats', fn ($s) => $s['players'] === 2);
    }

    public function test_the_duels_section_shows_who_challenged_whom_and_the_results(): void
    {
        $this->travelToBa('2026-11-30 12:00');
        [$yo, $ana] = [$this->player('Yo'), $this->player('Ana')];
        $duels = app(Duels::class);
        $win = function (Duel $duel, int $seat) use ($duels) {
            $duel->refresh()->update(['state' => ['marks' => $seat ? [[3, 4], [0, 1]] : [[0, 1], [3, 4]], 'turn' => $seat] + $duel->state]);
            $duels->play($duel, $seat, 2);
        };

        $this->asAdmin()->get(route('admin.duels'))->assertOk()->assertSee('Todavía no hay duelos');

        $first = $duels->create($ana, 'Ana');
        $beto = $this->player('Beto', ['referred_by_user_id' => $ana->id]);
        $duels->join($first, $beto, 'Beto');
        $win($first, 0);
        $duels->rematch($first, 1);
        $win($first, 1);
        $duels->rematch($first, 1);
        $win($first, 0);
        $duels->create(str_repeat('w', 40), '<b>Web</b>', 'reversi');
        $duels->join($duels->create($yo, 'Yo', 'buscaminas'), str_repeat('z', 40), 'Zoe');

        $page = $this->asAdmin()->get(route('admin.duels'))->assertOk()
            ->assertViewHas('totals', fn ($t) => [(int) $t->created, (int) $t->accepted, (int) $t->rounds] === [3, 2, 3])
            ->assertViewHas('brought', fn ($b) => $b->all() === [$first->id => $beto->id])
            ->assertViewHas('top', fn ($t) => $t->pluck('name')->sort()->values()->all() === ['<b>Web</b>', 'Ana', 'Yo'] && $t->last()->name === '<b>Web</b>')
            ->assertSee('2 – 1')->assertSee('Ganó Ana')->assertSee('30/11 12:00: ganó Beto')->assertSee('Usuario nuevo')
            ->assertSee('Le toca a Zoe')->assertSee('Nadie todavía')->assertSee(route('admin.conversations.show', $beto));
        $this->assertStringNotContainsString('<b>Web</b>', $page->getContent());

        $list = fn (array $query) => $this->asAdmin()->get(route('admin.duels', $query))->assertOk()->viewData('duels')->pluck('p0_name')->all();
        $this->assertSame(['Ana'], $list(['q' => 'bet']));
        $this->assertSame([], $list(['q' => '%']));
        $this->assertSame(['Yo'], $list(['estado' => 'playing']));
        $this->assertSame(['<b>Web</b>'], $list(['juego' => 'reversi']));
        $this->assertCount(3, $list(['juego' => 'ajedrez', 'estado' => 'x']));

        // También se ven desde Hoy y Números.
        $this->asAdmin()->get(route('admin.today'))->assertOk()->assertSee('3 armados hoy')->assertSee('2 aceptados · 3 partidas terminadas')->assertSee(route('admin.duels'));
        $this->get(route('admin.statistics.games'))->assertOk()
            ->assertViewHas('duels', fn ($d) => collect($d)->sortBy('game')->map(fn ($r) => [$r->game, $r->created, $r->accepted, $r->rounds])->values()->all()
                === [['Buscaminas', 1, 1, 0], ['Reversi', 1, 0, 0], ['Tateti', 1, 1, 3]]);

        // Sin las cuentas del equipo ni lo de antes de empezar de cero, salvo que se pidan todos.
        $this->asAdmin()->post(route('admin.conversations.stats', $yo));
        $this->assertCount(2, $list([]));
        $this->travelToBa('2026-11-30 13:00');
        $this->asAdmin()->post(route('admin.statistics.restart'));
        $this->assertSame([], $list([]));
        $this->assertCount(3, $list(['todos' => 1]));
        $this->asAdmin()->get(route('admin.duels'))->assertSee('No están los de Yo.')->assertSee('Ver todos');

        // Al borrar un duelo se van sus partidas.
        $first->delete();
        $this->assertDatabaseCount('duel_rounds', 0);
        auth('admin')->logout();
        $this->get(route('admin.duels'))->assertRedirect(route('admin.login'));
    }

    public function test_only_editors_can_start_over(): void
    {
        $viewer = AdminUser::create(['email' => 'mira@example.com', 'password_hash' => 'x', 'role' => 'viewer']);
        $this->actingAs($viewer, 'admin')->post(route('admin.statistics.restart'))->assertForbidden();
        $this->actingAs($viewer, 'admin')->delete(route('admin.statistics.restart.undo'))->assertForbidden();
        $this->actingAs($viewer, 'admin')->get(route('admin.statistics'))->assertOk()->assertDontSee('Contar desde ahora');
    }

    public function test_each_game_shows_how_it_does_including_the_telegram_extras(): void
    {
        $this->asAdmin()->get(route('admin.statistics.games'))->assertOk()->assertSee('no salió ningún extra');

        $this->finished($this->player('Ana'), $this->challengeOn('2026-11-30'), 90, '2026-11-30 12:00');
        $this->travelToBa('2026-12-01 12:00');
        foreach (['2026-11-30' => [80, null], '2026-12-01' => [60, 40]] as $day => $scores) {
            $game = PhotoGame::create(['image' => "$day.jpg", 'questions' => [['text' => '¿Qué había?', 'answers' => ['pan']]], 'game_day' => $day]);
            foreach ($scores as $i => $score) {
                $game->plays()->create(['user_id' => $this->player("Extra$i$day")->id, 'answers' => [], 'score' => $score, 'finished_at' => $score === null ? null : now()]);
            }
        }
        $test = $this->player('Prueba', ['is_test' => true]);
        $game->plays()->create(['user_id' => $test->id, 'answers' => [], 'score' => 100, 'finished_at' => now()]);

        $this->asAdmin()->get(route('admin.statistics.games'))->assertOk()->assertSee('📸 Foto flash')
            ->assertViewHas('games', fn ($g) => $g->count() === 1 && $g[0]->avg_score === 90)
            ->assertViewHas('extras', fn ($e) => [$e[0]->days, $e[0]->players, $e[0]->finished_pct, $e[0]->avg_score] === [2, 2, 75, 60])
            ->assertViewHas('extraDays', fn ($d) => $d->pluck('day')->all() === ['2026-12-01', '2026-11-30']);

        // Al empezar de cero y al dejar afuera una cuenta, tampoco cuentan acá.
        $this->travelToBa('2026-12-01 13:00');
        $this->asAdmin()->post(route('admin.statistics.restart'));
        $this->get(route('admin.statistics.games'))->assertOk()->assertViewHas('extras', fn ($e) => [$e[0]->days, $e[0]->players] === [1, 0]);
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

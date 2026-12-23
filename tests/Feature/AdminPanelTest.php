<?php

namespace Tests\Feature;

use App\Admin\ContentManager;
use App\Admin\ContentPayload;
use App\Games\ChallengePublisher;
use App\Games\GameRegistry;
use App\Games\Streaks;
use App\Models\AdminUser;
use App\Models\AuditLog;
use App\Models\ContentItem;
use App\Models\DailyChallenge;
use App\Models\GameType;
use App\Models\Message;
use App\Models\Play;
use App\Models\ResultsBroadcast;
use App\Models\ScheduleOverride;
use App\Models\ScheduleWeekly;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;

/** Paso 6 del admin: Conversaciones, Contenido, Calendario y Desafío del día. */
class AdminPanelTest extends BotTestCase
{
    private function asAdmin(?AdminUser $admin = null): static
    {
        return $this->actingAs($admin ?? $this->admin, 'admin');
    }

    private function game(string $code): GameType
    {
        return GameType::where('code', $code)->firstOrFail();
    }

    // --- Acceso -------------------------------------------------------------------------------

    public function test_every_page_loads_and_viewer_cannot_change_anything(): void
    {
        $this->sim('hola'); // un usuario con mensajes
        app(ChallengePublisher::class)->ensureForDay('2026-11-30');
        $user = $this->simUser();
        $item = ContentItem::first();

        foreach ([
            route('admin.today'), route('admin.challenge'), route('admin.challenge', ['day' => '2026-12-25']),
            route('admin.conversations'), route('admin.conversations', ['test' => 1, 'q' => 'x']),
            route('admin.conversations.show', $user), route('admin.calendar'),
            route('admin.content'), route('admin.content', ['game' => 'price', 'q' => 'asado']),
            route('admin.content.create'), route('admin.content.create', ['game' => 'connections']),
            route('admin.content.edit', $item), route('admin.content.import'),
        ] as $url) {
            $this->asAdmin()->get($url)->assertOk();
        }

        $viewer = AdminUser::create(['email' => 'viewer@bocho.test', 'password_hash' => 'secret-123', 'role' => 'viewer']);
        $this->asAdmin($viewer)->get(route('admin.calendar'))->assertOk()->assertDontSee('Guardar semana');
        $this->asAdmin($viewer)->post(route('admin.content.status', $item), ['status' => 'archived'])->assertForbidden();
        $this->asAdmin($viewer)->post(route('admin.conversations.pause', $user))->assertForbidden();
        $this->asAdmin($viewer)->post(route('admin.calendar.weekly'), ['weekly' => [1 => 1]])->assertForbidden();
    }

    public function test_phone_is_masked_except_for_the_owner(): void
    {
        $user = $this->player('Ana', ['wa_id' => '5491155556666']);
        Message::create(['user_id' => $user->id, 'direction' => 'in', 'type' => 'text', 'body' => 'hola', 'sent_by' => 'user']);

        $this->asAdmin()->get(route('admin.conversations'))->assertSee('Ana')->assertDontSee('5491155556666');

        $owner = AdminUser::create(['email' => 'owner@bocho.test', 'password_hash' => 'secret-123', 'role' => 'owner']);
        $this->asAdmin($owner)->get(route('admin.conversations'))->assertSee('5491155556666');
    }

    // --- Conversaciones -----------------------------------------------------------------------

    public function test_manual_reply_only_inside_the_24h_window(): void
    {
        $user = $this->player('Ana', ['wa_id' => '5491155556666', 'last_inbound_at' => now()->subHours(2)]);

        $this->asAdmin()->post(route('admin.conversations.reply', $user), ['text' => 'Hola, soy del equipo'])
            ->assertSessionHas('status');
        $this->assertSame(['Hola, soy del equipo'], $this->wa->bodies('5491155556666'));
        $this->assertDatabaseHas('messages', ['user_id' => $user->id, 'sent_by' => 'admin', 'admin_user_id' => $this->admin->id]);

        $user->update(['last_inbound_at' => now()->subHours(25)]);
        $this->asAdmin()->post(route('admin.conversations.reply', $user), ['text' => 'Otra'])->assertSessionHasErrors('text');
        $this->assertCount(1, $this->wa->bodies('5491155556666'));
    }

    public function test_pause_block_and_poll(): void
    {
        $user = $this->player('Ana');
        $this->asAdmin()->post(route('admin.conversations.pause', $user));
        $this->assertTrue($user->fresh()->bot_paused);
        $this->asAdmin()->post(route('admin.conversations.block', $user));
        $this->assertSame('blocked', $user->fresh()->status);
        $this->assertSame(2, AuditLog::count());

        $msg = Message::create(['user_id' => $user->id, 'direction' => 'in', 'type' => 'text', 'body' => 'hola', 'sent_by' => 'user']);
        $this->asAdmin()->getJson(route('admin.conversations.poll', [$user, 'after' => 0]))
            ->assertOk()->assertJsonPath('messages.0.id', $msg->id)->assertJsonPath('messages.0.body', 'hola');
    }

    // --- Contenido ----------------------------------------------------------------------------

    private function hangmanForm(string $word = 'Bandoneón'): array
    {
        return ['game' => 'hangman', 'payload' => ['word' => $word, 'category' => 'Música', 'hint' => ''], 'difficulty' => 2, 'tags' => 'tango', 'status' => 'approved'];
    }

    public function test_content_create_duplicate_update_and_status(): void
    {
        $this->asAdmin()->post(route('admin.content.store'), $this->hangmanForm())->assertSessionHasNoErrors();
        $item = ContentItem::latest('id')->first();
        $this->assertSame(['word' => 'Bandoneón', 'category' => 'Música'], $item->payload);
        $this->assertSame('approved', $item->status);

        // Mismo contenido con otra forma de escribirlo: duplicado.
        $this->asAdmin()->post(route('admin.content.store'), $this->hangmanForm('BANDONEON'))->assertSessionHasErrors('duplicate');

        $this->asAdmin()->post(route('admin.content.store'), ['game' => 'hangman', 'payload' => ['word' => '', 'category' => 'X']])
            ->assertSessionHasErrors('word');

        $this->asAdmin()->put(route('admin.content.update', $item), ['payload' => ['word' => 'Bandoneón', 'category' => 'Tango'], 'difficulty' => 3])
            ->assertSessionHasNoErrors();
        $this->assertSame('Tango', $item->fresh()->payload['category']);
        $this->assertSame(3, $item->fresh()->difficulty);

        $this->asAdmin()->post(route('admin.content.status', $item), ['status' => 'archived']);
        $this->assertSame('archived', $item->fresh()->status);
    }

    public function test_content_forms_for_every_game_round_trip(): void
    {
        foreach (GameType::all() as $game) {
            $example = app(ContentManager::class)->example($game);
            // Lo que mandaría el formulario: alias en líneas, números como texto.
            $form = json_decode(json_encode($example), true);
            if (isset($form['aliases'])) {
                $form['aliases'] = implode("\n", [...$form['aliases'], 'Extra']);
            }
            array_walk_recursive($form, function (&$v) {
                $v = $v === null ? '' : (string) $v;
            });

            $this->asAdmin()->postJson(route('admin.content.preview'), ['game' => $game->code, 'payload' => $form])
                ->assertOk()->assertJsonPath('ok', true);

            $normalized = ContentPayload::normalize($form);
            if (isset($example['aliases'])) {
                $this->assertSame([...$example['aliases'], 'Extra'], $normalized['aliases'], $game->code);
            }
            $this->assertTrue(app(GameRegistry::class)->get($game->code)->validateContent($normalized)->passes(), $game->code);
        }
    }

    public function test_csv_template_and_import(): void
    {
        $game = $this->game('whois');
        $template = $this->asAdmin()->get(route('admin.content.template', $game))->getContent();
        $this->assertStringContainsString('clues', $template);

        $csv = "\xEF\xBB\xBFdifficulty;tags;answer;aliases;category;clues\n"
            ."1;fútbol;Lionel Messi;Messi | Leo Messi;Deportista;Nací en Rosario | Jugué en el Barcelona | Gané 8 Balones de Oro | Fui campeón del mundo en Qatar | Uso la 10\n"
            ."2;;Sin pistas;;Deportista;Una sola\n"
            ."2;;Manu Ginóbili;;Deportista;a | b | c | d | e\n";
        $file = UploadedFile::fake()->createWithContent('whois.csv', $csv);

        $this->asAdmin()->post(route('admin.content.import.store'), ['game' => 'whois', 'file' => $file, 'status' => 'approved'])
            ->assertRedirect(route('admin.content.import'))
            ->assertSessionHas('report', fn ($report) => array_column($report, 'status') === ['ok', 'error', 'duplicate']);

        $messi = ContentItem::where('game_type_id', $game->id)->latest('id')->first();
        $this->assertSame('Lionel Messi', $messi->payload['answer']);
        $this->assertSame(['Messi', 'Leo Messi'], $messi->payload['aliases']);
        $this->assertCount(5, $messi->payload['clues']);
        $this->assertSame(1, $messi->difficulty);
        $this->assertSame('approved', $messi->status);
    }

    public function test_csv_flatten_unflatten_keeps_payloads(): void
    {
        foreach (GameType::all() as $game) {
            $example = app(ContentManager::class)->example($game);
            $this->assertEquals(ContentPayload::normalize($example), ContentPayload::unflatten(ContentPayload::flatten($example)), $game->code);
        }
    }

    // --- Calendario ---------------------------------------------------------------------------

    public function test_weekly_schedule_and_day_override_with_assigned_content(): void
    {
        $this->asAdmin()->post(route('admin.calendar.weekly'), ['weekly' => [2 => $this->game('code')->id]]);
        $this->assertSame($this->game('code')->id, ScheduleWeekly::find(2)->game_type_id);

        // Fijar el jueves 03/12 con el segundo contenido de Emojis.
        $emoji = ContentItem::where('game_type_id', $this->game('emoji')->id)->orderByDesc('id')->first();
        $this->asAdmin()->post(route('admin.calendar.override'), [
            'game_day' => '2026-12-03', 'game_type_id' => $this->game('emoji')->id, 'content_item_id' => $emoji->id, 'note' => 'Especial',
        ])->assertSessionHasNoErrors();
        $this->assertSame('scheduled', $emoji->fresh()->status);

        $this->asAdmin()->get(route('admin.calendar'))->assertOk()->assertSee('Volver a automático')->assertSee('Especial');

        $challenge = app(ChallengePublisher::class)->ensureForDay('2026-12-03');
        $this->assertSame($emoji->id, $challenge->content_item_id);

        // Un día pasado o ya publicado no se puede fijar.
        $this->asAdmin()->post(route('admin.calendar.override'), ['game_day' => '2026-11-29', 'game_type_id' => 1])->assertSessionHasErrors('game_day');
        $this->asAdmin()->post(route('admin.calendar.override'), ['game_day' => '2026-12-03', 'game_type_id' => 1])->assertSessionHasErrors('game_day');
    }

    public function test_removing_an_override_releases_its_content(): void
    {
        $item = ContentItem::where('game_type_id', $this->game('hangman')->id)->orderByDesc('id')->first();
        $this->asAdmin()->post(route('admin.calendar.override'), ['game_day' => '2026-12-07', 'game_type_id' => $item->game_type_id, 'content_item_id' => $item->id]);
        $this->assertSame('scheduled', $item->fresh()->status);

        $this->asAdmin()->delete(route('admin.calendar.override.destroy', '2026-12-07'));
        $this->assertNull(ScheduleOverride::whereDate('game_day', '2026-12-07')->first());
        $this->assertSame('approved', $item->fresh()->status);
    }

    public function test_calendar_flags_days_without_content(): void
    {
        ContentItem::where('game_type_id', $this->game('series')->id)->update(['status' => 'archived']);

        $this->asAdmin()->get(route('admin.calendar'))->assertSee('No queda contenido aprobado de ¿Qué sigue?');
    }

    public function test_calendar_shows_difficulty_and_curve_fallbacks(): void
    {
        // El seed de Conexiones tiene uno difícil y uno medio: el primer domingo usa el difícil, el segundo cae al medio.
        $this->asAdmin()->get(route('admin.calendar'))
            ->assertSee('Curva: Difícil')
            ->assertSee('Domingo sin contenido nivel 3, se usó nivel 2')
            ->assertSee('Lunes sin contenido nivel 1, se usó nivel 2');
    }

    public function test_difficulty_curve_editor(): void
    {
        $this->asAdmin()->get(route('admin.settings'))->assertOk()->assertSee('Curva de dificultad semanal');

        $curve = [1 => 1, 2 => 2, 3 => 2, 4 => 2, 5 => 3, 6 => 3, 7 => 3];
        $this->asAdmin()->post(route('admin.settings.difficulty'), ['difficulty' => $curve])->assertSessionHasNoErrors();

        $this->assertSame(['1' => 1, '2' => 2, '3' => 2, '4' => 2, '5' => 3, '6' => 3, '7' => 3],
            app(Settings::class)->get('difficulty_by_weekday'));
        $this->assertTrue(AuditLog::where('action', 'settings.difficulty_updated')->exists());

        $this->asAdmin()->post(route('admin.settings.difficulty'), ['difficulty' => [1 => 4] + $curve])->assertSessionHasErrors('difficulty.1');
    }

    public function test_create_connections_with_four_groups_and_traps(): void
    {
        $groups = [
            ['name' => 'Colores', 'level' => 1, 'words' => ['Rojo', 'Verde', 'Azul', 'Naranja']],
            ['name' => 'Frutas', 'level' => 2, 'words' => ['Banana', 'Pera', 'Uva', 'Kiwi']],
            ['name' => 'Ríos', 'level' => 3, 'words' => ['Paraná', 'Uruguay', 'Salado', 'Colorado']],
            ['name' => 'Bebidas', 'level' => 4, 'words' => ['Mate', 'Café', 'Té', 'Soda']],
        ];
        $form = ['game' => 'connections', 'status' => 'approved', 'difficulty' => 3, 'payload' => ['groups' => $groups]];

        $this->asAdmin()->post(route('admin.content.store'), $form)->assertSessionHasErrors('trap_note');

        $form['payload']['trap_note'] = 'Naranja parece fruta. Colorado parece color.';
        $this->asAdmin()->post(route('admin.content.store'), $form)->assertSessionHasNoErrors();
        $item = ContentItem::latest('id')->first();
        $this->assertCount(4, $item->payload['groups']);
        $this->assertSame(4, $item->payload['groups'][3]['level']);

        $this->asAdmin()->get(route('admin.content.edit', $item))->assertOk()
            ->assertSee('payload[groups][3][words][3]', false);

        // Vista previa: el tablero con las 16 palabras numeradas.
        $html = $this->asAdmin()->post(route('admin.content.preview'), ['game' => 'connections', 'payload' => $form['payload']])->json('html');
        $this->assertStringContainsString('16. ', $html);
        $this->assertStringContainsString('🟪 <b>Bebidas</b>', $html);
    }

    // --- Desafío del día ----------------------------------------------------------------------

    private function playWhoisAndLose(string $phone, string $guess): Play
    {
        $this->say($phone, 'hola');
        $this->press($phone, 'ARRANCO', 'Arranco');
        $this->say($phone, 'Ana'.substr($phone, -3));
        for ($i = 0; $i < 5; $i++) {
            $this->say($phone, $guess);
        }

        return Play::where('user_id', User::where('wa_id', $phone)->value('id'))->firstOrFail();
    }

    public function test_accept_answer_recalculates_and_notifies(): void
    {
        $this->travelToBa('2026-12-03 10:00'); // jueves: Adiviná quién (Manu Ginóbili)
        $play = $this->playWhoisAndLose('5491177778888', 'El Narigón');
        $this->assertSame('lost', $play->status);
        $challenge = $play->challenge;

        $this->asAdmin()->get(route('admin.challenge'))->assertOk()->assertSee('El Narigón')->assertSee('Aceptar como válida');

        $this->asAdmin()->post(route('admin.challenge.accept', $challenge), ['answer' => 'El Narigón'])
            ->assertSessionHas('status', fn ($s) => str_contains($s, 'Partidas recalculadas: 1; avisos por WhatsApp: 1'));

        $play->refresh();
        $this->assertSame('won', $play->status);
        $this->assertSame(100, $play->score);
        $this->assertStringContainsString('pista 1/5 ✅', $play->share_text);
        $this->assertContains('El Narigón', $challenge->fresh()->snapshot['aliases']);
        $this->assertContains('El Narigón', $challenge->contentItem->fresh()->payload['aliases']);
        $this->assertStringContainsString('también era válida', last($this->wa->bodies('5491177778888')));
    }

    public function test_void_challenge(): void
    {
        $this->travelToBa('2026-12-03 10:00');
        $play = $this->playWhoisAndLose('5491177778888', 'Nadie');

        $this->asAdmin()->post(route('admin.challenge.void', $play->challenge), ['reason' => 'Pista equivocada']);

        $this->assertSame('voided', $play->challenge->fresh()->status);
        $this->assertSame('voided', $play->fresh()->status);
        $this->say('5491177778888', 'jugar');
        $this->assertStringContainsString('Todavía no hay juego', last($this->wa->bodies('5491177778888')));
    }

    public function test_replace_content_only_before_real_players(): void
    {
        $this->onboardSim(); // el simulador juega Palabra oculta (lunes)
        $challenge = DailyChallenge::firstOrFail();
        $old = $challenge->contentItem;
        $other = ContentItem::where('game_type_id', $this->game('connections')->id)->where('status', 'approved')->firstOrFail();

        $this->asAdmin()->post(route('admin.challenge.replace', $challenge), ['content_item_id' => $other->id])->assertSessionHasNoErrors();

        $new = DailyChallenge::whereDate('game_day', '2026-11-30')->firstOrFail();
        $this->assertSame($other->id, $new->content_item_id);
        $this->assertSame('connections', $new->snapshot['_meta']['game']);
        $this->assertSame('approved', $old->fresh()->status);
        $this->assertSame(0, Play::count());

        // Con un jugador real hay que confirmar que se borran las partidas.
        $real = $this->player('Real');
        $this->finished($real, $new, 50, '2026-11-30 11:00');
        app(Streaks::class)->recordFinishedPlay($real, '2026-11-30');
        $this->asAdmin()->get(route('admin.challenge'))->assertSee('Cambiar el juego de hoy')->assertSee('Ya jugó 1 persona');
        $this->asAdmin()->post(route('admin.challenge.replace', $new), ['content_item_id' => $old->id])->assertSessionHasErrors('content_item_id');

        $this->asAdmin()->post(route('admin.challenge.replace', $new), ['content_item_id' => $old->id, 'discard_plays' => 1])
            ->assertSessionHasNoErrors()->assertSessionHas('status', fn ($s) => str_starts_with($s, 'Listo: ahora sale Palabra oculta'));
        $this->assertSame(0, Play::count());
        $this->assertSame('hangman', DailyChallenge::whereDate('game_day', '2026-11-30')->firstOrFail()->snapshot['_meta']['game']);
        $real->refresh();
        $this->assertSame([0, null], [$real->current_streak, $real->last_played_day]);

        // El Calendario ofrece cambiar el día publicado.
        $this->asAdmin()->get(route('admin.calendar'))->assertSee('#cambiar', false);
    }

    public function test_send_results_button(): void
    {
        Queue::fake();
        $challenge = app(ChallengePublisher::class)->ensureForDay('2026-11-30');
        $this->finished($this->player('Ana'), $challenge, 80, '2026-11-30 10:30');

        $this->asAdmin()->get(route('admin.challenge'))->assertSee('1 por recibir')->assertSee('Confirmar envío');
        $this->asAdmin()->post(route('admin.challenge.results', $challenge))->assertSessionHas('status');

        $broadcast = ResultsBroadcast::firstOrFail();
        $this->assertSame('admin', $broadcast->triggered_by);
        $this->assertSame($this->admin->id, $broadcast->admin_user_id);
        $this->asAdmin()->getJson(route('admin.challenge.broadcasts', $challenge))->assertJsonPath('0.status', 'queued');
    }
}

<?php

namespace Tests\Feature;

use App\Bot\BotUi;
use App\Games\Streaks;
use App\Models\AdminUser;
use App\Models\BotText;
use App\Models\Play;
use App\Support\Settings;

/** Textos editables, Cómo funciona, silencio después de jugar, link para compartir, reseteo de partidas y calendario. */
class BotAdjustmentsTest extends BotTestCase
{
    /** Gana la Palabra oculta del lunes (GAMBETA) en el simulador. */
    private function winToday(): void
    {
        $this->onboardSim();
        $this->sim('aeors');
        $this->sim('gambeta');
        $this->assertSame('won', Play::where('user_id', $this->simUser()->id)->value('status'));
    }

    // --- Textos del bot -----------------------------------------------------------------------

    public function test_texts_page_lists_every_text_grouped(): void
    {
        $this->actingAs($this->admin, 'admin')->get(route('admin.texts'))->assertOk()
            ->assertSee('Bienvenida y Cómo funciona')->assertSee('Extras de Telegram')->assertSee('Duelos')->assertDontSee('Juego: extra_tagline')
            ->assertSee('how_it_works')
            ->assertSee('game_tagline.connections')
            ->assertSee('Juego: Conexiones')
            ->assertSee('quiet_until_next');
    }

    public function test_editing_a_text_changes_what_the_bot_says_and_reset_restores_it(): void
    {
        $custom = "Bocho en 3 pasos:\n1. Jugás a las {release_hour}\n2. Sumás\n3. Repetís\n\n{games}";
        $this->actingAs($this->admin, 'admin')->post(route('admin.texts.update'), [
            'texts' => ['how_it_works' => str_replace("\n", "\r\n", $custom), 'welcome_nudge' => config('bot_texts.welcome_nudge')],
        ])->assertSessionHasNoErrors()->assertSessionHas('status', 'Texto guardado.');

        $this->assertSame($custom, BotText::find('how_it_works')->text);

        $this->sim('hola');
        $how = $this->sim('COMO FUNCIONA', 'Cómo funciona')->json();
        $this->assertStringStartsWith('Bocho en 3 pasos:', $how['replies'][0]['body']);
        $this->assertStringContainsString('🔐 *Código oculto* (miércoles)', $how['replies'][0]['body']);

        $this->actingAs($this->admin, 'admin')->post(route('admin.texts.reset', 'how_it_works'))->assertRedirect(route('admin.texts'));
        $this->assertNull(BotText::find('how_it_works'));
        $how = $this->sim('COMO FUNCIONA', 'Cómo funciona')->json();
        $this->assertStringStartsWith('Así funciona Bocho', $how['replies'][0]['body']);
    }

    public function test_saving_the_default_text_removes_the_override_and_warns_about_lost_variables(): void
    {
        BotText::updateOrCreate(['key' => 'already_played'], ['text' => 'Viejo {score}']);

        $this->actingAs($this->admin, 'admin')->post(route('admin.texts.update'), [
            'texts' => ['already_played' => config('bot_texts.already_played')],
        ]);
        $this->assertNull(BotText::find('already_played'));

        $this->actingAs($this->admin, 'admin')->post(route('admin.texts.update'), [
            'texts' => ['already_played' => 'Ya jugaste hoy.'],
        ])->assertSessionHas('status', fn ($s) => str_contains($s, 'already_played (sin game, score, position, players, next_in)'));

        $this->actingAs($this->admin, 'admin')->post(route('admin.texts.update'), ['texts' => ['already_played' => '']])
            ->assertSessionHasErrors('texts.already_played');
    }

    public function test_viewer_cannot_edit_texts(): void
    {
        $viewer = AdminUser::create(['email' => 'viewer@bocho.test', 'password_hash' => 'secret-123', 'role' => 'viewer']);

        $this->actingAs($viewer, 'admin')->get(route('admin.texts'))->assertOk()->assertDontSee('Guardar cambios');
        $this->actingAs($viewer, 'admin')->post(route('admin.texts.update'), ['texts' => ['menu' => 'x']])->assertForbidden();
    }

    public function test_how_it_works_also_answers_after_onboarding(): void
    {
        $this->onboardSim();
        $this->sim('menu');

        $reply = $this->sim('como funciona')->json();
        $this->assertSame('como_funciona', $reply['intent']);
        $this->assertStringContainsString('*Los juegos de la semana:*', $reply['replies'][0]['body']);
    }

    // --- Después de jugar ---------------------------------------------------------------------

    public function test_bot_goes_quiet_after_the_allowed_replies_until_the_next_game(): void
    {
        $this->winToday();

        foreach (['ranking', 'racha', 'jugar'] as $text) {
            $this->assertNotEmpty($this->sim($text)->json('replies'), $text);
        }

        $notice = $this->sim('hola?')->json();
        $this->assertSame('quiet_notice', $notice['intent']);
        $this->assertStringContainsString('Por hoy ya está', $notice['replies'][0]['body']);

        $silent = $this->sim('ranking')->json();
        $this->assertSame('quiet', $silent['intent']);
        $this->assertSame([], $silent['replies']);

        // Al día siguiente vuelve a contestar.
        $this->travelToBa('2026-12-01 09:00');
        $this->assertNotSame('quiet', $this->sim('ranking')->json('intent'));
    }

    public function test_after_game_limit_is_configurable_and_zero_means_no_limit(): void
    {
        $this->actingAs($this->admin, 'admin')->get(route('admin.settings'))->assertOk()->assertSee('Después de jugar')
            ->assertSee('Contesta 3 mensajes más y se calla')->assertSee('2 fáciles, 3 medios y 2 difíciles')->assertSee('Sale a las');
        $this->actingAs($this->admin, 'admin')->post(route('admin.settings.after_game'), ['after_game_replies' => 0])->assertSessionHasNoErrors();
        $this->assertSame(0, app(Settings::class)->get('after_game_replies'));

        $this->winToday();
        foreach (range(1, 6) as $i) {
            $this->assertNotSame('quiet', $this->sim('racha')->json('intent'));
        }

        $this->actingAs($this->admin, 'admin')->post(route('admin.settings.after_game'), ['after_game_replies' => -1])
            ->assertSessionHasErrors('after_game_replies');
    }

    public function test_baja_still_works_when_quiet(): void
    {
        $this->winToday();
        foreach (range(1, 5) as $i) {
            $this->sim('racha');
        }

        $this->assertSame('baja', $this->sim('baja')->json('intent'));
        $this->assertSame('unsubscribed', $this->simUser()->status);
    }

    // --- Link para compartir ------------------------------------------------------------------

    public function test_share_message_can_be_sent_apart_from_settings(): void
    {
        $this->onboardSim();
        $this->actingAs($this->admin, 'admin')->get(route('admin.settings'))->assertSee('Mandar aparte el mensaje para reenviar');
        $this->actingAs($this->admin, 'admin')->post(route('admin.settings.after_game'), ['after_game_replies' => 3, 'share_message_enabled' => '1'])
            ->assertSessionHasNoErrors();
        $this->sim('aeors');
        $replies = $this->sim('gambeta')->json('replies');
        $this->assertCount(3, $replies);
        $this->assertStringContainsString('Reenviá el mensaje de abajo', $replies[1]['body']);
        $this->assertStringNotContainsString('wa.me', $replies[1]['body']);
        $share = $replies[2]['body'];

        $this->assertStringEndsWith('Jugá vos también 👉 https://wa.me/5491100000000?text=JUGAR%20'.$this->simUser()->referral_code, $share);

        // Sin el check, el formulario lo apaga.
        $this->actingAs($this->admin, 'admin')->post(route('admin.settings.after_game'), ['after_game_replies' => 3]);
        $this->assertFalse(app(Settings::class)->get('share_message_enabled'));
    }

    public function test_wa_link_keeps_only_digits_and_has_a_fallback_number(): void
    {
        config(['whatsapp.public_number' => '+54 9 11 7313-2284']);
        $this->assertSame('https://wa.me/5491173132284?text=JUGAR', BotUi::waLink());

        $config = require config_path('whatsapp.php');
        $this->assertNotSame('', $config['public_number']);
    }

    // --- Resetear partida ---------------------------------------------------------------------

    public function test_admin_resets_todays_play_and_the_player_can_play_again(): void
    {
        $this->winToday();
        $user = $this->simUser();
        $this->assertSame(1, $user->current_streak);
        foreach (range(1, 5) as $i) {
            $this->sim('racha'); // ya está en silencio
        }

        $play = Play::where('user_id', $user->id)->firstOrFail();
        $this->actingAs($this->admin, 'admin')->get(route('admin.conversations.show', $user))->assertSee('Resetear partida');
        $this->actingAs($this->admin, 'admin')->post(route('admin.conversations.reset_play', [$user, $play]))
            ->assertSessionHas('status');

        $this->assertNull(Play::find($play->id));
        $user->refresh();
        $this->assertSame(0, $user->current_streak);
        $this->assertSame(0, $user->best_streak);
        $this->assertNull($user->last_played_day);

        $this->assertSame('play_start', $this->sim('jugar')->json('intent'));
    }

    public function test_reset_rejects_a_play_of_another_user_and_viewers(): void
    {
        $this->winToday();
        $play = Play::firstOrFail();
        $other = $this->player('Otro');

        $this->actingAs($this->admin, 'admin')->post(route('admin.conversations.reset_play', [$other, $play]))->assertNotFound();

        $viewer = AdminUser::create(['email' => 'viewer@bocho.test', 'password_hash' => 'secret-123', 'role' => 'viewer']);
        $this->actingAs($viewer, 'admin')->post(route('admin.conversations.reset_play', [$this->simUser(), $play]))->assertForbidden();
        $this->assertNotNull(Play::find($play->id));
    }

    public function test_streak_recompute_after_removing_a_middle_day(): void
    {
        $user = $this->player('Racha');
        $days = ['2026-11-27', '2026-11-28', '2026-11-29', '2026-11-30'];
        $plays = [];
        foreach ($days as $day) {
            $plays[$day] = $this->finished($user, $this->challengeOn($day), 80, $day.' 12:00');
        }

        $streaks = app(Streaks::class);
        $streaks->recompute($user);
        $this->assertSame([4, 4, '2026-11-30'], [$user->current_streak, $user->best_streak, $user->last_played_day->toDateString()]);

        $plays['2026-11-28']->delete();
        $streaks->recompute($user->fresh());
        $user->refresh();
        $this->assertSame([2, 2], [$user->current_streak, $user->best_streak]);

        $plays['2026-11-30']->delete();
        $streaks->recompute($user->fresh());
        $user->refresh();
        $this->assertSame([1, 1, '2026-11-29'], [$user->current_streak, $user->best_streak, $user->last_played_day->toDateString()]);
    }

    // --- Calendario ---------------------------------------------------------------------------

    public function test_calendar_is_a_five_week_grid_with_navigation(): void
    {
        $winner = $this->player('Ganador');
        $this->finished($winner, $this->challengeOn('2026-11-30'), 90, '2026-11-30 09:00');

        $this->actingAs($this->admin, 'admin')->get(route('admin.calendar'))->assertOk()
            ->assertSee('30 nov – 3 ene 2027')
            ->assertSee('1 jugó')
            ->assertSee('?desde=2026-12-28', false)
            ->assertSee('class="cell today', false)
            ->assertDontSee('Volver a hoy');

        $this->actingAs($this->admin, 'admin')->get(route('admin.calendar', ['desde' => '2026-11-02']))->assertOk()
            ->assertSee('2 nov – 6 dic 2026')
            ->assertSee('Sin desafío')
            ->assertSee('Volver a hoy');

        // No deja ir más allá de 12 semanas.
        $this->actingAs($this->admin, 'admin')->get(route('admin.calendar', ['desde' => '2027-12-01']))->assertOk()
            ->assertSee('22 feb – 28 mar 2027');
    }

    // --- Migración de textos ------------------------------------------------------------------

    public function test_text_migration_only_replaces_untouched_defaults(): void
    {
        $migration = require database_path('migrations/2026_12_13_000001_textos_como_funciona_y_compartir.php');
        $old = (new \ReflectionClassConstant($migration, 'OLD'))->getValue();

        BotText::updateOrCreate(['key' => 'how_it_works'], ['text' => $old['how_it_works']]);
        BotText::updateOrCreate(['key' => 'share_link'], ['text' => 'Sumate: {link}']);

        $migration->up();
        $this->assertSame(config('bot_texts.how_it_works'), BotText::find('how_it_works')->text);
        $this->assertSame('Sumate: {link}', BotText::find('share_link')->text);

        $migration->down();
        $this->assertSame($old['how_it_works'], BotText::find('how_it_works')->text);
    }
}

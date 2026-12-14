<?php

namespace Tests\Feature;

use App\Models\DailyChallenge;
use App\Models\Message;
use App\Models\Play;
use App\Models\User;
use App\Support\Settings;

/** Integración con el simulador: el mismo Router y GameEngine que usa WhatsApp. */
class BotFlowTest extends BotTestCase
{
    public function test_full_onboarding_starts_todays_game(): void
    {
        $welcome = $this->sim('hola')->json();
        $this->assertSame('onboarding_welcome', $welcome['intent']);
        $this->assertSame('pensando', $welcome['replies'][0]['sticker']);
        $this->assertStringEndsWith('/stickers/cara-pensando.webp', $welcome['replies'][0]['image_url']);
        $this->assertStringContainsString('Soy *Bocho* 🧠', $welcome['replies'][1]['body']);
        $this->assertSame(['ARRANCO', 'COMO FUNCIONA'], array_column($welcome['replies'][1]['buttons'], 'id'));

        $how = $this->sim('COMO FUNCIONA', 'Cómo funciona')->json();
        $this->assertStringContainsString('🔤 *Palabra oculta* (lunes): pedí letras y descubrí la palabra en 4 jugadas', $how['replies'][0]['body']);
        $this->assertStringContainsString('🧩 *Conexiones* (domingo): armá 4 grupos de 4 palabras', $how['replies'][0]['body']);

        $ask = $this->sim('ARRANCO', 'Arranco')->json();
        $this->assertSame('onboarding_ask_alias', $ask['intent']);
        // Ofrece el nombre de perfil como opción rápida.
        $this->assertSame('ALIAS_PERFIL', $ask['replies'][0]['buttons'][0]['id']);

        $done = $this->sim('ALIAS_PERFIL', 'Simulador 1')->json();
        $this->assertSame('onboarding_done', $done['intent']);
        $this->assertStringContainsString('_ _ _ _ _ _ _', $done['replies'][1]['body']);

        $user = $this->simUser();
        $this->assertSame('active', $user->status);
        $this->assertSame('Simulador '.$this->admin->id, $user->alias);
        $this->assertNotNull($user->accepted_terms_at);
        $this->assertSame('in_game', $user->session->state);

        // Se publicó el desafío del lunes y el simulador no llamó a la Cloud API.
        $this->assertSame('hangman', DailyChallenge::firstOrFail()->snapshot['_meta']['game']);
        $this->assertSame([], $this->wa->sent);
    }

    public function test_alias_validation(): void
    {
        User::create(['wa_id' => '5491100000001', 'alias' => 'Ocupado', 'status' => 'active']);
        $this->sim('hola');
        $this->sim('ARRANCO', 'Arranco');

        $this->assertSame('onboarding_alias_invalid', $this->sim('ab')->json('intent'));
        $this->assertStringContainsString('ya lo usa', $this->sim('ocupado')->json('replies.0.body'));
        $this->assertStringContainsString('no está permitido', $this->sim('ElPelotudo')->json('replies.0.body'));
        $this->assertStringContainsString('Usá solo letras', $this->sim('hola<script>')->json('replies.0.body'));
        $this->assertSame('onboarding_done', $this->sim('Gaston_10')->json('intent'));
    }

    public function test_win_sends_result_with_ranking_and_invite_link_in_one_message(): void
    {
        $this->onboardSim();
        $this->sim('a e o r s');
        $this->sim('m');
        $end = $this->sim('gambeta')->json();

        $this->assertSame('play_finished', $end['intent']);
        $this->assertCount(2, $end['replies']);
        $this->assertSame('ganaste', $end['replies'][0]['sticker']); // 90 puntos: va antes del resultado
        $this->assertStringContainsString('GAMBETA', $end['replies'][1]['body']);
        $this->assertStringContainsString('90 puntos', $end['replies'][1]['body']);
        $this->assertStringContainsString('Puesto #1 de 1', $end['replies'][1]['body']);
        $this->assertStringContainsString('Racha: 1 día', $end['replies'][1]['body']);

        $link = 'https://wa.me/5491100000000?text=JUGAR%20'.$this->simUser()->referral_code;
        $this->assertStringEndsWith('Desafiá a tus amigos: '.$link, $end['replies'][1]['body']);

        $share = Play::firstOrFail()->share_text;
        $this->assertSame(
            "Palabra oculta #1 🔤 3/4 ✅\nBocho · Usá el bocho.\nJugá vos también 👉 https://wa.me/5491100000000?text=JUGAR%20".$this->simUser()->referral_code,
            $share,
        );
        $this->assertStringNotContainsStringIgnoringCase('gambeta', $share);

        $this->assertStringContainsString("*Ranking de hoy*\n🥇 Tester · 90 👈", $end['replies'][1]['body']);
        $this->assertSame(['RANKING', 'INVITAR'], array_column($end['replies'][1]['buttons'], 'id'));

        $play = Play::firstOrFail();
        $this->assertSame('won', $play->status);
        $this->assertSame(90, $play->score);
        $this->assertSame(3, $play->moves()->count());
        $this->assertSame(1, $this->simUser()->current_streak);
        $this->assertSame('idle', $this->simUser()->session->state);
    }

    public function test_already_played_shows_result_and_time_to_next(): void
    {
        $this->onboardSim();
        $this->sim('gambeta');

        $again = $this->sim('jugar')->json();
        $this->assertSame('already_played', $again['intent']);
        $this->assertStringContainsString('100 puntos', $again['replies'][0]['body']);
        $this->assertStringContainsString('22 h 0 min', $again['replies'][0]['body']);
        $this->assertSame(1, Play::count());
    }

    public function test_menu_pauses_and_jugar_resumes_the_same_play(): void
    {
        $this->onboardSim();
        $this->sim('aeors');

        $menu = $this->sim('MENU')->json();
        $this->assertSame('menu', $menu['intent']);
        $this->assertSame('idle', $this->simUser()->session->state);

        $resume = $this->sim('JUGAR', 'Jugar')->json();
        $this->assertSame('play_resume', $resume['intent']);
        $this->assertStringContainsString('_ A _ _ E _ A', $resume['replies'][1]['body']);
        $this->assertSame(1, Play::count());
        $this->assertSame('in_progress', Play::first()->status);
    }

    public function test_reglas_and_ayuda_during_a_play_do_not_spend_attempts(): void
    {
        $this->onboardSim();

        $this->assertStringContainsString('Palabra oculta', $this->sim('reglas')->json('replies.0.body'));
        $this->assertSame('ayuda', $this->sim('AYUDA')->json('intent'));
        $this->assertSame(0, Play::first()->moves()->count());
        $this->assertSame('in_game', $this->simUser()->session->state);
    }

    public function test_invalid_move_answers_format_without_spending_attempt(): void
    {
        $this->onboardSim();
        $reply = $this->sim('123')->json();

        $this->assertSame('move_invalid', $reply['intent']);
        $this->assertStringContainsString('5 letras', $reply['replies'][0]['body']);
        $this->assertSame(0, Play::first()->attempts);
    }

    public function test_day_change_abandons_the_half_played_game_and_offers_the_new_one(): void
    {
        $this->onboardSim();
        $this->sim('aeors');

        $this->travelToBa('2026-12-01 09:00'); // martes después de la salida
        $this->artisan('challenge:publish', ['--game' => 'hangman'])->assertSuccessful();

        $reply = $this->sim('e')->json();
        $this->assertSame('day_changed', $reply['intent']);
        $this->assertSame('JUGAR', $reply['replies'][0]['buttons'][0]['id']);
        $this->assertSame('abandoned', Play::orderBy('id')->first()->status);

        $new = $this->sim('JUGAR', 'Jugar')->json();
        $this->assertSame('play_start', $new['intent']);
        $this->assertSame(2, DailyChallenge::max('number'));
    }

    public function test_streak_grows_on_consecutive_days_and_resets_after_a_gap(): void
    {
        $this->onboardSim();
        $this->sim('gambeta');

        $this->travelToBa('2026-12-01 09:00');
        $this->artisan('challenge:publish', ['--game' => 'hangman']);
        $this->sim('jugar');
        $this->sim('chimichurri');
        $this->assertSame(2, $this->simUser()->current_streak);

        // El miércoles 2 hubo desafío y no lo jugó: se corta la racha.
        $this->travelToBa('2026-12-02 09:00');
        DailyChallenge::whereDate('game_day', '2026-12-01')->firstOrFail()->contentItem->update(['status' => 'approved']);
        $this->artisan('challenge:publish', ['--game' => 'hangman']);

        $this->travelToBa('2026-12-03 09:00');
        DailyChallenge::whereDate('game_day', '2026-12-02')->firstOrFail()->contentItem->update(['status' => 'approved']);
        $this->artisan('challenge:publish', ['--game' => 'hangman']);
        $this->sim('jugar');
        $this->assertSame('play_finished', $this->sim('chimichurri')->json('intent'));

        $user = $this->simUser();
        $this->assertSame(1, $user->current_streak);
        $this->assertSame(2, $user->best_streak);
    }

    public function test_unknown_input_is_marked_not_understood_with_menu(): void
    {
        $this->onboardSim();
        $this->sim('gambeta');

        $reply = $this->sim('qué onda')->json();
        $this->assertSame('unknown', $reply['intent']);
        $this->assertFalse($reply['understood']);
        $this->assertSame(['JUGAR', 'RANKING', 'AYUDA'], array_column($reply['replies'][0]['buttons'], 'id'));
        $this->assertFalse(Message::where('direction', 'in')->orderByDesc('id')->first()->understood);
    }

    public function test_command_aliases_from_settings(): void
    {
        app(Settings::class)->set('command_aliases', ['dale que va' => 'JUGAR']);
        $this->onboardSim();
        $this->sim('MENU');

        $this->assertSame('play_resume', $this->sim('Dale que va!')->json('intent'));
    }

    public function test_baja_and_alta(): void
    {
        $this->onboardSim();

        $this->assertSame('baja', $this->sim('BAJA')->json('intent'));
        $this->assertSame('unsubscribed', $this->simUser()->status);

        $silent = $this->sim('jugar')->json();
        $this->assertSame([], $silent['replies']);

        $this->assertSame('alta', $this->sim('alta')->json('intent'));
        $this->assertSame('active', $this->simUser()->status);
    }

    public function test_bot_paused_and_global_pause(): void
    {
        $this->onboardSim();

        $this->simUser()->update(['bot_paused' => true]);
        $this->assertSame([], $this->sim('a')->json('replies'));

        $this->simUser()->update(['bot_paused' => false]);
        app(Settings::class)->set('bot_global_pause', true);
        $this->assertSame('maintenance', $this->sim('a')->json('intent'));
    }

    public function test_no_challenge_when_the_days_game_has_no_module_yet(): void
    {
        config(['games.modules' => array_diff_key(config('games.modules'), ['order' => true])]);
        $this->travelToBa('2026-12-01 10:00'); // martes: Ordená, sin módulo registrado
        $this->onboardSim();

        $this->assertSame(0, DailyChallenge::count());
        $this->assertStringContainsString('Todavía no hay juego', $this->sim('jugar')->json('replies.0.body'));
    }

    public function test_simulator_can_replay_an_existing_past_challenge_without_publishing(): void
    {
        $this->onboardSim();
        $this->sim('gambeta');

        $this->travelToBa('2026-12-01 10:00');
        $this->assertSame('already_played', $this->sim('jugar', null, '2026-11-30')->json('intent'));
        $this->assertSame(1, DailyChallenge::count());

        $this->postJson('/admin/simulador/mensaje', ['text' => 'jugar', 'date' => '2026-11-20'])->assertStatus(422);
    }

    public function test_reset_clears_the_test_user(): void
    {
        $this->onboardSim();
        $this->actingAs($this->admin, 'admin')->postJson('/admin/simulador/reiniciar')->assertOk();

        $this->assertSame(0, Play::count());
        $this->assertSame('onboarding_welcome', $this->sim('hola')->json('intent'));
    }

    public function test_simulator_requires_login(): void
    {
        $this->get('/admin/simulador')->assertRedirect('/admin/login');
        $this->postJson('/admin/simulador/mensaje', ['text' => 'hola'])->assertUnauthorized();
    }
}

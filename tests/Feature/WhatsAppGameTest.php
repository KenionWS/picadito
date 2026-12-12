<?php

namespace Tests\Feature;

use App\Games\Rankings;
use App\Models\Play;
use App\Models\User;

/** Partida completa por WhatsApp (webhook → cola → Cloud API), con referido y ranking contra el simulador. */
class WhatsAppGameTest extends BotTestCase
{
    public function test_referral_onboarding_and_play_over_whatsapp(): void
    {
        $referrer = User::create(['wa_id' => '5491100000009', 'alias' => 'Padrino', 'status' => 'active']);
        $phone = '5491122223333';

        $this->say($phone, 'JUGAR '.$referrer->referral_code, 'Ana');
        $this->press($phone, 'ARRANCO', 'Arranco');
        $this->say($phone, 'Anita');

        $user = User::where('wa_id', $phone)->firstOrFail();
        $this->assertSame($referrer->id, $user->referred_by_user_id);
        $this->assertSame('Anita', $user->alias);

        $this->say($phone, 'GAMBETA');
        $bodies = $this->wa->bodies($phone);
        $this->assertStringContainsString('100 puntos', $bodies[count($bodies) - 1]);
        $this->assertStringStartsWith('Palabra oculta #1 🔤 1/4 ✅', Play::where('user_id', $user->id)->value('share_text'));
    }

    public function test_test_users_do_not_count_in_real_players_position(): void
    {
        // Jugador real: gana con 2 letras extra (80).
        $this->say('5491100000001', 'hola');
        $this->press('5491100000001', 'ARRANCO', 'Arranco');
        $this->say('5491100000001', 'Real');
        $this->say('5491100000001', 'aeors');
        $this->say('5491100000001', 'm t');
        $this->say('5491100000001', 'gambeta');

        // Usuario del simulador: gana con 100, pero no aparece para los demás.
        $this->onboardSim();
        $sim = $this->sim('gambeta')->json('replies.1.body'); // replies.0 es el sticker
        $this->assertStringContainsString('Puesto #1 de 2', $sim); // él se ve a sí mismo

        $real = Play::whereHas('user', fn ($q) => $q->where('wa_id', '5491100000001'))->firstOrFail();
        $this->assertSame(['position' => 1, 'players' => 1, 'score' => 80], app(Rankings::class)->dailyStanding($real->challenge, $real->user));
    }
}

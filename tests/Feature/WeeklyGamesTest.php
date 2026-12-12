<?php

namespace Tests\Feature;

use App\Models\DailyChallenge;
use App\Models\Play;

/** Una semana entera en el simulador: cada día publica su juego y se puede ganar de punta a punta. */
class WeeklyGamesTest extends BotTestCase
{
    /** Inputs ganadores a partir del snapshot publicado. */
    private function winningInputs(array $snapshot): array
    {
        return match ($snapshot['_meta']['game']) {
            'hangman' => [$snapshot['word']],
            'order' => [implode('', $snapshot['correct'])],
            'code' => [$snapshot['secret']],
            'whois', 'emoji' => [$snapshot['answer']],
            'price' => array_map(fn ($p) => (string) (int) $p['price'], $snapshot['products']),
            'connections' => array_map(function ($g) use ($snapshot) {
                $numbers = [];
                foreach ($snapshot['words'] as $i => $w) {
                    if ($w['group'] === $g) {
                        $numbers[] = $i + 1;
                    }
                }

                return implode(' ', $numbers);
            }, [0, 1, 2]),
        };
    }

    public function test_each_weekday_publishes_its_own_game_and_it_can_be_won(): void
    {
        $expected = [
            '2026-11-30' => ['hangman', 'Palabra oculta #'],
            '2026-12-01' => ['order', 'Ordená #'],
            '2026-12-02' => ['code', 'Código #'],
            '2026-12-03' => ['whois', 'Adiviná quién #'],
            '2026-12-04' => ['emoji', 'Emojis #'],
            '2026-12-05' => ['price', '¿Cuánto sale? #'],
            '2026-12-06' => ['connections', 'Conexiones #'],
        ];

        $first = true;
        foreach ($expected as $day => [$game, $sharePrefix]) {
            $this->travelToBa("$day 10:00");

            if ($first) {
                $this->onboardSim(); // el onboarding termina arrancando el juego del día
                $first = false;
            } else {
                $this->sim('jugar')->assertJsonPath('intent', 'play_start');
            }

            $challenge = DailyChallenge::whereDate('game_day', $day)->firstOrFail();
            $this->assertSame($game, $challenge->snapshot['_meta']['game'], "juego del $day");

            $replies = [];
            foreach ($this->winningInputs($challenge->snapshot) as $input) {
                $replies = $this->sim($input)->json('replies');
            }

            $play = Play::where('user_id', $this->simUser()->id)->where('daily_challenge_id', $challenge->id)->firstOrFail();
            $this->assertSame('won', $play->status, "resultado del $day");
            $this->assertGreaterThan(0, $play->score);

            $bodies = array_column($replies, 'body');
            $this->assertStringStartsWith($sharePrefix, $play->share_text, "texto compartible del $day");
            $this->assertStringContainsString('Desafiá a tus amigos', end($bodies), "un solo mensaje al terminar el $day");
        }
    }
}

<?php

namespace Tests\Feature;

use App\Games\Rankings;
use App\Models\League;

class RankingTest extends BotTestCase
{
    private function rankings(): Rankings
    {
        return app(Rankings::class);
    }

    public function test_daily_shares_position_on_ties_and_skips_unfinished_and_test_users(): void
    {
        $monday = $this->challengeOn('2026-11-30');
        $ana = $this->player('Ana');
        $beto = $this->player('Beto');
        $caro = $this->player('Caro');
        $test = $this->player('Tester', ['is_test' => true]);
        $nico = $this->player('Nico');

        $this->finished($ana, $monday, 80, '2026-11-30 09:30');
        $this->finished($beto, $monday, 90, '2026-11-30 11:00');
        $this->finished($caro, $monday, 80, '2026-11-30 09:00'); // mismo puntaje que Ana: comparten el puesto
        $this->finished($test, $monday, 100, '2026-11-30 08:10');
        $this->finished($nico, $monday, 0, '2026-11-30 08:05', 'lost');

        $top = $this->rankings()->dailyTop($monday);
        $this->assertSame(['Beto', 'Caro', 'Ana', 'Nico'], $top->pluck('alias')->all());
        $this->assertSame([1, 2, 2, 4], $top->pluck('position')->all());

        $this->assertSame(['position' => 2, 'players' => 4, 'score' => 80], $this->rankings()->dailyStanding($monday, $ana));
        $this->assertSame(['position' => 2, 'players' => 4, 'score' => 80], $this->rankings()->dailyStanding($monday, $caro));
        $this->assertSame(4, $this->rankings()->dailyStanding($monday, $nico)['position'], 'después de un empate se saltean puestos');
        // El usuario de test se ve a sí mismo, pero no aparece para los demás.
        $this->assertSame(['position' => 1, 'players' => 5, 'score' => 100], $this->rankings()->dailyStanding($monday, $test));
        $this->assertSame(['players' => 4, 'win_pct' => 75], $this->rankings()->dailyStats($monday));
    }

    public function test_abandoned_and_in_progress_plays_do_not_count(): void
    {
        $monday = $this->challengeOn('2026-11-30');
        $this->finished($this->player('Ana'), $monday, 0, '2026-11-30 09:00', 'abandoned');
        $this->finished($this->player('Beto'), $monday, 0, '2026-11-30 09:00', 'in_progress');

        $this->assertTrue($this->rankings()->dailyTop($monday)->isEmpty());
    }

    public function test_weekly_sums_monday_to_sunday(): void
    {
        $lastSunday = $this->challengeOn('2026-11-29');
        $monday = $this->challengeOn('2026-11-30');
        $tuesday = $this->challengeOn('2026-12-01');
        $nextMonday = $this->challengeOn('2026-12-07');

        $ana = $this->player('Ana');
        $beto = $this->player('Beto');

        $this->finished($ana, $lastSunday, 100, '2026-11-29 10:00');   // semana anterior
        $this->finished($ana, $monday, 70, '2026-11-30 10:00');
        $this->finished($ana, $tuesday, 60, '2026-12-01 10:00');
        $this->finished($beto, $monday, 100, '2026-11-30 10:00');
        $this->finished($beto, $tuesday, 30, '2026-12-01 09:00');
        $this->finished($beto, $nextMonday, 100, '2026-12-07 10:00'); // semana siguiente

        $this->assertSame(['2026-11-30', '2026-12-06'], $this->rankings()->weekRange('2026-12-03'));

        $week = $this->rankings()->weekly('2026-12-03');
        $this->assertSame([['Beto', 130, 2, 1], ['Ana', 130, 2, 1]], $week->map(fn ($r) => [$r->alias, $r->points, $r->plays, $r->position])->all(),
            'a igual suma comparten el puesto');
        $this->assertSame(['position' => 1, 'players' => 2, 'points' => 130], $this->rankings()->weeklyStanding('2026-12-03', $ana));
    }

    public function test_league_scope(): void
    {
        $monday = $this->challengeOn('2026-11-30');
        [$ana, $beto, $caro] = [$this->player('Ana'), $this->player('Beto'), $this->player('Caro')];
        $this->finished($ana, $monday, 50, '2026-11-30 10:00');
        $this->finished($beto, $monday, 90, '2026-11-30 10:00');
        $this->finished($caro, $monday, 70, '2026-11-30 10:00');

        $league = League::create(['name' => 'Oficina', 'code' => 'OFI123', 'owner_user_id' => $ana->id]);
        $league->members()->attach([$ana->id => ['joined_at' => now()], $caro->id => ['joined_at' => now()]]);

        $standing = $this->rankings()->dailyStanding($monday, $ana, $this->rankings()->memberIds($league));
        $this->assertSame(['position' => 2, 'players' => 2, 'score' => 50], $standing);
        $this->assertSame(['Oficina'], $this->rankings()->leaguesOf($ana)->pluck('name')->all());
    }

    // --- Comandos ---------------------------------------------------------------------------

    public function test_ranking_command_shows_top_10_my_position_and_buttons(): void
    {
        $monday = $this->challengeOn('2026-11-30');
        foreach (range(1, 12) as $i) {
            $this->finished($this->player("Jugador$i"), $monday, 100 - $i * 5, '2026-11-30 11:00');
        }
        $this->onboardSim();
        $this->sim('aeors');
        $this->sim('m');
        $end = $this->sim('mate')->json('replies.1.body'); // gana con 1 letra extra: 90 puntos
        $this->assertStringContainsString("🥇 Jugador1 · 95\n🥈 Tester · 90 👈\n🥈 Jugador2 · 90\n4. Jugador3 · 85\n5. Jugador4 · 80\n", $end);

        $reply = $this->sim('RANKING', 'Ranking')->json();
        $body = $reply['replies'][0]['body'];

        $this->assertSame('ranking', $reply['intent']);
        $this->assertStringContainsString('🥇 *Ranking de hoy* · Palabra oculta #1', $body);
        $this->assertStringContainsString('🥇 Jugador1 · 95', $body);
        $this->assertStringContainsString('🥈 Tester · 90 👈', $body); // empata con Jugador2
        $this->assertStringContainsString('🥈 Jugador2 · 90', $body);
        $this->assertStringContainsString('4. Jugador3 · 85', $body);
        $this->assertStringNotContainsString('Jugador10 ', $body); // solo top 10
        $this->assertStringContainsString('Tu puesto: #2 de 13 con 90 puntos.', $body);
        $this->assertSame(['SEMANA', 'LIGAS'], array_column($reply['replies'][0]['buttons'], 'id'));
    }

    public function test_i_always_see_myself_in_the_top_when_tied(): void
    {
        $monday = $this->challengeOn('2026-11-30');
        foreach (range(1, 12) as $i) {
            $this->finished($this->player("Jugador$i"), $monday, 100, '2026-11-30 08:05');
        }
        $this->onboardSim();
        $this->sim('mate'); // 100 puntos, último en terminar

        $body = $this->sim('RANKING', 'Ranking')->json('replies.0.body');
        $this->assertStringContainsString('🥇 Tester · 100 👈', $body);
        $this->assertStringContainsString('Tu puesto: #1 de 13 con 100 puntos.', $body);
        $this->assertStringContainsString('🥇 Tester · 100 👈', $this->sim('SEMANA', 'Semana')->json('replies.0.body'));
    }

    public function test_ranking_before_anyone_finished(): void
    {
        $this->onboardSim();
        $this->sim('MENU');

        $this->assertStringContainsString('Todavía nadie terminó', $this->sim('ranking')->json('replies.0.body'));
    }

    public function test_ranking_when_i_did_not_play_yet(): void
    {
        $monday = $this->challengeOn('2026-11-30');
        $this->finished($this->player('Ana'), $monday, 80, '2026-11-30 09:00');
        $this->onboardSim();
        $this->sim('MENU');

        $this->assertStringContainsString('Todavía no jugaste hoy', $this->sim('ranking')->json('replies.0.body'));
    }

    public function test_semana_command(): void
    {
        $this->travelToBa('2026-12-01 10:00');
        $monday = $this->challengeOn('2026-11-30');
        $tuesday = $this->challengeOn('2026-12-01');
        $ana = $this->player('Ana');
        $this->finished($ana, $monday, 80, '2026-11-30 09:00');
        $this->finished($ana, $tuesday, 70, '2026-12-01 09:00');

        $this->onboardSim();
        $this->sim('tango');

        $body = $this->sim('SEMANA', 'Semana')->json('replies.0.body');
        $this->assertStringContainsString('📅 *Ranking de la semana* (30/11 al 06/12)', $body);
        $this->assertStringContainsString('🥇 Ana · 150', $body);
        $this->assertStringContainsString('🥈 Tester · 100 👈', $body);
        $this->assertStringContainsString('Tu puesto: #2 de 2 con 100 puntos (máximo 700).', $body);
    }
}

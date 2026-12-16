<?php

namespace Tests\Unit;

use App\Games\Modules\SeriesModule;
use App\Telegram\LooseAnswer;
use Tests\TestCase;

/** ¿Qué sigue?, y la comparación de respuestas escritas de Foto flash. */
class SeriesModuleTest extends TestCase
{
    private function payload(): array
    {
        return (require database_path('seeders/data/series.php'))[0]['payload']; // 42, S (Sábado), 312211
    }

    public function test_scores_by_attempt_and_shares_without_spoilers(): void
    {
        $m = app(SeriesModule::class);
        $c = $m->buildChallenge($this->payload(), []);
        $r = $m->handleInput($c, $m->initialState($c), 'es 42');
        $this->assertStringContainsString('+100', $r->messages[0]->body);
        $r = $m->handleInput($c, $r->state, 'PISTA');
        $this->assertStringContainsString('todas las semanas', $r->messages[0]->body);
        $this->assertFalse($m->handleInput($c, $r->state, 'pista')->valid);
        $r = $m->handleInput($c, $r->state, 'sabado');
        $r = $m->handleInput($c, $r->state, '13112221');
        $this->assertFalse($r->finished);
        $r = $m->handleInput($c, $r->state, '312212');
        $this->assertSame([true, 'won', 4, 1], [$r->finished, $r->outcome, $r->attempts, $r->hintsUsed]);
        $this->assertSame(50, $m->score($c, $r->state, 'won'));
        $this->assertStringStartsWith('¿Qué sigue? #3 🔮 🟩🟨🟥', $m->shareText($c, $r->state, 3, 50));
    }

    public function test_numbers_are_exact_and_all_the_content_is_valid(): void
    {
        $s = ['answer' => '1024', 'aliases' => []];
        $this->assertTrue(SeriesModule::matches('1.024', $s));
        foreach (['1025', '10 24', '-', 'mil'] as $bad) {
            $this->assertFalse(SeriesModule::matches($bad, $s), $bad);
        }
        $m = app(SeriesModule::class);
        $seen = [];
        foreach (require database_path('seeders/data/series.php') as $item) {
            $this->assertSame([], $m->validateContent($item['payload'])->errors);
            $seen[] = array_column($item['payload']['series'], 'sequence');
        }
        $this->assertCount(30, array_unique(array_merge(...$seen)));
        $this->assertNotSame([], $m->validateContent(['series' => [[], [], []]])->errors);
    }

    public function test_loose_answers(): void
    {
        foreach ([['Roja', 'rojo'], ['eran tres', '3'], ['azules', 'azul'], ['el perro', 'Un perro'], ['bicicelta', 'bicicleta'], ['color rojo', 'rojo'], ['uno', '1']] as [$input, $valid]) {
            $this->assertTrue(LooseAnswer::matches($input, [$valid]), $input);
        }
        foreach ([['verde', 'azul'], ['12', '13'], ['1', '1 perro'], ['!!', 'rojo'], ['dos perros', 'perro']] as [$input, $valid]) {
            $this->assertFalse(LooseAnswer::matches($input, [$valid]), $input);
        }
    }
}

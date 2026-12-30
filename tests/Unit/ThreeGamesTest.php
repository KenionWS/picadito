<?php

namespace Tests\Unit;

use App\Admin\ContentPayload;
use App\Games\Countries;
use App\Games\GameRegistry;
use App\Games\Modules\LiesModule;
use App\Games\Modules\ProverbModule;
use App\Games\Modules\WhereModule;
use Tests\TestCase;

/** Refrán roto, Dos verdades y un verso y ¿Dónde queda? */
class ThreeGamesTest extends TestCase
{
    private function payload(string $code, int $i = 0): array
    {
        return (require database_path('seeders/data/three_games.php'))[$code][$i]['payload'];
    }

    public function test_the_first_content_is_valid_unique_and_survives_the_csv(): void
    {
        foreach (require database_path('seeders/data/three_games.php') as $code => $items) {
            $module = app(GameRegistry::class)->get($code);
            $this->assertCount(5, $items);
            foreach ($items as $item) {
                $validation = $module->validateContent($item['payload']);
                $this->assertSame([[], []], [$validation->errors, $validation->warnings]);
                $this->assertEquals($item['payload'], ContentPayload::unflatten(array_map('strval', ContentPayload::flatten($item['payload']))));
                $this->assertNotSame('', $module->adminPreview($item['payload']));
            }
            $this->assertCount(5, array_unique(array_map(fn ($i) => $module->fingerprint($i['payload']), $items)));
            $this->assertNotSame([], $module->validateContent([])->errors);
        }
    }

    public function test_proverb_accepts_loose_versions_but_not_another_proverb(): void
    {
        $m = app(ProverbModule::class);
        $right = [
            ['más vale pájaro en mano', 'mas vale pajaro en mano que 100 volando', 'pajaro en mano que cien bolando'],
            ['a caballo regalado no le mires los dientes', 'A caballo regalado'],
            ['camaron que se duerme', 'camarón que se duerme se lo lleva la corriente'],
            ['en casa de herrero cuchillo de palo', 'en casa de herrero'],
            ['no por mucho madrugar se amanece mas temprano'],
        ];
        foreach ($right as $i => $inputs) {
            $c = $m->buildChallenge($this->payload('proverb', $i), []);
            foreach ($inputs as $input) {
                $this->assertSame('won', $m->handleInput($c, $m->initialState($c), $input)->outcome, $input);
            }
            foreach (['más vale tarde que nunca', 'no se', 'al que madruga dios lo ayuda', 'perro que ladra no muerde', 'a caballo', 'mucho ruido y pocas nueces'] as $input) {
                $this->assertNull($m->handleInput($c, $m->initialState($c), $input)->outcome, "$input en $i");
            }
        }
    }

    public function test_proverb_hints_score_and_share(): void
    {
        $m = app(ProverbModule::class);
        $c = $m->buildChallenge($this->payload('proverb'), []);
        $r = $m->handleInput($c, $m->initialState($c), 'ni idea');
        $this->assertStringContainsString('lo seguro', $r->messages[0]->body);
        $r = $m->handleInput($c, $r->state, 'PISTA');
        $this->assertStringContainsString('Más vale…', $r->messages[0]->body);
        $this->assertFalse($m->handleInput($c, $r->state, 'pista')->valid);
        $r = $m->handleInput($c, $r->state, $c['answer']);
        $this->assertSame(['won', 40], [$r->outcome, $m->score($c, $r->state, 'won')]);
        $this->assertStringStartsWith('Refrán roto #7 🧉 2 pistas ✅', $m->shareText($c, $r->state, 7, 40));
    }

    public function test_lies_are_answered_in_one_message(): void
    {
        $m = app(LiesModule::class);
        $c = $m->buildChallenge($this->payload('lies'), []); // 2 1 2
        $giveaway = $this->payload('lies');
        $giveaway['rounds'][2]['lie'] = 3;
        $this->assertArrayHasKey('rounds', $m->validateContent($giveaway)->warnings);
        foreach (['2 1', '2 1 4', 'hola', '2131'] as $bad) {
            $this->assertFalse($m->handleInput($c, $m->initialState($c), $bad)->valid, $bad);
        }
        foreach ([['212', 'won', 100, '🟩🟩🟩'], ['2, 1 y 1', 'won', 67, '🟩🟩🟥'], ['2 2 1', 'lost', 33, '🟩🟥🟥'], ['1 2 1', 'lost', 0, '🟥🟥🟥']] as [$input, $outcome, $score, $marks]) {
            $r = $m->handleInput($c, $m->initialState($c), $input);
            $this->assertSame([true, $outcome, $score], [$r->finished, $r->outcome, $m->score($c, $r->state, $r->outcome)], $input);
            $this->assertStringContainsString($marks, $m->shareText($c, $r->state, 1, $score));
            $this->assertStringContainsString('Alan Shepard', $r->messages[0]->body);
        }
    }

    public function test_where_guides_with_distance_direction_and_a_hint(): void
    {
        $m = app(WhereModule::class);
        $c = $m->buildChallenge($this->payload('where', 2), []); // Portugal
        $r = $m->handleInput($c, $m->initialState($c), 'brazil');
        $this->assertMatchesRegularExpression('/Brasil · 7\.\d00 km ↗️/u', $r->messages[0]->body);
        foreach (['Narnia', 'Brasil', ''] as $free) {
            $again = $m->handleInput($c, $r->state, $free);
            $this->assertSame([false, 1], [$again->valid, $again->attempts], $free);
        }
        $r = $m->handleInput($c, $r->state, 'PISTA');
        $this->assertStringContainsString('siete colinas', $r->messages[0]->body);
        $this->assertSame([1, 1], [$r->attempts, $r->hintsUsed]);
        $this->assertFalse($m->handleInput($c, $r->state, 'pista')->valid);
        $r = $m->handleInput($c, $r->state, 'España');
        $r = $m->handleInput($c, $r->state, '¿Es Portugal?');
        $this->assertSame(['won', 55], [$r->outcome, $m->score($c, $r->state, 'won')]);
        $this->assertStringStartsWith("¿Dónde queda? #9 🌍 3/6 💡\n🟥🟩✅", $m->shareText($c, $r->state, 9, 55));
    }

    public function test_where_is_lost_at_the_sixth_and_never_scores_below_the_minimum(): void
    {
        $m = app(WhereModule::class);
        $c = $m->buildChallenge($this->payload('where'), []); // Perú
        $state = $m->handleInput($c, $m->initialState($c), 'pista')->state;
        foreach (['Chile', 'Bolivia', 'Ecuador', 'Colombia', 'Brasil'] as $guess) {
            $r = $m->handleInput($c, $state, $guess);
            $state = $r->state;
        }
        $this->assertStringContainsString('un solo intento', $r->messages[0]->body);
        $won = $m->handleInput($c, $state, 'peru');
        $this->assertSame(10, $m->score($c, $won->state, 'won'));
        $lost = $m->handleInput($c, $state, 'China');
        $this->assertSame([true, 'lost', 0], [$lost->finished, $lost->outcome, $m->score($c, $lost->state, 'lost')]);
        $this->assertStringContainsString('Era *Perú*', $lost->messages[0]->body);
        $this->assertStringContainsString('X/6', $m->shareText($c, $lost->state, 1, 0));
    }

    public function test_countries(): void
    {
        foreach (['EEUU' => 'Estados Unidos', 'holanda' => 'Países Bajos', 'Inglaterra' => 'Reino Unido', 'niger' => 'Níger', 'nigeria' => 'Nigeria',
            'la india' => 'India', 'el salvador' => 'El Salvador', 'Qatar' => 'Catar', 'austria' => 'Austria', 'autralia' => 'Australia',
            'corea del sur' => 'Corea del Sur', 'suisa' => 'Suiza', 'argentna' => 'Argentina'] as $input => $country) {
            $this->assertSame($country, Countries::find($input), $input);
        }
        foreach (['', 'europa', 'africa', 'buenos aires', 'no se', 'hola', 'pasame otra pista'] as $input) {
            $this->assertNull(Countries::find($input), $input);
        }
        foreach (Countries::names() as $name) {
            $this->assertSame($name, Countries::find($name));
        }
        $this->assertCount(197, Countries::names());

        foreach ([['Argentina', 'Brasil', '↗️'], ['España', 'Francia', '↗️'], ['Egipto', 'Marruecos', '⬅️'], ['Chile', 'Perú', '⬆️'],
            ['Argentina', 'Japón', '↖️'], ['Nueva Zelanda', 'Chile', '➡️'], ['Fiyi', 'Samoa', '↗️'], ['Italia', 'Sudáfrica', '⬇️']] as [$from, $to, $arrow]) {
            $this->assertSame($arrow, Countries::arrow($from, $to), "$from a $to");
        }
        $this->assertEqualsWithDelta(18000, Countries::distance('Argentina', 'Japón'), 700);
        $this->assertSame(Countries::distance('Perú', 'China'), Countries::distance('China', 'Perú'));
    }
}

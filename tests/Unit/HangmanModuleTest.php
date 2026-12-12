<?php

namespace Tests\Unit;

use App\Games\Modules\HangmanModule;
use App\Support\BotTexts;
use Tests\TestCase;

class HangmanModuleTest extends TestCase
{
    private HangmanModule $module;

    protected function setUp(): void
    {
        parent::setUp();
        $this->module = new HangmanModule(new BotTexts(useDatabase: false));
    }

    private function challenge(string $word = 'Gambeta', ?string $hint = 'Lo que hacía Maradona'): array
    {
        return $this->module->buildChallenge(
            ['word' => $word, 'category' => 'Fútbol', 'hint' => $hint],
            HangmanModule::DEFAULT_CONFIG + ['rules_text' => 'Reglas'],
        );
    }

    /** Juega una secuencia de inputs y devuelve el último resultado. */
    private function playAll(array $challenge, array $inputs)
    {
        $state = $this->module->initialState($challenge);
        $result = null;
        foreach ($inputs as $input) {
            $result = $this->module->handleInput($challenge, $state, $input);
            $state = $result->state;
        }

        return $result;
    }

    public function test_validate_content(): void
    {
        $this->assertTrue($this->module->validateContent(['word' => 'Chimichurri', 'category' => 'Comida'])->passes());
        $this->assertTrue($this->module->validateContent(['word' => 'Dulce de leche', 'category' => 'Comida'])->passes());

        $this->assertArrayHasKey('word', $this->module->validateContent(['word' => '', 'category' => 'X'])->errors);
        $this->assertArrayHasKey('word', $this->module->validateContent(['word' => 'abc', 'category' => 'X'])->errors);
        $this->assertArrayHasKey('word', $this->module->validateContent(['word' => 'R2D2', 'category' => 'X'])->errors);
        $this->assertArrayHasKey('category', $this->module->validateContent(['word' => 'Gambeta'])->errors);
    }

    public function test_fingerprint_ignores_case_and_accents(): void
    {
        $this->assertSame(
            $this->module->fingerprint(['word' => 'Canción']),
            $this->module->fingerprint(['word' => 'CANCION']),
        );
    }

    public function test_intro_shows_rules_and_hidden_board(): void
    {
        $challenge = $this->challenge();
        $intro = $this->module->intro($challenge, $this->module->initialState($challenge));

        $this->assertCount(1, $intro);
        $this->assertStringContainsString('Reglas', $intro[0]->body);
        $this->assertStringContainsString('_ _ _ _ _ _ _', $intro[0]->body);
        $this->assertStringNotContainsString('GAMBETA', $intro[0]->body);
    }

    public function test_first_move_is_five_free_letters_together_or_separated(): void
    {
        $c = $this->challenge();
        foreach (['aeors', 'A E O R S', 'a, e, o, r, s'] as $input) {
            $r = $this->playAll($c, [$input]);
            $this->assertTrue($r->valid, $input);
            $this->assertStringContainsString('_ A _ _ E _ A', $r->messages[0]->body);
            $this->assertStringContainsString('Están: *A E*', $r->messages[0]->body);
            $this->assertStringContainsString('No están: O R S', $r->messages[0]->body);
            $this->assertStringContainsString('Te quedan 3 jugadas', $r->messages[0]->body);
            $this->assertStringContainsString('100 puntos', $r->messages[0]->body);
        }
    }

    public function test_invalid_inputs_do_not_spend_moves(): void
    {
        $c = $this->challenge();
        foreach (['', '123', '?!', 'a', 'a e o', 'a a e o r', 'a e o r s t', 'pista', 'hola'] as $input) {
            $r = $this->playAll($c, [$input]);
            $this->assertFalse($r->valid, "«{$input}»");
            $this->assertStringContainsString('5 letras', $r->messages[0]->body);
            $this->assertSame(0, $r->attempts);
        }

        $state = $this->playAll($c, ['aeors', 'gambito'])->state;
        foreach (['', '12', 'a', 'E O', 'pelotazo', 'mt', 'gambito'] as $input) {
            $r = $this->module->handleInput($c, $state, $input);
            $this->assertFalse($r->valid, "«{$input}»");
            $this->assertSame($state, $r->state);
        }
    }

    public function test_scores_by_what_was_asked(): void
    {
        $c = $this->challenge();
        $score = function (array $inputs) use ($c) {
            $r = $this->playAll($c, $inputs);

            return [$r->outcome, $r->attempts, $this->module->score($c, $r->state, (string) $r->outcome)];
        };

        $this->assertSame(['won', 1, 100], $score(['gambeta']), 'de una');
        $this->assertSame(['won', 2, 100], $score(['aeors', 'gambeta']));
        $this->assertSame(['won', 3, 80], $score(['aeors', 'm t', 'gambeta']));
        $this->assertSame(['won', 3, 90], $score(['aeors', 'a e m', 'gambeta']), 'las repetidas no se cobran');
        $this->assertSame(['won', 3, 90], $score(['aeors', 'pista', 'Gambeta']));
        $this->assertSame(['won', 4, 60], $score(['aeors', 'gambito', 'm t', 'gambeta']));
        $this->assertSame(['won', 2, 60], $score(['aeors', 'g m b t']), 'completarla con letras también gana');
        $this->assertSame(['won', 4, 10], $score(['aeors', 'm t b c d f h j k', 'pista', 'gambeta']), 'mínimo 10');
        $this->assertSame(['lost', 4, 0], $score(['aeors', 'gambito', 'gambada', 'gambote']));
    }

    public function test_last_move_is_only_for_the_word(): void
    {
        $c = $this->challenge();
        $before = $this->playAll($c, ['aeors', 'm', 'pista']);
        $this->assertStringContainsString('última jugada', $before->messages[0]->body);
        $this->assertStringContainsString('Maradona', $before->messages[0]->body);
        $this->assertStringNotContainsString('PISTA', $before->messages[0]->body);

        $r = $this->module->handleInput($c, $before->state, 'g b t');
        $this->assertFalse($r->valid);
        $this->assertStringContainsString('arriesgar la palabra', $r->messages[0]->body);
        $this->assertSame('won', $this->module->handleInput($c, $before->state, 'gambeta')->outcome);
    }

    public function test_hint_is_not_offered_when_there_is_none(): void
    {
        $c = $this->challenge(hint: null);
        $r = $this->playAll($c, ['aeors']);
        $this->assertStringNotContainsString('PISTA', $r->messages[0]->body);
        $this->assertFalse($this->module->handleInput($c, $r->state, 'pista')->valid);
    }

    public function test_five_letter_words_accents_and_phrases(): void
    {
        // Con 5 letras, la primera jugada puede ser la palabra o las letras: si no acierta, son letras y no resta.
        $tango = $this->challenge('Tango');
        $this->assertSame('won', $this->playAll($tango, ['tango'])->outcome);
        $r = $this->playAll($tango, ['mango']);
        $this->assertStringContainsString('_ A N G O', $r->messages[0]->body);
        $this->assertStringContainsString('100 puntos', $r->messages[0]->body);

        $this->assertStringContainsString('_ _ _ _ _ Ó _', $this->playAll($this->challenge('Canción'), ['óuelr'])->messages[0]->body);

        $phrase = $this->challenge('Dulce de leche');
        $this->assertStringContainsString('_ U L _ E   _ E   L E _ _ E', $this->playAll($phrase, ['aeoul'])->messages[0]->body);
        $this->assertSame('won', $this->playAll($phrase, ['aeoul', 'dulce de leche'])->outcome);
    }

    public function test_share_text_has_no_spoilers(): void
    {
        $c = $this->challenge();
        $won = $this->playAll($c, ['aeors', 'm t', 'gambeta']);
        $this->assertSame("Palabra oculta #142 🔤 3/4 ✅\nBocho · Usá el bocho.", $this->module->shareText($c, $won->state, 142, 80));

        $lost = $this->playAll($c, ['aeors', 'gambito', 'gambada', 'gambote']);
        $this->assertSame("Palabra oculta #142 🔤 X/4 ❌\nBocho · Usá el bocho.", $this->module->shareText($c, $lost->state, 142, 0));
    }
}

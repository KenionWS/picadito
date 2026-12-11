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

    public function test_correct_and_wrong_letters(): void
    {
        $challenge = $this->challenge();
        $state = $this->module->initialState($challenge);

        $hit = $this->module->handleInput($challenge, $state, 'a');
        $this->assertTrue($hit->valid);
        $this->assertFalse($hit->finished);
        $this->assertStringContainsString('_ A _ _ _ _ A', $hit->messages[0]->body);
        $this->assertSame(0, $hit->state['errors']);

        $miss = $this->module->handleInput($challenge, $hit->state, 'z');
        $this->assertTrue($miss->valid);
        $this->assertSame(1, $miss->state['errors']);
        $this->assertSame(2, $miss->attempts);
    }

    public function test_invalid_inputs_do_not_spend_attempts(): void
    {
        $challenge = $this->challenge();
        $state = $this->module->handleInput($challenge, $this->module->initialState($challenge), 'a')->state;

        foreach (['', '123', '?!', 'a'] as $input) {
            $result = $this->module->handleInput($challenge, $state, $input);
            $this->assertFalse($result->valid, "«{$input}» debería ser inválido");
            $this->assertSame(0, $result->state['errors']);
            $this->assertSame(1, $result->attempts);
        }
    }

    public function test_letters_with_accents_match(): void
    {
        $challenge = $this->challenge('Canción');
        $result = $this->module->handleInput($challenge, $this->module->initialState($challenge), 'ó');
        $this->assertStringContainsString('_ _ _ _ _ Ó _', $result->messages[0]->body);
    }

    public function test_win_by_letters_with_no_errors_scores_100(): void
    {
        $challenge = $this->challenge();
        $result = $this->playAll($challenge, ['g', 'a', 'm', 'b', 'e', 't']);

        $this->assertTrue($result->finished);
        $this->assertSame('won', $result->outcome);
        $this->assertSame(100, $this->module->score($challenge, $result->state, 'won'));
        $this->assertStringContainsString('GAMBETA', $result->messages[0]->body);
    }

    public function test_win_with_max_errors_scores_minimum_40(): void
    {
        $challenge = $this->challenge();
        // 6 errores (el máximo permitido) y después la palabra.
        $result = $this->playAll($challenge, ['z', 'x', 'w', 'q', 'u', 'i', 'gambeta']);

        $this->assertSame('won', $result->outcome);
        $this->assertSame(6, $result->state['errors']);
        $this->assertSame(40, $this->module->score($challenge, $result->state, 'won'));
    }

    public function test_seventh_error_loses_with_zero(): void
    {
        $challenge = $this->challenge();
        $result = $this->playAll($challenge, ['z', 'x', 'w', 'q', 'u', 'i', 'o']);

        $this->assertTrue($result->finished);
        $this->assertSame('lost', $result->outcome);
        $this->assertSame(0, $this->module->score($challenge, $result->state, 'lost'));
        $this->assertStringContainsString('GAMBETA', $result->messages[0]->body);
    }

    public function test_wrong_word_costs_two_errors(): void
    {
        $challenge = $this->challenge();
        $result = $this->playAll($challenge, ['pelota']);

        $this->assertFalse($result->finished);
        $this->assertSame(2, $result->state['errors']);
    }

    public function test_hint_costs_one_error_and_only_once(): void
    {
        $challenge = $this->challenge();
        $first = $this->playAll($challenge, ['pista']);
        $this->assertTrue($first->valid);
        $this->assertSame(1, $first->state['errors']);
        $this->assertSame(1, $first->hintsUsed);
        $this->assertStringContainsString('Maradona', $first->messages[0]->body);

        $again = $this->module->handleInput($challenge, $first->state, 'PISTA');
        $this->assertFalse($again->valid);
        $this->assertSame(1, $again->state['errors']);
    }

    public function test_hint_not_available(): void
    {
        $challenge = $this->challenge(hint: null);
        $result = $this->playAll($challenge, ['pista']);
        $this->assertFalse($result->valid);
        $this->assertSame(0, $result->state['errors']);
    }

    public function test_multi_word_answer(): void
    {
        $challenge = $this->challenge('Dulce de leche');
        $first = $this->playAll($challenge, ['e']);
        $this->assertStringContainsString('_ _ _ _ E   _ E   _ E _ _ E', $first->messages[0]->body);

        $won = $this->playAll($challenge, ['dulce de leche']);
        $this->assertSame('won', $won->outcome);
    }

    public function test_share_text_has_no_spoilers(): void
    {
        $challenge = $this->challenge();
        $won = $this->playAll($challenge, ['z', 'x', 'gambeta']);
        $share = $this->module->shareText($challenge, $won->state, 142, 80);

        $this->assertSame('Palabra oculta #142 🔤 2 errores ✅'."\nBocho · Usá el bocho.", $share);
        $this->assertStringNotContainsStringIgnoringCase('gambeta', $share);

        $lost = $this->playAll($challenge, ['z', 'x', 'w', 'q', 'u', 'i', 'o']);
        $this->assertSame('Palabra oculta #142 🔤 ❌'."\nBocho · Usá el bocho.", $this->module->shareText($challenge, $lost->state, 142, 0));

        $one = $this->playAll($challenge, ['z', 'gambeta']);
        $this->assertSame('Palabra oculta #142 🔤 1 error ✅'."\nBocho · Usá el bocho.", $this->module->shareText($challenge, $one->state, 142, 90));
    }
}

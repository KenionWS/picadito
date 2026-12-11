<?php

namespace Tests\Unit;

use App\Games\GameModule;
use App\Games\Modules\CodeModule;
use App\Games\Modules\ConnectionsModule;
use App\Games\Modules\EmojiModule;
use App\Games\Modules\OrderModule;
use App\Games\Modules\PriceModule;
use App\Games\Modules\WhoisModule;
use App\Games\MoveResult;
use App\Support\BotTexts;
use Tests\TestCase;

/** Ordená, Código oculto, Adiviná quién, Emojis, ¿Cuánto sale? y Conexiones. */
class DailyGameModulesTest extends TestCase
{
    private BotTexts $texts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->texts = new BotTexts(useDatabase: false);
        $this->travelTo(now()->setDate(2026, 12, 1));
    }

    private function play(GameModule $module, array $challenge, array $inputs): MoveResult
    {
        $state = $module->initialState($challenge);
        $result = null;
        foreach ($inputs as $input) {
            $result = $module->handleInput($challenge, $state, $input);
            $state = $result->state;
        }

        return $result;
    }

    // --- Ordená -------------------------------------------------------------------------------

    private function orderPayload(): array
    {
        return ['instruction' => 'Del más viejo al más nuevo', 'items' => [
            ['label' => 'A', 'value' => 1978, 'value_display' => '1978'],
            ['label' => 'B', 'value' => 1986],
            ['label' => 'C', 'value' => 2002],
            ['label' => 'D', 'value' => 2014],
            ['label' => 'E', 'value' => 2022],
        ]];
    }

    private function correctOrder(array $challenge): string
    {
        return implode('', $challenge['correct']);
    }

    public function test_order_validation(): void
    {
        $m = new OrderModule($this->texts);
        $this->assertTrue($m->validateContent($this->orderPayload())->passes());

        $p = $this->orderPayload();
        $p['items'][1]['value'] = 1978;
        $this->assertArrayHasKey('items', $m->validateContent($p)->errors);

        $p = $this->orderPayload();
        array_pop($p['items']);
        $this->assertArrayHasKey('items', $m->validateContent($p)->errors);
    }

    public function test_order_shuffles_and_wins_on_second_attempt(): void
    {
        $m = new OrderModule($this->texts);
        $c = $m->buildChallenge($this->orderPayload(), []);

        $this->assertNotSame('12345', $this->correctOrder($c), 'el orden mostrado no puede ser el correcto');
        $labels = array_map(fn ($n) => $c['items'][$n - 1]['label'], $c['correct']);
        $this->assertSame(['A', 'B', 'C', 'D', 'E'], $labels);

        $invalid = $m->handleInput($c, $m->initialState($c), '11234');
        $this->assertFalse($invalid->valid);

        $wrong = strrev($this->correctOrder($c)) === $this->correctOrder($c) ? '12345' : strrev($this->correctOrder($c));
        $r = $this->play($m, $c, [$wrong, implode(' ', str_split($this->correctOrder($c)))]);
        $this->assertSame('won', $r->outcome);
        $this->assertSame(70, $m->score($c, $r->state, 'won'));
        $this->assertStringContainsString('1978', $r->messages[0]->body);
        $this->assertStringStartsWith('Ordená #5 🔢 2/3', $m->shareText($c, $r->state, 5, 70));
        $this->assertStringContainsString('🟩🟩🟩🟩🟩', $m->shareText($c, $r->state, 5, 70));
    }

    public function test_order_descending_and_partial_score_on_loss(): void
    {
        $m = new OrderModule($this->texts);
        $c = $m->buildChallenge($this->orderPayload() + ['direction' => 'desc'], []);
        $this->assertSame('E', $c['items'][$c['correct'][0] - 1]['label']);

        // Intercambia las dos primeras posiciones: 3 de 5 en su lugar.
        $g = $c['correct'];
        [$g[0], $g[1]] = [$g[1], $g[0]];
        $r = $this->play($m, $c, array_fill(0, 3, implode('', $g)));
        $this->assertSame('lost', $r->outcome);
        $this->assertSame(30, $m->score($c, $r->state, 'lost'));
        $this->assertStringContainsString('X/3', $m->shareText($c, $r->state, 1, 30));
    }

    // --- Código oculto --------------------------------------------------------------------------

    public function test_code_feedback_and_score(): void
    {
        $m = new CodeModule($this->texts);
        $this->assertTrue($m->validateContent(['secret' => null])->passes());
        $this->assertFalse($m->validateContent(['secret' => '1123'])->passes());

        $c = $m->buildChallenge(['secret' => '4729'], []);
        $state = $m->initialState($c);

        $this->assertFalse($m->handleInput($c, $state, '1123')->valid);
        $this->assertFalse($m->handleInput($c, $state, '12a4')->valid);

        $r = $m->handleInput($c, $state, '4972');
        $this->assertStringContainsString('🟢🟡🟡🟡', $r->messages[0]->body);
        $this->assertFalse($m->handleInput($c, $r->state, '4972')->valid, 'repetido no gasta intento');

        $r = $this->play($m, $c, ['1356', '4972', '4729']);
        $this->assertSame('won', $r->outcome);
        $this->assertSame(80, $m->score($c, $r->state, 'won'));
        $this->assertSame("Código #3 🔐 3/8\n⚫⚫⚫⚫\n🟢🟡🟡🟡\n🟢🟢🟢🟢"."\nBocho · Usá el bocho.", $m->shareText($c, $r->state, 3, 80));
    }

    public function test_code_random_secret_and_loss(): void
    {
        $m = new CodeModule($this->texts);
        $c = $m->buildChallenge(['secret' => ''], []);
        $this->assertMatchesRegularExpression('/^\d{4}$/', $c['secret']);
        $this->assertCount(4, array_unique(str_split($c['secret'])));

        $c = $m->buildChallenge(['secret' => '0123'], []);
        $guesses = ['4567', '4568', '4569', '4578', '4579', '4589', '4678', '4679'];
        $r = $this->play($m, $c, $guesses);
        $this->assertSame('lost', $r->outcome);
        $this->assertStringContainsString('0123', $r->messages[0]->body);
        $this->assertSame(0, $m->score($c, $r->state, 'lost'));
    }

    // --- Adiviná quién y Emojis -----------------------------------------------------------------

    private function whois(): array
    {
        return ['answer' => 'Manu Ginóbili', 'aliases' => ['Manu'], 'category' => 'Deportista',
            'clues' => ['P1', 'P2', 'P3', 'P4', 'P5']];
    }

    public function test_whois_clues_alias_and_fuzzy(): void
    {
        $m = new WhoisModule($this->texts);
        $this->assertTrue($m->validateContent($this->whois())->passes());
        $this->assertArrayHasKey('clues', $m->validateContent(['clues' => ['a']] + $this->whois())->errors);

        $c = $m->buildChallenge($this->whois(), WhoisModule::DEFAULT_CONFIG);
        $this->assertStringContainsString('P1', $m->intro($c, $m->initialState($c))[0]->body);
        $this->assertStringNotContainsString('P2', $m->intro($c, $m->initialState($c))[0]->body);

        $r = $this->play($m, $c, ['Messi', 'pista', 'manu']);
        $this->assertSame('won', $r->outcome);
        $this->assertSame(2, $r->state['stage']);
        $this->assertSame(60, $m->score($c, $r->state, 'won'));
        $this->assertSame('Adiviná quién #9 🕵️ pista 3/5 ✅'."\nBocho · Usá el bocho.", $m->shareText($c, $r->state, 9, 60));

        $r = $this->play($m, $c, ['Manu Ginobilli']);
        $this->assertTrue($r->detail['fuzzy']);
        $this->assertSame(100, $m->score($c, $r->state, 'won'));
    }

    public function test_whois_loses_after_missing_the_last_clue(): void
    {
        $m = new WhoisModule($this->texts);
        $c = $m->buildChallenge($this->whois(), []);

        $r = $this->play($m, $c, ['pista', 'pista', 'pista', 'pista']);
        $this->assertFalse($r->finished);
        $this->assertFalse($m->handleInput($c, $r->state, 'PISTA')->valid, 'no hay más pistas');

        $r = $m->handleInput($c, $r->state, 'Scola');
        $this->assertSame('lost', $r->outcome);
        $this->assertStringContainsString('Manu Ginóbili', $r->messages[0]->body);
        $this->assertSame('Adiviná quién #2 🕵️ pista 5/5 ❌'."\nBocho · Usá el bocho.", $m->shareText($c, $r->state, 2, 0));
    }

    public function test_emoji_hints_and_share(): void
    {
        $m = new EmojiModule($this->texts);
        $payload = ['emojis' => '🦁👑', 'answer' => 'El rey león', 'aliases' => ['Rey leon'], 'category' => 'Película',
            'hints' => ['Disney', 'Hakuna matata']];
        $this->assertTrue($m->validateContent($payload)->passes());
        $this->assertArrayHasKey('hints', $m->validateContent(['hints' => ['x']] + $payload)->errors);

        $c = $m->buildChallenge($payload, EmojiModule::DEFAULT_CONFIG);
        $r = $this->play($m, $c, ['rey leon']);
        $this->assertSame(100, $m->score($c, $r->state, 'won'));
        $this->assertSame('Emojis #4 🎬 sin pistas ✅'."\nBocho · Usá el bocho.", $m->shareText($c, $r->state, 4, 100));

        $r = $this->play($m, $c, ['Madagascar', 'El rey leon']);
        $this->assertStringContainsString('Hakuna', $m->handleInput($c, $this->play($m, $c, ['pista'])->state, 'pista')->messages[0]->body);
        $this->assertSame(70, $m->score($c, $r->state, 'won'));
        $this->assertSame('Emojis #4 🎬 1 pista ✅'."\nBocho · Usá el bocho.", $m->shareText($c, $r->state, 4, 70));

        $r = $this->play($m, $c, ['a', 'b', 'c']);
        $this->assertSame('lost', $r->outcome);
        $this->assertSame('Emojis #4 🎬 ❌'."\nBocho · Usá el bocho.", $m->shareText($c, $r->state, 4, 0));
    }

    // --- ¿Cuánto sale? --------------------------------------------------------------------------

    public function test_price_parses_amounts(): void
    {
        $this->assertSame(12500.0, PriceModule::parseAmount('12500'));
        $this->assertSame(12500.0, PriceModule::parseAmount('12.500'));
        $this->assertSame(12500.0, PriceModule::parseAmount('$12.500'));
        $this->assertSame(12500.0, PriceModule::parseAmount('12,5k'));
        $this->assertSame(12000.0, PriceModule::parseAmount('12 mil'));
        $this->assertSame(1250000.0, PriceModule::parseAmount('1.250.000'));
        $this->assertSame(12.5, PriceModule::parseAmount('12,5'));
        $this->assertNull(PriceModule::parseAmount('mucho'));
        $this->assertNull(PriceModule::parseAmount('0'));
    }

    private function pricePayload(string $date = '2026-11-25'): array
    {
        $p = fn ($name, $price, $img = null) => ['name' => $name, 'detail' => 'CABA', 'price_ars' => $price,
            'source' => 'Relevamiento', 'source_date' => $date, 'image_url' => $img];

        return ['products' => [$p('Asado', 10000, 'https://example.com/asado.jpg'), $p('Facturas', 8000), $p('Yerba', 5000)]];
    }

    public function test_price_validation_warns_on_old_prices(): void
    {
        $m = new PriceModule($this->texts);
        $ok = $m->validateContent($this->pricePayload());
        $this->assertTrue($ok->passes());
        $this->assertSame([], $ok->warnings);

        $old = $m->validateContent($this->pricePayload('2026-09-01'));
        $this->assertTrue($old->passes());
        $this->assertArrayHasKey('products.0.source_date', $old->warnings);

        $bad = $this->pricePayload();
        unset($bad['products'][1]['source']);
        $this->assertArrayHasKey('products.1.source', $m->validateContent($bad)->errors);
    }

    public function test_price_round_scores_and_share(): void
    {
        $m = new PriceModule($this->texts);
        $c = $m->buildChallenge($this->pricePayload(), []);

        $intro = $m->intro($c, $m->initialState($c));
        $this->assertSame('image', $intro[0]->type);
        $this->assertStringContainsString('Asado', $intro[0]->body);

        $this->assertFalse($m->handleInput($c, $m->initialState($c), 'ni idea')->valid);

        // 10.000 exacto (100), 8.800 = 10 % (80), 7.000 = 40 % (20).
        $r = $this->play($m, $c, ['$10.000', '8800']);
        $this->assertFalse($r->finished);
        $this->assertStringContainsString('Yerba', $r->messages[1]->body);

        $r = $m->handleInput($c, $r->state, '7k');
        $this->assertSame('won', $r->outcome);
        $this->assertSame(67, $m->score($c, $r->state, 'won'));
        $this->assertSame('¿Cuánto sale? #7 💸 67 pts 🎯🟩🟥'."\nBocho · Usá el bocho.", $m->shareText($c, $r->state, 7, 67));

        $r = $this->play($m, $c, ['20000', '1', '1']);
        $this->assertSame('lost', $r->outcome);
    }

    // --- Conexiones -----------------------------------------------------------------------------

    private function connectionsPayload(): array
    {
        return ['groups' => [
            ['name' => 'Equipos', 'words' => ['Boca', 'River', 'Racing', 'Huracán'], 'level' => 1],
            ['name' => 'Cortes', 'words' => ['Vacío', 'Entraña', 'Matambre', 'Lomo'], 'level' => 2],
            ['name' => 'Cuerpo', 'words' => ['Codo', 'Rodilla', 'Hombro', 'Espalda'], 'level' => 3],
        ], 'trap_note' => 'Lomo'];
    }

    /** Números mostrados de las palabras de un grupo. */
    private function numbers(array $challenge, int $group): array
    {
        $out = [];
        foreach ($challenge['words'] as $i => $w) {
            if ($w['group'] === $group) {
                $out[] = $i + 1;
            }
        }

        return $out;
    }

    public function test_connections_validation(): void
    {
        $m = new ConnectionsModule($this->texts);
        $this->assertTrue($m->validateContent($this->connectionsPayload())->passes());

        $p = $this->connectionsPayload();
        $p['groups'][2]['words'][0] = 'boca';
        $this->assertArrayHasKey('words', $m->validateContent($p)->errors);

        $p = $this->connectionsPayload();
        $p['groups'][0]['words'][0] = 'Gimnasia y Esgrima';
        $this->assertArrayHasKey('groups.0.words', $m->validateContent($p)->errors);

        $p = $this->connectionsPayload();
        unset($p['trap_note']);
        $this->assertArrayHasKey('trap_note', $m->validateContent($p)->warnings);
    }

    public function test_connections_almost_repeat_and_autocomplete(): void
    {
        $m = new ConnectionsModule($this->texts);
        $c = $m->buildChallenge($this->connectionsPayload(), []);
        $state = $m->initialState($c);

        $this->assertFalse($m->handleInput($c, $state, '1 2 3')->valid);
        $this->assertFalse($m->handleInput($c, $state, '1 1 2 3')->valid);

        $almost = [...array_slice($this->numbers($c, 0), 0, 3), $this->numbers($c, 1)[0]];
        $r = $m->handleInput($c, $state, implode(',', $almost));
        $this->assertStringContainsString('Casi: 3 de 4', $r->messages[0]->body);
        $this->assertSame(1, $r->state['errors']);

        $repeat = $m->handleInput($c, $r->state, implode(' ', array_reverse($almost)));
        $this->assertFalse($repeat->valid);
        $state = $r->state;

        $r = $m->handleInput($c, $state, implode('-', $this->numbers($c, 1)));
        $this->assertStringContainsString('Cortes', $r->messages[0]->body);
        $this->assertFalse($r->finished);

        // Una palabra ya resuelta no se puede volver a usar.
        $this->assertFalse($m->handleInput($c, $r->state, implode(' ', $this->numbers($c, 1)))->valid);

        $r = $m->handleInput($c, $r->state, implode(' ', $this->numbers($c, 2)));
        $this->assertSame('won', $r->outcome);
        $this->assertSame([1, 2, 0], $r->state['solved']);
        $this->assertSame(75, $m->score($c, $r->state, 'won'));

        $share = $m->shareText($c, $r->state, 8, 75);
        $this->assertSame("Conexiones #8 🧩\n🟨🟨🟨🟩\n🟩🟩🟩🟩\n🟪🟪🟪🟪"."\nBocho · Usá el bocho.", $share);
    }

    public function test_connections_loses_on_fourth_error(): void
    {
        $m = new ConnectionsModule($this->texts);
        $c = $m->buildChallenge($this->connectionsPayload(), []);
        [$a, $b, $d] = [$this->numbers($c, 0), $this->numbers($c, 1), $this->numbers($c, 2)];

        $r = $this->play($m, $c, [
            "$a[0] $a[1] $b[0] $b[1]",
            "$a[0] $a[2] $b[0] $b[2]",
            "$a[0] $a[3] $b[0] $b[3]",
            "$a[0] $a[1] $d[0] $d[1]",
        ]);
        $this->assertSame('lost', $r->outcome);
        $this->assertStringContainsString('Cuerpo', $r->messages[0]->body);
        $this->assertSame(0, $m->score($c, $r->state, 'lost'));
    }
}

<?php

namespace Tests\Feature;

use App\Games\GameRegistry;
use App\Models\ContentItem;
use App\Models\GameType;

/** La migración que carga contenido para las reglas nuevas: todo válido, sin duplicar y reversible. */
class MasBochoContentTest extends BotTestCase
{
    private function migration(): object
    {
        return require database_path('migrations/2026_12_12_000002_cargar_contenido_mas_bocho.php');
    }

    private function approved(string $code): int
    {
        return ContentItem::where('game_type_id', GameType::where('code', $code)->value('id'))->where('status', 'approved')->count();
    }

    public function test_every_item_is_valid_for_its_module(): void
    {
        $registry = app(GameRegistry::class);

        foreach ($this->migration()::CONTENT as $code => $items) {
            foreach ($items as $i => $item) {
                $validation = $registry->get($code)->validateContent($item['payload']);
                $this->assertTrue($validation->passes(), "$code #$i: ".json_encode($validation->errors, JSON_UNESCAPED_UNICODE));
                $this->assertSame([], $validation->warnings, "$code #$i sin advertencias");
            }
        }
    }

    public function test_up_loads_approved_content_once_and_down_removes_it(): void
    {
        $before = ['connections' => $this->approved('connections'), 'code' => $this->approved('code'), 'order' => $this->approved('order')];

        $migration = $this->migration();
        $migration->up();
        $migration->up(); // no duplica

        foreach (['connections', 'code', 'order'] as $code) {
            $this->assertSame($before[$code] + 4, $this->approved($code), $code);
        }
        $this->assertSame(2, ContentItem::whereIn('tags', ['geografía,música,comida', 'fútbol,autos,gentilicios'])
            ->where('difficulty', 3)->count(), 'los dos Conexiones difíciles, para los domingos');

        $migration->down();
        foreach (['connections', 'code', 'order'] as $code) {
            $this->assertSame($before[$code], $this->approved($code), $code);
        }
    }

    public function test_hard_ordering_content_is_valid_in_the_given_order_and_reversible(): void
    {
        $migration = require database_path('migrations/2026_12_14_000010_ordena_dificiles.php');
        $before = $this->approved('order');
        $module = app(GameRegistry::class)->get('order');

        foreach ($migration::CONTENT['order'] as $item) {
            $this->assertTrue($module->validateContent($item['payload'])->passes());
            $challenge = $module->buildChallenge($item['payload'], []);
            $this->assertSame(array_column($item['payload']['items'], 'label'),
                array_map(fn ($n) => $challenge['items'][$n - 1]['label'], $challenge['correct']));
        }

        $migration->up();
        $migration->up(); // no duplica
        $this->assertSame($before + 4, $this->approved('order'));
        $migration->down();
        $this->assertSame($before, $this->approved('order'));
    }
}

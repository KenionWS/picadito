<?php

use App\Games\ContentFingerprint;
use App\Games\GameRegistry;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Contenido listo para las reglas nuevas, cargado como approved, para que no falte nada después de
 * archivar los Conexiones de 3 grupos:
 * - Conexiones: 4 tableros de 4 grupos con al menos 2 trampas cada uno.
 * - Código oculto: 4 códigos con dígitos repetidos.
 * - Ordená: 4 consignas con criterios menos obvios (letras de la capital, densidad, altura, años de vida).
 *
 * Cada ítem se valida con el módulo del juego antes de cargarlo. Si ya existe (misma huella), no se duplica.
 * Si la base todavía no tiene los juegos (instalación nueva antes de los seeders), no hace nada.
 */
return new class extends Migration
{
    public const CONTENT = [
        'connections' => [
            ['difficulty' => 3, 'tags' => 'geografía,música,comida', 'payload' => [
                'groups' => [
                    ['name' => 'Provincias argentinas', 'words' => ['Salta', 'Chaco', 'Jujuy', 'Misiones'], 'level' => 1],
                    ['name' => 'Bailes', 'words' => ['Tango', 'Salsa', 'Zamba', 'Cueca'], 'level' => 2],
                    ['name' => 'Salsas', 'words' => ['Chimichurri', 'Criolla', 'Golf', 'Pesto'], 'level' => 3],
                    ['name' => 'Empiezan con una nota musical', 'words' => ['Dominó', 'Solapa', 'Remera', 'Lapicera'], 'level' => 4],
                ],
                'trap_note' => 'Misiones empieza con "Mi", pero va con las provincias. Salsa parece de las salsas, pero acá es un baile.',
            ]],
            ['difficulty' => 3, 'tags' => 'fútbol,autos,gentilicios', 'payload' => [
                'groups' => [
                    ['name' => 'Cosas de la escuela', 'words' => ['Tiza', 'Pizarrón', 'Recreo', 'Guardapolvo'], 'level' => 1],
                    ['name' => 'Partes de un auto', 'words' => ['Volante', 'Capó', 'Baúl', 'Embrague'], 'level' => 2],
                    ['name' => 'Jugadas de fútbol', 'words' => ['Caño', 'Rabona', 'Chilena', 'Gambeta'], 'level' => 3],
                    ['name' => 'Gentilicios femeninos', 'words' => ['Peruana', 'Uruguaya', 'Paraguaya', 'Boliviana'], 'level' => 4],
                ],
                'trap_note' => 'Chilena parece un gentilicio, pero va con las jugadas. Volante parece del fútbol (es un puesto), pero va con el auto.',
            ]],
            ['difficulty' => 2, 'tags' => 'colores,ciencia', 'payload' => [
                'groups' => [
                    ['name' => 'Colores', 'words' => ['Rojo', 'Celeste', 'Violeta', 'Naranja'], 'level' => 1],
                    ['name' => 'Frutas', 'words' => ['Pera', 'Durazno', 'Ciruela', 'Mandarina'], 'level' => 2],
                    ['name' => 'Planetas', 'words' => ['Marte', 'Venus', 'Saturno', 'Mercurio'], 'level' => 3],
                    ['name' => 'Metales', 'words' => ['Oro', 'Plata', 'Cobre', 'Hierro'], 'level' => 4],
                ],
                'trap_note' => 'Naranja parece una fruta, pero va con los colores. Mercurio parece un metal, pero va con los planetas.',
            ]],
            ['difficulty' => 2, 'tags' => 'animales,palabras', 'payload' => [
                'groups' => [
                    ['name' => 'Animales de granja', 'words' => ['Vaca', 'Oveja', 'Cerdo', 'Gallina'], 'level' => 1],
                    ['name' => 'Signos del zodíaco', 'words' => ['Leo', 'Libra', 'Virgo', 'Piscis'], 'level' => 2],
                    ['name' => 'Monedas', 'words' => ['Peso', 'Euro', 'Dólar', 'Real'], 'level' => 3],
                    ['name' => 'Se leen igual al revés', 'words' => ['Oso', 'Ojo', 'Radar', 'Somos'], 'level' => 4],
                ],
                'trap_note' => 'Libra parece una moneda, pero va con los signos. Oso parece un animal, pero va con los palíndromos.',
            ]],
        ],
        'code' => [
            ['difficulty' => 2, 'tags' => 'repetidos', 'payload' => ['secret' => '3381']],
            ['difficulty' => 2, 'tags' => 'repetidos', 'payload' => ['secret' => '7007']],
            ['difficulty' => 2, 'tags' => 'repetidos', 'payload' => ['secret' => '2252']],
            ['difficulty' => 2, 'tags' => 'repetidos', 'payload' => ['secret' => '6100']],
        ],
        'order' => [
            ['difficulty' => 1, 'tags' => 'geografía', 'payload' => [
                'instruction' => 'Ordená estos países por la cantidad de letras de su capital, de menos a más',
                'direction' => 'asc',
                'items' => [
                    ['label' => 'Perú', 'value' => 4, 'value_display' => 'Lima (4)'],
                    ['label' => 'Japón', 'value' => 5, 'value_display' => 'Tokio (5)'],
                    ['label' => 'Irlanda', 'value' => 6, 'value_display' => 'Dublín (6)'],
                    ['label' => 'Chile', 'value' => 8, 'value_display' => 'Santiago (8)'],
                    ['label' => 'Uruguay', 'value' => 10, 'value_display' => 'Montevideo (10)'],
                ],
            ]],
            ['difficulty' => 2, 'tags' => 'geografía', 'payload' => [
                'instruction' => 'Ordená estos países por densidad de población (habitantes por km²), de menor a mayor',
                'direction' => 'asc',
                'items' => [
                    ['label' => 'Australia', 'value' => 3.4, 'value_display' => '≈ 3 por km²'],
                    ['label' => 'Argentina', 'value' => 17, 'value_display' => '≈ 17 por km²'],
                    ['label' => 'Brasil', 'value' => 25, 'value_display' => '≈ 25 por km²'],
                    ['label' => 'México', 'value' => 66, 'value_display' => '≈ 66 por km²'],
                    ['label' => 'Japón', 'value' => 330, 'value_display' => '≈ 330 por km²'],
                ],
            ]],
            ['difficulty' => 1, 'tags' => 'monumentos', 'payload' => [
                'instruction' => 'Ordená estas construcciones por su altura, de la más baja a la más alta',
                'direction' => 'asc',
                'items' => [
                    ['label' => 'Torre de Pisa', 'value' => 56, 'value_display' => '≈ 56 m'],
                    ['label' => 'Obelisco de Buenos Aires', 'value' => 67.5, 'value_display' => '67,5 m'],
                    ['label' => 'Estatua de la Libertad (con pedestal)', 'value' => 93, 'value_display' => '93 m'],
                    ['label' => 'Torre Eiffel', 'value' => 330, 'value_display' => '330 m'],
                    ['label' => 'Burj Khalifa', 'value' => 828, 'value_display' => '828 m'],
                ],
            ]],
            ['difficulty' => 2, 'tags' => 'animales', 'payload' => [
                'instruction' => 'Ordená estos animales por cuánto viven en promedio, de menos a más',
                'direction' => 'asc',
                'items' => [
                    ['label' => 'Mosca común', 'value' => 0.08, 'value_display' => '≈ 1 mes'],
                    ['label' => 'Perro', 'value' => 12, 'value_display' => '≈ 12 años'],
                    ['label' => 'Caballo', 'value' => 28, 'value_display' => '≈ 28 años'],
                    ['label' => 'Elefante africano', 'value' => 65, 'value_display' => '≈ 65 años'],
                    ['label' => 'Tortuga gigante de Galápagos', 'value' => 100, 'value_display' => 'más de 100 años'],
                ],
            ]],
        ],
    ];

    public function up(): void
    {
        $registry = app(GameRegistry::class);
        $fingerprints = app(ContentFingerprint::class);
        $now = now();
        $loaded = [];

        DB::transaction(function () use ($registry, $fingerprints, $now, &$loaded) {
            foreach (self::CONTENT as $code => $items) {
                $gameId = DB::table('game_types')->where('code', $code)->value('id');
                if (! $gameId || ! $registry->has($code)) {
                    continue;
                }

                foreach ($items as $i => $item) {
                    $validation = $registry->get($code)->validateContent($item['payload']);
                    if (! $validation->passes()) {
                        Log::warning("Contenido inválido en la migración ($code #$i)", $validation->errors);

                        continue;
                    }

                    $fingerprint = $fingerprints->for($code, $item['payload']);
                    if (DB::table('content_items')->where('game_type_id', $gameId)->where('fingerprint', $fingerprint)->exists()) {
                        continue;
                    }

                    DB::table('content_items')->insert([
                        'game_type_id' => $gameId,
                        'payload' => json_encode($item['payload'], JSON_UNESCAPED_UNICODE),
                        'difficulty' => $item['difficulty'],
                        'tags' => $item['tags'],
                        'status' => 'approved',
                        'fingerprint' => $fingerprint,
                        'created_by_admin_id' => null,
                        // Un segundo de diferencia para que el publicador los tome en este orden.
                        'created_at' => $now->copy()->addSeconds(count($loaded)),
                    ]);
                    $loaded[] = $code;
                }
            }
        });

        if ($loaded) {
            Log::info('Contenido de "más bocho" cargado', array_count_values($loaded));
        }
    }

    public function down(): void
    {
        $fingerprints = app(ContentFingerprint::class);

        foreach (self::CONTENT as $code => $items) {
            $gameId = DB::table('game_types')->where('code', $code)->value('id');
            if (! $gameId) {
                continue;
            }
            $prints = array_map(fn ($item) => $fingerprints->for($code, $item['payload']), $items);

            // Solo se borra lo que todavía no salió; lo usado queda referenciado por sus desafíos.
            DB::table('content_items')->where('game_type_id', $gameId)->whereIn('fingerprint', $prints)
                ->whereIn('status', ['draft', 'approved'])->delete();
        }
    }
};

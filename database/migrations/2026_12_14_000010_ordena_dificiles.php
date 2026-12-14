<?php

use App\Games\ContentFingerprint;
use App\Games\GameRegistry;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Cuatro consignas difíciles para Ordená, cargadas como approved: series, películas, redes sociales e historia.
 * El valor para ordenar es la fecha (AAAAMMDD) o el año.
 *
 * Cada ítem se valida con el módulo del juego antes de cargarlo. Si ya existe (misma huella), no se duplica.
 * Si la base todavía no tiene los juegos (instalación nueva antes de los seeders), no hace nada.
 */
return new class extends Migration
{
    public const CONTENT = [
        'order' => [
            ['difficulty' => 3, 'tags' => 'series', 'payload' => [
                'instruction' => 'Ordená estas series por el estreno de su primer episodio, de la más vieja a la más nueva',
                'direction' => 'asc',
                'items' => [
                    ['label' => 'Seinfeld', 'value' => 19890705, 'value_display' => '05/07/1989'],
                    ['label' => 'Los Simpson (la serie, no los cortos)', 'value' => 19891217, 'value_display' => '17/12/1989'],
                    ['label' => 'Friends', 'value' => 19940922, 'value_display' => '22/09/1994'],
                    ['label' => 'Lost', 'value' => 20040922, 'value_display' => '22/09/2004'],
                    ['label' => 'The Office (la de Estados Unidos)', 'value' => 20050324, 'value_display' => '24/03/2005'],
                ],
            ]],
            ['difficulty' => 3, 'tags' => 'cine', 'payload' => [
                'instruction' => 'Ordená estas películas por su estreno en los cines de Estados Unidos, de la más vieja a la más nueva',
                'direction' => 'asc',
                'items' => [
                    ['label' => 'Jurassic Park', 'value' => 19930611, 'value_display' => '11/06/1993'],
                    ['label' => 'El Rey León (la animada)', 'value' => 19940615, 'value_display' => '15/06/1994'],
                    ['label' => 'Forrest Gump', 'value' => 19940706, 'value_display' => '06/07/1994'],
                    ['label' => 'Titanic', 'value' => 19971219, 'value_display' => '19/12/1997'],
                    ['label' => 'Matrix', 'value' => 19990331, 'value_display' => '31/03/1999'],
                ],
            ]],
            ['difficulty' => 3, 'tags' => 'tecnología', 'payload' => [
                'instruction' => 'Ordená estas plataformas por el año en que se lanzaron, de la más vieja a la más nueva',
                'direction' => 'asc',
                'items' => [
                    ['label' => 'Facebook', 'value' => 2004, 'value_display' => '2004'],
                    ['label' => 'YouTube', 'value' => 2005, 'value_display' => '2005'],
                    ['label' => 'Twitter', 'value' => 2006, 'value_display' => '2006'],
                    ['label' => 'WhatsApp', 'value' => 2009, 'value_display' => '2009'],
                    ['label' => 'Instagram', 'value' => 2010, 'value_display' => '2010'],
                ],
            ]],
            ['difficulty' => 3, 'tags' => 'historia', 'payload' => [
                'instruction' => 'Ordená estos acontecimientos del más viejo al más nuevo',
                'direction' => 'asc',
                'items' => [
                    ['label' => 'Inauguración de Disneyland', 'value' => 19550717, 'value_display' => '17/07/1955'],
                    ['label' => 'Llegada del hombre a la Luna', 'value' => 19690720, 'value_display' => '20/07/1969'],
                    ['label' => 'Accidente de Chernóbil', 'value' => 19860426, 'value_display' => '26/04/1986'],
                    ['label' => 'Caída del Muro de Berlín', 'value' => 19891109, 'value_display' => '09/11/1989'],
                    ['label' => 'Disolución de la URSS', 'value' => 19911226, 'value_display' => '26/12/1991'],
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
            Log::info('Consignas difíciles de Ordená cargadas', array_count_values($loaded));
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

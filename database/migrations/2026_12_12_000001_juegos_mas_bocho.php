<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * "Más bocho": reglas nuevas de Código oculto y Conexiones, y curva de dificultad semanal.
 * - game_types: config y rules_text nuevos de code (6 intentos, repetidos, 15 puntos por intento) y
 *   connections (4 grupos).
 * - bot_texts: los textos de Código oculto y Conexiones que siguen siendo los originales pasan a los nuevos.
 * - settings: difficulty_by_weekday con la curva por defecto (no pisa uno ya cargado).
 * - content_items de Conexiones con 3 grupos que todavía no salieron (draft, approved, scheduled) pasan a
 *   archived, y se sueltan de los días del calendario a los que estaban asignados. Los desafíos ya
 *   publicados no se tocan: su snapshot conserva las reglas con las que se jugaron.
 */
return new class extends Migration
{
    private const GAMES = [
        'code' => [
            'rules_text' => "Descubrí el código de 4 dígitos en 6 intentos. Los dígitos se pueden repetir.\n🟢 lugar correcto · 🟡 está en otro lugar · ⚫ no está (cada dígito del código cuenta una sola vez).",
            'config' => ['digits' => 4, 'max_attempts' => 6, 'allow_repeats' => true, 'points_step' => 15],
        ],
        'connections' => [
            'rules_text' => "Armá 4 grupos de 4 palabras que tengan algo en común. Ojo con las trampas. Podés errar 3 veces.\nMandá los 4 números, por ejemplo *1 3 8 14*.",
            'config' => ['groups' => 4, 'max_errors' => 3, 'points_per_error' => 25],
        ],
    ];

    private const OLD_GAMES = [
        'code' => [
            'rules_text' => "Descubrí el código de 4 dígitos sin repetir en 8 intentos.\n🟢 lugar correcto · 🟡 está en otro lugar · ⚫ no está.",
            'config' => ['digits' => 4, 'attempts' => 8, 'points_per_attempt' => 10],
        ],
        'connections' => [
            'rules_text' => "Armá 3 grupos de 4 palabras que tengan algo en común. Podés errar 3 veces.\nMandá los 4 números, por ejemplo *1 3 8 10*.",
            'config' => ['groups' => 3, 'max_errors' => 3, 'points_per_error' => 25],
        ],
    ];

    /** clave => [texto original, texto nuevo] */
    private const TEXTS = [
        'code.status' => ['🔢 Intentos: {used}/{max}. Mandá 4 dígitos distintos.', '🔢 Intentos: {used}/{max}. Mandá 4 dígitos (se pueden repetir).'],
        'code.invalid' => ['Mandá *4 dígitos distintos*, por ejemplo *1234*.', 'Mandá *4 dígitos* del 0 al 9, por ejemplo *1123*.'],
        'connections.won' => ['🎉 ¡Armaste los 3 grupos!', '🎉 ¡Armaste los {groups} grupos!'],
    ];

    private const DIFFICULTY_BY_WEEKDAY = ['1' => 1, '2' => 1, '3' => 2, '4' => 2, '5' => 2, '6' => 3, '7' => 3];

    public function up(): void
    {
        DB::transaction(function () {
            foreach (self::GAMES as $code => $values) {
                DB::table('game_types')->where('code', $code)->update([
                    'rules_text' => $values['rules_text'],
                    'config' => json_encode($values['config'], JSON_UNESCAPED_UNICODE),
                ]);
            }

            foreach (self::TEXTS as $key => [$old, $new]) {
                DB::table('bot_texts')->where('key', $key)->where('text', $old)->update(['text' => $new, 'updated_at' => now()]);
            }

            if (DB::table('settings')->exists() && ! DB::table('settings')->where('key', 'difficulty_by_weekday')->exists()) {
                DB::table('settings')->insert(['key' => 'difficulty_by_weekday', 'value' => json_encode(self::DIFFICULTY_BY_WEEKDAY)]);
            }

            $this->archiveThreeGroupConnections();
        });
    }

    public function down(): void
    {
        DB::transaction(function () {
            foreach (self::OLD_GAMES as $code => $values) {
                DB::table('game_types')->where('code', $code)->update([
                    'rules_text' => $values['rules_text'],
                    'config' => json_encode($values['config'], JSON_UNESCAPED_UNICODE),
                ]);
            }
            foreach (self::TEXTS as $key => [$old, $new]) {
                DB::table('bot_texts')->where('key', $key)->where('text', $new)->update(['text' => $old, 'updated_at' => now()]);
            }
            DB::table('settings')->where('key', 'difficulty_by_weekday')->delete();
            // El contenido archivado no vuelve solo: con las reglas de 4 grupos no sería válido.
        });
    }

    private function archiveThreeGroupConnections(): void
    {
        $gameId = DB::table('game_types')->where('code', 'connections')->value('id');
        if (! $gameId) {
            return;
        }

        $ids = DB::table('content_items')->where('game_type_id', $gameId)
            ->whereIn('status', ['draft', 'approved', 'scheduled'])->get(['id', 'payload'])
            ->filter(fn ($row) => count(json_decode($row->payload, true)['groups'] ?? []) !== 4)
            ->pluck('id')->all();

        if ($ids === []) {
            return;
        }

        DB::table('content_items')->whereIn('id', $ids)->update(['status' => 'archived']);

        // Días del calendario que los tenían asignados: quedan en automático (o con la alerta de día sin contenido).
        DB::table('schedule_overrides')->whereIn('content_item_id', $ids)->update(['content_item_id' => null]);

        // Desafíos futuros todavía no publicados (status scheduled) armados con ese contenido.
        DB::table('daily_challenges')->where('status', 'scheduled')->whereIn('content_item_id', $ids)
            ->whereNotExists(fn ($q) => $q->from('plays')->whereColumn('plays.daily_challenge_id', 'daily_challenges.id'))
            ->delete();

        Log::info('Conexiones de 3 grupos archivadas por el cambio a 4 grupos', ['count' => count($ids), 'ids' => $ids]);
    }
};

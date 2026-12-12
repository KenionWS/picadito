<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Conexiones explicado más claro, y con la opción de mandar varios grupos juntos.
 * Solo cambia los textos que siguen iguales al original. Las reglas se congelan al publicar, así que también se
 * corrigen en el desafío de Conexiones que esté en juego (palabras, orden y puntajes no se tocan).
 */
return new class extends Migration
{
    private const OLD_RULES = "Armá 4 grupos de 4 palabras que tengan algo en común. Ojo con las trampas. Podés errar 3 veces.\nMandá los 4 números, por ejemplo *1 3 8 14*.";

    private const NEW_RULES = "Hay 16 palabras mezcladas: son *4 grupos de 4* que tienen algo en común. Por ejemplo: lunes, martes, jueves y sábado son días de la semana.\n\nEncontrá un grupo y mandame los números de sus 4 palabras, así: *1 3 8 14*\n¿Ya tenés varios? Mandalos juntos, un grupo por renglón, así:\n*5 9 10 14*\n*4 8 11 12*\n*1 2 3 13*\n\n⚠️ Hay palabras que parecen de un grupo y son de otro. Podés errar 3 veces; a la cuarta, perdés.";

    /** clave => [texto original, texto nuevo] */
    private const TEXTS = [
        'connections.lives' => [
            '❤️ Errores restantes: {lives}. Mandá 4 números, por ejemplo *1 3 8 10*.',
            "❤️ Errores restantes: {lives}\n👉 Mandá los 4 números de un grupo, o varios grupos, uno por renglón.",
        ],
        'connections.invalid' => [
            'Mandá *4 números distintos* de las palabras que quedan, separados por espacio, coma o guion.',
            "Así no lo puedo leer (no cuenta como error). Cada grupo son *4 números distintos* de las palabras que quedan, por ejemplo: *{example}*\nSi mandás varios grupos, poné uno por renglón y no repitas números.",
        ],
    ];

    public function up(): void
    {
        $this->rules(self::OLD_RULES, self::NEW_RULES);
        foreach (self::TEXTS as $key => [$old, $new]) {
            $this->text($key, $old, $new);
        }
    }

    public function down(): void
    {
        $this->rules(self::NEW_RULES, self::OLD_RULES);
        foreach (self::TEXTS as $key => [$old, $new]) {
            $this->text($key, $new, $old);
        }
    }

    private function text(string $key, string $from, string $to): void
    {
        DB::table('bot_texts')->where('key', $key)->where('text', $from)->update(['text' => $to, 'updated_at' => now()]);
    }

    private function rules(string $from, string $to): void
    {
        DB::table('game_types')->where('code', 'connections')->where('rules_text', $from)->update(['rules_text' => $to]);

        $gameId = DB::table('game_types')->where('code', 'connections')->value('id');
        foreach (DB::table('daily_challenges')->where('game_type_id', $gameId)->whereIn('status', ['scheduled', 'live'])->get(['id', 'snapshot']) as $row) {
            $snapshot = json_decode($row->snapshot, true);
            if (($snapshot['rules_text'] ?? null) === $from) {
                $snapshot['rules_text'] = $to;
                DB::table('daily_challenges')->where('id', $row->id)->update(['snapshot' => json_encode($snapshot, JSON_UNESCAPED_UNICODE)]);
            }
        }
    }
};

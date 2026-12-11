<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * "Cómo funciona" nuevo (con una línea por juego, {games}) y el link de compartir con invitación.
 * Solo se cambian los textos que siguen iguales al original: los editados desde el admin se respetan.
 */
return new class extends Migration
{
    private const OLD = [
        'how_it_works' => "Así funciona:\n\n1️⃣ Cada día a las {release_hour} sale un juego nuevo.\n2️⃣ Lo jugás una vez, acá mismo.\n3️⃣ Sumás de 0 a 100 puntos y entrás al ranking del día y de la semana.\n4️⃣ Si jugás todos los días armás tu racha 🔥\n\n{schedule}",
        'share_link' => '{link}',
    ];

    private const NEW = [
        'how_it_works' => "Así funciona Bocho 🧠\n\n1️⃣ Todos los días a las {release_hour} sale un juego distinto. Lo jugás acá mismo, mandando mensajes.\n2️⃣ Tenés una sola partida por día: pensala bien.\n3️⃣ Sumás de 0 a 100 puntos y entrás al ranking del día y de la semana.\n4️⃣ Si jugás todos los días armás tu racha 🔥\n\n*Los juegos de la semana:*\n{games}\n\nCada juego te explica sus reglas al arrancar, y cuando quieras podés mandar *REGLAS*.",
        'share_link' => 'Jugá vos también 👉 {link}',
    ];

    public function up(): void
    {
        $this->swap(self::OLD, self::NEW);
    }

    public function down(): void
    {
        $this->swap(self::NEW, self::OLD);
    }

    private function swap(array $from, array $to): void
    {
        foreach ($from as $key => $text) {
            DB::table('bot_texts')->where('key', $key)->where('text', $text)->update(['text' => $to[$key], 'updated_at' => now()]);
        }
    }
};

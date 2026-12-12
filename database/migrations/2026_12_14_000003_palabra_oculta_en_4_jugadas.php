<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Palabra oculta en 4 jugadas (antes era una letra por mensaje) y cierre de partida con el ranking incluido.
 * Los desafíos ya publicados no se tocan: se terminan de jugar con las reglas de su snapshot.
 * De los textos se cambian los que siguen iguales al original y se borran los que el juego ya no usa.
 */
return new class extends Migration
{
    private const OLD_RULES = "Adiviná la palabra letra por letra: tenés 6 errores y arriesgarla mal cuenta 2.\nMandá una letra o la palabra completa. *PISTA* te da una ayuda (cuesta 1 error).";

    private const NEW_RULES = "Descubrí la palabra en *4 jugadas*. Cada mensaje tuyo es una jugada.\n\n1️⃣ En la primera, mandame *5 letras juntas*, las que quieras. Por ejemplo: *A E O R S*. Te muestro dónde van las que están.\n\n2️⃣ En las siguientes elegís una de estas:\n• *Arriesgar la palabra*. Si le errás, −20 puntos.\n• *Pedir más letras*, separadas por espacios. Por ejemplo: *M T*. Cada una, −10.\n• *PISTA*: una ayuda, −10.\n\n⚠️ La cuarta jugada es solo para arriesgar. Arrancás con 100 puntos.";

    private const OLD_CONFIG = ['max_errors' => 6, 'points_per_error' => 10, 'min_win_score' => 40, 'word_miss_errors' => 2, 'hint_cost' => 1];

    private const NEW_CONFIG = ['max_moves' => 4, 'first_letters' => 5, 'points_per_letter' => 10, 'points_hint' => 10, 'points_word_miss' => 20, 'min_win_score' => 10];

    /** clave => [texto original, texto nuevo] */
    private const TEXTS = [
        'game_tagline.hangman' => ['adiviná la palabra letra por letra', 'pedí letras y descubrí la palabra en 4 jugadas'],
        'after_game' => ['Compartí el resultado en tu grupo y desafiá a tus amigos 👆', 'Reenviá el mensaje de abajo a tu grupo y desafiá a tus amigos 👇'],
    ];

    private const UNUSED = ['hangman.board', 'hangman.invalid', 'hangman.repeated', 'hangman.hit', 'hangman.miss', 'hangman.word_miss', 'hangman.hint', 'hangman.hint_no_lives', 'hangman.share'];

    public function up(): void
    {
        $this->game(self::NEW_RULES, self::NEW_CONFIG);
        foreach (self::TEXTS as $key => [$old, $new]) {
            $this->text($key, $old, $new);
        }
        DB::table('bot_texts')->whereIn('key', self::UNUSED)->delete();
    }

    /** Los textos borrados no hacen falta: si una clave no está en la tabla, el bot usa la de config/bot_texts.php. */
    public function down(): void
    {
        $this->game(self::OLD_RULES, self::OLD_CONFIG);
        foreach (self::TEXTS as $key => [$old, $new]) {
            $this->text($key, $new, $old);
        }
    }

    private function game(string $rules, array $config): void
    {
        DB::table('game_types')->where('code', 'hangman')
            ->update(['rules_text' => $rules, 'config' => json_encode($config, JSON_UNESCAPED_UNICODE)]);
    }

    private function text(string $key, string $from, string $to): void
    {
        DB::table('bot_texts')->where('key', $key)->where('text', $from)->update(['text' => $to, 'updated_at' => now()]);
    }
};

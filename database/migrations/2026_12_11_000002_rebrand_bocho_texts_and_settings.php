<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Rebrand Picadito → Bocho sobre los datos que ya están en la base.
 * - bot_texts: "Picadito" → "Bocho", sin emojis de fútbol, bienvenida nueva, "Usá el bocho." en el resumen,
 *   link de compartir sin prefijo y la clave nueva share_brand.
 *   Un texto que todavía es el original de Picadito se reemplaza entero por el nuevo; uno editado desde el
 *   admin conserva lo editado y solo recibe los reemplazos puntuales.
 * - settings: maintenance_text y alias_blacklist; los defaults de stickers los agrega el SettingSeeder.
 */
return new class extends Migration
{
    private const OLD = [
        'welcome' => "¡Hola! 👋 Esto es *Picadito*: un juego distinto cada día, por WhatsApp.\n\n🗓️ Todos juegan el mismo desafío y se comparan los puntajes.\n🎯 Una partida por día.\n\nAl seguir aceptás los términos: {terms_url}",
        'share_link' => '¿Te animás? 👉 {link}',
    ];

    private const NEW = [
        'welcome' => "¡Hola! Soy *Bocho* 🧠 Todos los días te traigo un juego distinto para que le des un ratito al bocho. Sin IA: acá pensás vos. Una partida por día, y el ranking es con todos.\n\nAl seguir aceptás los términos: {terms_url}",
        'share_link' => '{link}',
    ];

    private const SWAPS = ['Picadito' => 'Bocho', 'picadito' => 'bocho', 'PICADITO' => 'BOCHO', '🏆' => '🥇', '🏟️' => '👥', '🏟' => '👥', '⚽' => '', '🥅' => ''];

    private const FOOTER = "\n\nUsá el bocho.";

    private const UNSUBSCRIBE = "\n\nPara no recibir más este resumen";

    public function up(): void
    {
        DB::transaction(function () {
            foreach (DB::table('bot_texts')->get(['key', 'text']) as $row) {
                $text = $row->text;

                if (isset(self::OLD[$row->key]) && $text === self::OLD[$row->key]) {
                    $text = self::NEW[$row->key];
                }
                $text = strtr($text, self::SWAPS);

                if ($row->key === 'results_summary' && ! str_contains($text, 'Usá el bocho.')) {
                    $text = str_contains($text, self::UNSUBSCRIBE)
                        ? str_replace(self::UNSUBSCRIBE, self::FOOTER.self::UNSUBSCRIBE, $text)
                        : $text.self::FOOTER;
                }

                if ($text !== $row->text) {
                    DB::table('bot_texts')->where('key', $row->key)->update(['text' => $text, 'updated_at' => now()]);
                }
            }

            if (DB::table('bot_texts')->exists() && ! DB::table('bot_texts')->where('key', 'share_brand')->exists()) {
                DB::table('bot_texts')->insert(['key' => 'share_brand', 'text' => 'Bocho · Usá el bocho.', 'updated_at' => now()]);
            }

            $this->updateSetting('maintenance_text', fn ($v) => is_string($v) ? strtr($v, self::SWAPS) : $v);
            $this->updateSetting('alias_blacklist', fn ($v) => is_array($v)
                ? array_values(array_unique(array_map(fn ($w) => $w === 'picadito' ? 'bocho' : $w, $v)))
                : $v);
        });
    }

    public function down(): void
    {
        DB::transaction(function () {
            foreach (self::NEW as $key => $text) {
                DB::table('bot_texts')->where('key', $key)->where('text', $text)->update(['text' => self::OLD[$key]]);
            }
            DB::table('bot_texts')->where('key', 'share_brand')->delete();
            foreach (DB::table('bot_texts')->where('key', 'results_summary')->get(['key', 'text']) as $row) {
                DB::table('bot_texts')->where('key', $row->key)->update(['text' => str_replace(self::FOOTER, '', $row->text)]);
            }
            // El resto de los reemplazos (nombre y emojis) no se deshace: no hay forma segura de saber qué era editado.
        });
    }

    private function updateSetting(string $key, callable $change): void
    {
        $row = DB::table('settings')->where('key', $key)->first();
        if (! $row) {
            return;
        }
        $value = json_decode($row->value, true);
        $new = $change($value);
        if ($new !== $value) {
            DB::table('settings')->where('key', $key)->update(['value' => json_encode($new, JSON_UNESCAPED_UNICODE)]);
        }
    }
};

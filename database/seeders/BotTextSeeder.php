<?php

namespace Database\Seeders;

use App\Models\BotText;
use Illuminate\Database\Seeder;

/** Copia los textos por defecto de config/bot_texts.php. No pisa los que ya se editaron. */
class BotTextSeeder extends Seeder
{
    public function run(): void
    {
        foreach (config('bot_texts') as $key => $text) {
            BotText::firstOrCreate(['key' => $key], ['text' => $text]);
        }
    }
}

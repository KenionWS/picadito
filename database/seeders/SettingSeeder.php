<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

/** Copia los valores por defecto de config/picadito.php. No pisa lo que ya se editó. */
class SettingSeeder extends Seeder
{
    public function run(): void
    {
        foreach (config('picadito.settings') as $key => $value) {
            Setting::firstOrCreate(['key' => $key], ['value' => $value]);
        }
    }
}

<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            GameTypeSeeder::class,
            SettingSeeder::class,
            BotTextSeeder::class,
            ContentSeeder::class,
            AdminSeeder::class,
        ]);
    }
}

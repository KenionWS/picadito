<?php

namespace Database\Seeders;

use App\Models\AdminUser;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/** Crea el owner inicial con ADMIN_EMAIL / ADMIN_PASSWORD del .env. */
class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = env('ADMIN_EMAIL');
        if (! $email || AdminUser::where('email', $email)->exists()) {
            return;
        }

        $password = env('ADMIN_PASSWORD') ?: Str::password(16, symbols: false);
        AdminUser::create(['email' => $email, 'password_hash' => $password, 'role' => 'owner']);

        if (! env('ADMIN_PASSWORD')) {
            $this->command?->warn("Admin $email creado con una clave al azar: $password (guardala o definí ADMIN_PASSWORD).");
        }
    }
}

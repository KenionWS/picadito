<?php

namespace App\Support;

use App\Models\Setting;

/** Lectura de la tabla settings con los valores por defecto de config/picadito.php. */
class Settings
{
    private ?array $cache = null;

    public function get(string $key, mixed $default = null): mixed
    {
        $this->cache ??= Setting::query()->pluck('value', 'key')->all();

        return $this->cache[$key] ?? config("picadito.settings.$key", $default);
    }

    public function set(string $key, mixed $value): void
    {
        Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        $this->cache = null;
    }

    public function flush(): void
    {
        $this->cache = null;
    }
}

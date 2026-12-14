<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Str;

class AdminUser extends Authenticatable
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $hidden = ['password_hash', 'remember_token'];

    protected $casts = ['last_login_at' => 'datetime', 'password_hash' => 'hashed'];

    protected $authPasswordName = 'password_hash';

    public function isOwner(): bool
    {
        return $this->role === 'owner';
    }

    /** El teléfono completo solo lo ve el owner; el resto lo ve enmascarado. */
    public function phone(?string $waId): string
    {
        if ($waId === null) {
            return 'Telegram';
        }

        return $this->isOwner() ? $waId : Str::mask($waId, '•', 5, -2);
    }

    public function canEdit(): bool
    {
        return in_array($this->role, ['owner', 'editor'], true);
    }
}

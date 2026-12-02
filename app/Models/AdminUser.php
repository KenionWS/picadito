<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

class AdminUser extends Authenticatable
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $hidden = ['password_hash', 'remember_token'];

    protected $casts = ['last_login_at' => 'datetime', 'password_hash' => 'hashed'];

    protected $authPasswordName = 'password_hash';

    public function canEdit(): bool
    {
        return in_array($this->role, ['owner', 'editor'], true);
    }
}

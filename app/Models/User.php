<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/** Jugador de WhatsApp. */
class User extends Model
{
    const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = [
        'bot_paused' => 'boolean',
        'is_test' => 'boolean',
        'notify_results' => 'boolean',
        'notify_daily' => 'boolean',
        'last_played_day' => 'date',
        'accepted_terms_at' => 'datetime',
        'last_inbound_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (User $user) {
            $user->referral_code ??= static::newReferralCode();
        });
    }

    public static function newReferralCode(): string
    {
        $alphabet = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ'; // sin caracteres ambiguos (0/O, 1/I)
        do {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (static::where('referral_code', $code)->exists());

        return $code;
    }

    public function session(): HasOne
    {
        return $this->hasOne(UserSession::class);
    }

    public function plays(): HasMany
    {
        return $this->hasMany(Play::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function referrer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referred_by_user_id');
    }

    public function displayName(): string
    {
        return $this->alias ?? $this->profile_name ?? Str::mask($this->wa_id, '*', 3, -3);
    }
}

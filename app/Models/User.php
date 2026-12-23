<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/** Jugador. Entra por WhatsApp (wa_id), por Telegram (telegram_id) o por los dos con la misma cuenta. */
class User extends Model
{
    const UPDATED_AT = null;

    /** Meta deja escribir libremente hasta 24 h después del último mensaje de la persona. Se usa con margen. */
    public const WINDOW_MINUTES = 23 * 60 + 50;

    protected $guarded = ['id'];

    protected $casts = [
        'bot_paused' => 'boolean',
        'is_test' => 'boolean',
        'telegram_blocked' => 'boolean',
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
        return $this->alias ?? $this->profile_name
            ?? ($this->wa_id ? Str::mask($this->wa_id, '*', 3, -3) : 'Telegram '.substr((string) $this->telegram_id, -3));
    }

    /** Por dónde se le escribe cuando el bot arranca la charla. Las respuestas van por donde escribió. */
    public function channel(): string
    {
        return $this->telegram_id && (! $this->telegram_blocked || ! $this->wa_id) ? 'telegram' : 'whatsapp';
    }

    /**
     * Si alguna vez jugó por WhatsApp. A quien tiene Telegram no le alcanza con tener partidas: pudo jugarlas allá.
     * Se mira en los mensajes, así también vale para quien tiene la partida borrada desde el admin.
     */
    public function playedOnWhatsApp(): bool
    {
        return ($this->telegram_id === null && $this->plays()->exists())
            || $this->messages()->where('direction', 'in')->where('channel', 'whatsapp')
                ->where(fn ($q) => $q->whereNotNull('play_id')->orWhere('intent', 'onboarding_done'))->exists();
    }

    /** Si se le puede escribir ahora: en Telegram siempre, en WhatsApp dentro de las 24 h. */
    public function isReachable(int $windowMinutes = self::WINDOW_MINUTES): bool
    {
        return $this->channel() === 'telegram'
            ? ! $this->telegram_blocked
            : $this->last_inbound_at !== null && $this->last_inbound_at->gte(now()->subMinutes($windowMinutes));
    }

    /** Los que reciben por Telegram lo que arranca el bot. */
    public function scopeOnTelegram(Builder $query): void
    {
        $query->whereNotNull('telegram_id')->where('telegram_blocked', false);
    }

    /** Lo mismo que channel(), para consultas. */
    public function scopeOnChannel(Builder $query, string $channel): void
    {
        $telegram = fn ($q) => $q->whereNotNull('telegram_id')->where(fn ($w) => $w->where('telegram_blocked', false)->orWhereNull('wa_id'));
        $channel === 'telegram' ? $query->where($telegram) : $query->whereNot($telegram);
    }

    /** Lo último que escribió no se entendió, fue en las últimas 24 h y nadie del equipo le contestó después. */
    public function scopeAwaitingReply(Builder $query): void
    {
        $last = Message::from('messages as li')->selectRaw('max(li.id)')->whereColumn('li.user_id', 'users.id')->where('li.direction', 'in');

        $query->where('is_test', false)->where('status', '!=', 'blocked')->where('last_inbound_at', '>=', now()->subDay())
            ->whereExists(Message::from('messages as m')->selectRaw('1')->where('m.understood', false)->where('m.id', '=', $last)
                ->whereNotExists(Message::from('messages as r')->selectRaw('1')->whereColumn('r.user_id', 'm.user_id')
                    ->where('r.sent_by', 'admin')->whereColumn('r.id', '>', 'm.id')));
    }

    /** Lo mismo que isReachable, para consultas. */
    public function scopeReachable(Builder $query, int $windowMinutes = self::WINDOW_MINUTES): void
    {
        $query->where(fn ($q) => $q
            ->where(fn ($t) => $t->whereNotNull('telegram_id')->where('telegram_blocked', false))
            ->orWhere(fn ($w) => $w->whereNotNull('wa_id')->where('last_inbound_at', '>=', now()->subMinutes($windowMinutes))));
    }
}

<?php

namespace App\Models;

use App\Duels\DuelGame;
use App\Duels\Duels;
use Illuminate\Database\Eloquent\Model;

/** Un duelo 1 vs 1. Los lugares son 0 (quien lo armó) y 1 (quien aceptó); la revancha sigue en el mismo duelo. */
class Duel extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'state' => 'array',
        'p0_tapped_at' => 'datetime',
        'p1_tapped_at' => 'datetime',
    ];

    /** @return class-string<DuelGame> */
    public function rules(): string
    {
        return Duels::GAMES[$this->game];
    }

    public function url(): string
    {
        return route('duels.show', [$this->game, $this->code]);
    }

    public static function other(int $seat): int
    {
        return 1 - $seat;
    }

    public function name(int $seat): string
    {
        return $this->{"p{$seat}_name"} ?? 'Tu rival';
    }

    public function wins(int $seat): int
    {
        return (int) $this->{"p{$seat}_wins"};
    }

    public function user(int $seat): ?User
    {
        $id = $this->{"p{$seat}_user_id"};

        return $id ? User::find($id) : null;
    }

    public function isTaken(int $seat): bool
    {
        return $this->{"p{$seat}_user_id"} !== null || $this->{"p{$seat}_browser"} !== null;
    }

    public function seatOfUser(User $user): ?int
    {
        return match ($user->id) {
            $this->p0_user_id => 0,
            $this->p1_user_id => 1,
            default => null,
        };
    }

    public function seatOfBrowser(?string $browser): ?int
    {
        $hash = $browser ? hash('sha256', $browser) : null;

        return match (true) {
            $hash === null => null,
            $hash === $this->p0_browser => 0,
            $hash === $this->p1_browser => 1,
            default => null,
        };
    }

    /** Clave para seguir en Telegram con el lugar que se ocupó desde el navegador. */
    public function seatKey(int $seat): string
    {
        return substr(hash_hmac('sha256', "duel-seat:{$this->id}:$seat", (string) config('app.key')), 0, 24);
    }

    public function seatOfKey(string $key): ?int
    {
        foreach ([0, 1] as $seat) {
            if (hash_equals($this->seatKey($seat), strtolower($key))) {
                return $seat;
            }
        }

        return null;
    }

    public static function newCode(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 8; $i++) {
                $code .= '23456789ABCDEFGHJKMNPQRSTUVWXYZ'[random_int(0, 30)];
            }
        } while (static::where('code', $code)->exists());

        return $code;
    }
}

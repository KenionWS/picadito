<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Un acertijo de Telegram: Palabra en común (CommonGame), ¿Quién miente? (LiarGame) o Foto de cerca (ZoomGame).
 * Comparten la tabla; cada clase ve solo los suyos. Sin game_day, está en la fila.
 */
class PuzzleGame extends Model
{
    public const KIND = null;

    protected $table = 'puzzle_games';

    protected $guarded = ['id'];

    protected $casts = ['payload' => 'array', 'game_day' => 'date'];

    protected static function booted(): void
    {
        if ($kind = static::KIND) {
            static::addGlobalScope('kind', fn ($query) => $query->where('puzzle_games.kind', $kind));
            static::creating(fn (self $game) => $game->kind = $kind);
        }
    }

    public function plays(): HasMany
    {
        return $this->hasMany(PuzzlePlay::class, 'puzzle_game_id');
    }

    /** Para elegirlo en el admin. */
    public function label(): string
    {
        return $this->payload['answer'] ?? implode(', ', array_column($this->payload['rounds'] ?? [], 'answer'));
    }

    /** La foto entera, si tiene. */
    public function imageUrl(): ?string
    {
        $file = $this->payload['whole'] ?? $this->payload['crops'][4] ?? null; // sin whole, el último paso es la foto entera

        return $file ? route('photo', $file) : null;
    }

    public function cropUrl(int $level): string
    {
        return route('photo', $this->payload['crops'][$level]);
    }
}

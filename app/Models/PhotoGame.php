<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Una foto con sus preguntas (Foto flash, el extra de Telegram). */
class PhotoGame extends Model
{
    /** Carpeta en el disco privado. Nadie la lista: cada archivo tiene un nombre al azar. */
    public const DIR = 'fotos';

    protected $guarded = ['id'];

    protected $casts = ['questions' => 'array', 'game_day' => 'date'];

    public function plays(): HasMany
    {
        return $this->hasMany(PhotoPlay::class);
    }

    /** Para elegirla en el admin. */
    public function label(): string
    {
        return $this->questions[0]['text'];
    }

    public function imageUrl(): string
    {
        return route('photo', $this->image);
    }
}

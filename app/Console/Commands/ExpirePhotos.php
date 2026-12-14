<?php

namespace App\Console\Commands;

use App\Telegram\PhotoFlash;
use Illuminate\Console\Command;

/** Corre cada minuto: borra las fotos de Foto flash que alguien dejó abiertas sin tocar "Ya la vi". */
class ExpirePhotos extends Command
{
    protected $signature = 'photos:expire';

    protected $description = 'Borra las fotos de Foto flash que quedaron a la vista';

    public function handle(PhotoFlash $photos): int
    {
        $this->info('Fotos borradas: '.$photos->expire().'.');

        return self::SUCCESS;
    }
}

<?php

namespace App\Games;

/**
 * Pie de marca de los textos para compartir ("Bocho · Usá el bocho."), antes del link.
 * Lo usan los módulos que tienen $this->texts (BotTexts).
 */
trait SharesBrand
{
    protected function withBrand(string $text): string
    {
        return rtrim($text)."\n".$this->texts->get('share_brand');
    }
}

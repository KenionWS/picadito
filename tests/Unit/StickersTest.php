<?php

namespace Tests\Unit;

use App\Bot\Stickers;
use PHPUnit\Framework\TestCase;

class StickersTest extends TestCase
{
    public function test_face_by_result(): void
    {
        $this->assertSame('ganaste', Stickers::forResult('hangman', 'won', 100));
        $this->assertSame('ganaste', Stickers::forResult('hangman', 'won', 80));
        $this->assertSame('casi', Stickers::forResult('hangman', 'won', 79));
        $this->assertSame('perdiste', Stickers::forResult('hangman', 'lost', 0));
        $this->assertSame('perdiste', Stickers::forResult('order', 'lost', 50)); // solo ¿Cuánto sale? tiene "casi" al perder
    }

    public function test_price_average_between_40_and_59_is_almost(): void
    {
        $this->assertSame('casi', Stickers::forResult('price', 'lost', 40));
        $this->assertSame('casi', Stickers::forResult('price', 'lost', 59));
        $this->assertSame('perdiste', Stickers::forResult('price', 'lost', 39));
        $this->assertSame('casi', Stickers::forResult('price', 'won', 67));
        $this->assertSame('ganaste', Stickers::forResult('price', 'won', 85));
    }

    public function test_name_from_logged_body(): void
    {
        $this->assertSame('casi', Stickers::nameFromBody('[sticker: casi]'));
        $this->assertSame('pensando', Stickers::nameFromBody(null));
    }
}

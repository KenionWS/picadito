<?php

namespace Tests\Feature;

use App\Models\Message;
use App\Support\Settings;

class StickersFlowTest extends BotTestCase
{
    public function test_lost_game_sends_perdiste_before_the_result(): void
    {
        $this->onboardSim();
        foreach (['z', 'x', 'w', 'q', 'u', 'i'] as $letter) {
            $this->sim($letter);
        }
        $end = $this->sim('o')->json();

        $this->assertSame('play_finished', $end['intent']);
        $this->assertSame('perdiste', $end['replies'][0]['sticker']);
        $this->assertStringContainsString('Esta vez no salió', $end['replies'][1]['body']);
        $this->assertSame('[sticker: perdiste]', Message::where('type', 'sticker')->latest('id')->value('body'));
    }

    public function test_won_under_80_sends_casi(): void
    {
        $this->onboardSim();
        foreach (['z', 'x', 'w'] as $letter) {
            $this->sim($letter);
        }
        $end = $this->sim('gambeta')->json();

        $this->assertSame('casi', $end['replies'][0]['sticker']);
        $this->assertStringContainsString('70 puntos', $end['replies'][1]['body']);
    }

    public function test_disabled_stickers_are_not_sent(): void
    {
        app(Settings::class)->set('stickers_enabled', false);

        $welcome = $this->sim('hola')->json();

        $this->assertCount(1, $welcome['replies']);
        $this->assertArrayNotHasKey('sticker', $welcome['replies'][0]);
        $this->assertSame(0, Message::where('type', 'sticker')->count());
    }

    public function test_failed_sticker_does_not_block_the_rest(): void
    {
        $this->wa->failType = 'sticker';

        $this->say('5491122223333', 'hola')->assertOk();

        $this->assertSame('failed', Message::where('type', 'sticker')->value('delivery_status'));
        $this->assertSame('sent', Message::where('direction', 'out')->where('type', 'interactive')->value('delivery_status'));
        $this->assertStringContainsString('Bocho', $this->wa->bodies('5491122223333')[0]);
    }

    public function test_admin_can_turn_stickers_off_and_set_a_media_id(): void
    {
        $this->actingAs($this->admin, 'admin')->get('/admin/configuracion')->assertOk()->assertSee('Stickers de reacción');

        $this->actingAs($this->admin, 'admin')->post('/admin/configuracion', [
            'sticker_pensando' => '1234567890',
            'sticker_ganaste' => 'https://example.com/g.webp',
            'sticker_casi' => 'https://example.com/c.webp',
            'sticker_perdiste' => 'https://example.com/p.webp',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $settings = app(Settings::class);
        $settings->flush();
        $this->assertFalse($settings->get('stickers_enabled'));
        $this->assertSame('1234567890', $settings->get('sticker_pensando'));

        $this->actingAs($this->admin, 'admin')->post('/admin/configuracion', ['stickers_enabled' => '1', 'sticker_casi' => 'ftp://nope'])
            ->assertSessionHasErrors('sticker_casi');
    }

    public function test_media_id_reference_is_sent_as_id(): void
    {
        app(Settings::class)->set('sticker_pensando', '1234567890');

        $this->say('5491122224444', 'hola')->assertOk();

        $this->assertSame(['id' => '1234567890'], $this->wa->sent[0]['sticker']);
    }
}

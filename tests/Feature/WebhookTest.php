<?php

namespace Tests\Feature;

use App\Models\Message;
use App\Models\User;

class WebhookTest extends BotTestCase
{
    public function test_verification_returns_challenge_with_valid_token(): void
    {
        $this->get('/webhook/whatsapp?hub.mode=subscribe&hub.verify_token=test-verify&hub.challenge=12345')
            ->assertOk()->assertSee('12345');
    }

    public function test_events_for_other_phone_numbers_are_ignored(): void
    {
        // Otro número del mismo negocio (por ejemplo, otro bot) suscrito a la misma app de Meta.
        $payload = $this->inboundPayload('5491166667777', ['type' => 'text', 'text' => ['body' => 'hola']]);
        $payload['entry'][0]['changes'][0]['value']['metadata'] = ['phone_number_id' => '999999'];
        $this->webhook($payload)->assertOk();

        $this->assertSame(0, Message::count());
        $this->assertSame([], $this->wa->bodies());

        // El nuestro (WA_PHONE_NUMBER_ID=123456 en phpunit.xml) sí se procesa.
        $payload['entry'][0]['changes'][0]['value']['metadata'] = ['phone_number_id' => '123456'];
        $this->webhook($payload)->assertOk();
        $this->assertSame(1, Message::where('direction', 'in')->count());
    }

    public function test_verification_rejects_wrong_token(): void
    {
        $this->get('/webhook/whatsapp?hub.mode=subscribe&hub.verify_token=otro&hub.challenge=12345')->assertForbidden();
    }

    public function test_post_without_valid_signature_is_rejected(): void
    {
        $payload = json_encode($this->inboundPayload('5491111111111', ['type' => 'text', 'text' => ['body' => 'hola']]));

        $this->call('POST', '/webhook/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256=nope',
        ], $payload)->assertStatus(401);

        $this->call('POST', '/webhook/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json'], $payload)->assertStatus(401);

        $this->assertSame(0, Message::count());
    }

    public function test_inbound_message_is_logged_processed_and_answered(): void
    {
        $this->say('5491111111111', 'hola', 'Juan')->assertOk();

        $user = User::where('wa_id', '5491111111111')->firstOrFail();
        $this->assertSame('Juan', $user->profile_name);
        $this->assertNotNull($user->last_inbound_at);
        $this->assertSame('onboarding', $user->status);

        $in = Message::where('direction', 'in')->firstOrFail();
        $this->assertSame('hola', $in->body);
        $this->assertSame('onboarding_welcome', $in->intent);
        $this->assertSame('wamid.in.1', $in->wa_message_id);

        // Sticker "pensando" y bienvenida con botones, mandados a la Cloud API y logueados.
        $this->assertCount(2, $this->wa->sent);
        $this->assertSame('sticker', $this->wa->sent[0]['type']);
        $this->assertStringEndsWith('/stickers/cara-pensando.webp', $this->wa->sent[0]['sticker']['link']);
        $this->assertSame('interactive', $this->wa->sent[1]['type']);
        $this->assertSame('ARRANCO', $this->wa->sent[1]['interactive']['action']['buttons'][0]['reply']['id']);
        $this->assertSame('sticker', Message::where('direction', 'out')->orderBy('id')->value('type'));

        $out = Message::where('direction', 'out')->where('type', 'interactive')->firstOrFail();
        $this->assertSame('sent', $out->delivery_status);
        $this->assertSame('wamid.out.2', $out->wa_message_id);
        $this->assertSame('bot', $out->sent_by);
    }

    public function test_duplicate_webhook_is_ignored(): void
    {
        $payload = $this->inboundPayload('5491111111111', ['type' => 'text', 'text' => ['body' => 'hola']]);

        $this->webhook($payload)->assertOk();
        $this->webhook($payload)->assertOk();

        $this->assertSame(1, Message::where('direction', 'in')->count());
        $this->assertCount(2, $this->wa->sent); // sticker + bienvenida, una sola vez
    }

    public function test_button_reply_is_routed_by_id(): void
    {
        $this->say('5491111111111', 'hola');
        $this->press('5491111111111', 'ARRANCO', 'Arranco');

        $in = Message::where('direction', 'in')->orderByDesc('id')->first();
        $this->assertSame('button_reply', $in->type);
        $this->assertSame('Arranco', $in->body);
        $this->assertSame('onboarding_ask_alias', $in->intent);
    }

    public function test_unsupported_types_get_text_only_answer(): void
    {
        $this->webhook($this->inboundPayload('5491111111111', ['type' => 'audio', 'audio' => ['id' => 'x']]))->assertOk();

        $in = Message::where('direction', 'in')->firstOrFail();
        $this->assertSame('unsupported', $in->type);
        $this->assertSame('unsupported', $in->intent);
        $this->assertSame(['Por ahora solo entiendo texto ✍️'], $this->wa->bodies());
    }

    public function test_status_webhooks_update_delivery_status_forward_only(): void
    {
        $this->say('5491111111111', 'hola');
        $out = Message::where('direction', 'out')->firstOrFail();

        $status = fn (string $s) => ['entry' => [['changes' => [['field' => 'messages', 'value' => [
            'statuses' => [['id' => $out->wa_message_id, 'status' => $s, 'recipient_id' => '5491111111111']],
        ]]]]]];

        $this->webhook($status('read'))->assertOk();
        $this->assertSame('read', $out->fresh()->delivery_status);

        $this->webhook($status('delivered'))->assertOk(); // llegó tarde: no retrocede
        $this->assertSame('read', $out->fresh()->delivery_status);
    }

    public function test_failed_send_is_logged(): void
    {
        $this->wa->fail = true;
        $this->say('5491111111111', 'hola');

        $out = Message::where('direction', 'out')->firstOrFail();
        $this->assertSame('failed', $out->delivery_status);
        $this->assertSame(131000, $out->error['code']);
    }

    public function test_spam_is_ignored_for_a_minute(): void
    {
        for ($i = 0; $i < 25; $i++) {
            $this->say('5491111111111', 'hola '.$i);
        }

        $this->assertSame(5, Message::where('direction', 'in')->where('intent', 'spam')->count());

        $this->travel(61)->seconds();
        $this->say('5491111111111', 'hola de nuevo');
        $this->assertNotSame('spam', Message::where('direction', 'in')->orderByDesc('id')->first()->intent);
    }
}

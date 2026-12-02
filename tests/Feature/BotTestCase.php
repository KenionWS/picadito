<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\User;
use App\WhatsApp\WhatsAppClient;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeWhatsAppClient;
use Tests\TestCase;

/**
 * Base de los tests de integración: base de datos de test con seeds, Cloud API falsa
 * y reloj fijo en un lunes (Palabra oculta) a las 10:00 de Buenos Aires.
 */
abstract class BotTestCase extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected FakeWhatsAppClient $wa;

    protected AdminUser $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelToBa('2026-11-30 10:00'); // lunes
        $this->wa = new FakeWhatsAppClient;
        $this->app->instance(WhatsAppClient::class, $this->wa);
        $this->admin = AdminUser::create(['email' => 'tester@picadito.test', 'password_hash' => 'secret-123', 'role' => 'editor']);
    }

    protected function travelToBa(string $moment): void
    {
        $this->travelTo(CarbonImmutable::parse($moment, 'America/Argentina/Buenos_Aires'));
    }

    // --- Simulador ---------------------------------------------------------------------------

    /** Manda un mensaje por el simulador. Con $title simula tocar un botón (text = id). */
    protected function sim(string $text, ?string $title = null, ?string $date = null): TestResponse
    {
        return $this->actingAs($this->admin, 'admin')
            ->postJson('/admin/simulador/mensaje', array_filter(compact('text', 'title', 'date')))
            ->assertOk();
    }

    protected function simUser(): User
    {
        return User::where('wa_id', 'sim-'.$this->admin->id)->firstOrFail();
    }

    /** Onboarding completo en el simulador hasta quedar jugando el juego del día. */
    protected function onboardSim(string $alias = 'Tester'): void
    {
        $this->sim('hola');
        $this->sim('ARRANCO', 'Arranco');
        $this->sim($alias);
    }

    // --- Webhook ------------------------------------------------------------------------------

    private int $waSeq = 0;

    protected function webhook(array $payload): TestResponse
    {
        $json = json_encode($payload);
        $signature = 'sha256='.hash_hmac('sha256', $json, config('whatsapp.app_secret'));

        return $this->call('POST', '/webhook/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $signature,
        ], $json);
    }

    protected function inboundPayload(string $from, array $message, string $name = 'Juan'): array
    {
        return ['object' => 'whatsapp_business_account', 'entry' => [[
            'id' => 'WABA',
            'changes' => [[
                'field' => 'messages',
                'value' => [
                    'messaging_product' => 'whatsapp',
                    'contacts' => [['wa_id' => $from, 'profile' => ['name' => $name]]],
                    'messages' => [$message + ['from' => $from, 'id' => 'wamid.in.'.(++$this->waSeq), 'timestamp' => (string) time()]],
                ],
            ]],
        ]]];
    }

    /** Manda un texto por el webhook (la cola corre sync en los tests). */
    protected function say(string $from, string $text, string $name = 'Juan'): TestResponse
    {
        return $this->webhook($this->inboundPayload($from, ['type' => 'text', 'text' => ['body' => $text]], $name));
    }

    protected function press(string $from, string $id, string $title): TestResponse
    {
        return $this->webhook($this->inboundPayload($from, ['type' => 'interactive', 'interactive' => [
            'type' => 'button_reply', 'button_reply' => ['id' => $id, 'title' => $title],
        ]]));
    }
}

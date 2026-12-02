<?php

namespace Tests\Feature;

use App\Games\ChallengePublisher;
use App\Games\ContentFingerprint;
use App\Models\AdminUser;
use App\Models\ContentItem;
use App\Models\DailyChallenge;
use App\Models\GameType;
use App\Models\Play;
use App\Models\ScheduleOverride;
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

    // --- Datos armados a mano (rankings, rachas, resumen) -----------------------------------

    private int $wordSeq = 0;

    /** Publica un desafío de Palabra oculta para ese día, con contenido propio. */
    protected function challengeOn(string $day): DailyChallenge
    {
        $words = ['Mate', 'Tango', 'Asado', 'Gaucho', 'Pampa', 'Empanada', 'Fernet', 'Alfajor', 'Locro', 'Bandoneon'];
        $hangman = GameType::where('code', 'hangman')->firstOrFail();
        $payload = ['word' => $words[$this->wordSeq++ % count($words)].str_repeat('a', intdiv($this->wordSeq, count($words))), 'category' => 'Test'];

        ContentItem::create([
            'game_type_id' => $hangman->id, 'payload' => $payload, 'status' => 'scheduled',
            'fingerprint' => app(ContentFingerprint::class)->for('hangman', $payload),
        ]);
        ScheduleOverride::updateOrCreate(['game_day' => $day], ['game_type_id' => $hangman->id]);

        return app(ChallengePublisher::class)->ensureForDay($day);
    }

    protected function player(string $alias, array $attributes = []): User
    {
        return User::create($attributes + [
            'wa_id' => '549110'.str_pad((string) random_int(0, 9999999), 7, '0', STR_PAD_LEFT),
            'alias' => $alias, 'status' => 'active', 'last_inbound_at' => now(),
        ]);
    }

    /** Partida terminada con ese puntaje, a esa hora de Buenos Aires. */
    protected function finished(User $user, DailyChallenge $challenge, int $score, string $at, string $status = 'won'): Play
    {
        return Play::create([
            'user_id' => $user->id, 'daily_challenge_id' => $challenge->id, 'status' => $status,
            'state' => [], 'score' => $score, 'attempts' => 1,
            'started_at' => CarbonImmutable::parse($at, 'America/Argentina/Buenos_Aires'),
            'finished_at' => CarbonImmutable::parse($at, 'America/Argentina/Buenos_Aires'),
        ]);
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

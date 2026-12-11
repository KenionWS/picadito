<?php

namespace Tests\Feature;

use App\Bot\InboundProcessor;
use App\Jobs\ProcessInboundMessage;
use App\Models\GameType;
use App\Models\Message;
use App\Models\ScheduleOverride;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;

/** Modo hosting compartido (sin worker permanente) y páginas públicas. */
class SharedHostingTest extends BotTestCase
{
    public function test_after_response_mode_answers_in_the_same_request(): void
    {
        config(['bocho.inbound_mode' => 'after_response']);

        $this->say('5491144445555', 'hola')->assertOk();

        $this->assertStringContainsString('Bocho', $this->wa->bodies('5491144445555')[1]);
        $this->assertNotNull(Message::where('direction', 'in')->value('intent'));
    }

    public function test_inline_job_falls_back_to_the_queue_when_the_user_is_busy(): void
    {
        Queue::fake();
        $user = User::create(['wa_id' => '5491144446666', 'status' => 'active']);
        $message = Message::create(['user_id' => $user->id, 'direction' => 'in', 'wa_message_id' => 'wamid.busy',
            'type' => 'text', 'body' => 'hola', 'sent_by' => 'user']);

        $this->travelBack(); // Lock::block mide la espera con now(): con el reloj congelado no termina nunca
        $lock = Cache::lock('bocho:user:'.$user->id, 30);
        $this->assertTrue($lock->get());

        (new ProcessInboundMessage($message->id, inline: true))->handle(app(InboundProcessor::class));

        Queue::assertPushed(ProcessInboundMessage::class, fn ($job) => $job->messageId === $message->id && ! $job->inline);
        $this->assertNull($message->fresh()->intent);
        $lock->release();
    }

    public function test_cron_queue_worker_is_scheduled_only_when_enabled(): void
    {
        $commands = fn () => collect(app(Schedule::class)->events())->map->command->implode("\n");

        $this->assertStringNotContainsString('queue:work', $commands());

        config(['bocho.cron_queue_worker' => true]);
        require base_path('routes/console.php');
        $this->assertStringContainsString('queue:work --stop-when-empty', $commands());
    }

    public function test_home_and_terms_pages(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('Jugar en WhatsApp')
            ->assertSee('https://wa.me/5491100000000?text=JUGAR', false)
            ->assertSee('Conexiones')
            ->assertSee('Armá 4 grupos de 4 palabras.')
            ->assertSeeInOrder(['Hoy se juega', 'Palabra oculta']) // lunes
            ->assertDontSee('La semana');

        // Si el admin fija otro juego para hoy, la portada lo muestra.
        ScheduleOverride::create(['game_day' => '2026-11-30', 'game_type_id' => GameType::where('code', 'code')->value('id')]);
        $this->get('/')->assertSeeInOrder(['Hoy se juega', 'Código oculto']);

        $this->get('/terminos')->assertOk()->assertSee('BAJA');

        $this->get('/privacidad')->assertOk()
            ->assertSee('Política de privacidad')
            ->assertSee('BAJA')
            ->assertSee('Meta');
    }

    public function test_terms_url_defaults_to_the_app_terms_page(): void
    {
        $this->assertSame('http://localhost/terminos', config('bocho.settings.terms_url'));
    }
}

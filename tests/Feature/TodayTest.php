<?php

namespace Tests\Feature;

use App\Admin\MessageUsage;
use App\Admin\TodayBoard;
use App\Models\AdminUser;
use App\Models\ContentItem;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/** Portada del admin: cómo va el día, qué falta resolver y el menú. */
class TodayTest extends BotTestCase
{
    private function pending(): string
    {
        $board = app(TodayBoard::class);

        return implode("\n", array_column($board->pending($board->week(), null, app(MessageUsage::class)->current()), 'text'));
    }

    private function writes(User $user, bool $understood): Message
    {
        return Message::create(['user_id' => $user->id, 'direction' => 'in', 'type' => 'text', 'body' => '???', 'sent_by' => 'user', 'understood' => $understood]);
    }

    public function test_admin_opens_on_today_with_the_day_and_its_players(): void
    {
        $challenge = $this->challengeOn('2026-11-30');
        $this->finished($this->player('Ana'), $challenge, 80, '2026-11-30 09:00');

        $this->actingAs($this->admin, 'admin');
        $this->get('/admin')->assertRedirect('/admin/hoy');
        $this->get('/admin/hoy')->assertOk()
            ->assertSee('Palabra oculta')->assertSee('100%')->assertSee('Lo que viene')
            ->assertSee('Desafío del día')->assertSee('Ver y enviar');
    }

    public function test_menu_marks_the_section_and_shows_its_pages(): void
    {
        $this->actingAs($this->admin, 'admin')->get(route('admin.leagues'))->assertOk()
            ->assertSeeInOrder(['Hoy', 'Juegos', 'aria-current="true"', 'Gente', 'Números', 'Ajustes', 'Conversaciones', 'Duelos', 'Reactivar'], false)
            ->assertDontSee('Simulador');
    }

    public function test_viewer_sees_today_without_send_buttons(): void
    {
        $this->challengeOn('2026-11-30');
        $this->player('Ana', ['telegram_id' => '900']);

        $this->actingAs($this->admin, 'admin')->get('/admin/hoy')->assertSee('Avisar a 1');
        $viewer = AdminUser::create(['email' => 'viewer@bocho.test', 'password_hash' => 'secret-123', 'role' => 'viewer']);
        $this->actingAs($viewer, 'admin')->get('/admin/hoy')->assertOk()->assertDontSee('Avisar a');
    }

    public function test_warns_about_days_without_content_and_a_stopped_cron(): void
    {
        Cache::forever('bocho:cron-last-run', now()->timestamp);
        $this->assertStringNotContainsString('no tiene juego', $this->pending());
        $this->assertStringNotContainsString('tareas automáticas', $this->pending());

        ContentItem::whereRelation('gameType', 'code', 'order')->update(['status' => 'archived']);
        Cache::forever('bocho:cron-last-run', now()->subHour()->timestamp);

        $this->assertStringContainsString('El martes 1 no tiene juego', $this->pending());
        $this->assertStringContainsString('tareas automáticas', $this->pending());
    }

    public function test_a_conversation_can_be_unmarked_without_answering(): void
    {
        $ana = $this->player('Ana');
        $first = $this->writes($ana, false);
        $url = route('admin.conversations.unmark', $ana);

        $viewer = AdminUser::create(['email' => 'viewer@bocho.test', 'password_hash' => 'secret-123', 'role' => 'viewer']);
        $this->actingAs($viewer, 'admin')->post($url, ['message' => $first->id])->assertForbidden();
        $this->assertSame(1, User::awaitingReply()->count());

        $this->actingAs($this->admin, 'admin')->get(route('admin.conversations.show', $ana))->assertOk()->assertSee('Desmarcar');
        $this->post(route('admin.conversations.unmark', $this->player('Beto')), ['message' => $first->id])->assertNotFound();
        $this->post($url, ['message' => $first->id])->assertRedirect()->assertSessionHas('status');
        $this->assertSame(0, User::awaitingReply()->count());
        $this->get(route('admin.conversations', ['estado' => 'sin_entender', 'lista' => 1]))->assertOk()->assertDontSee('Ana');

        // Lo que escribe después se marca de nuevo, aunque se desmarque el mensaje viejo.
        $this->writes($ana, false);
        $this->post($url, ['message' => $first->id]);
        $this->assertSame(1, User::awaitingReply()->count());
    }

    public function test_someone_waits_until_answered_or_a_day_goes_by(): void
    {
        $ana = $this->player('Ana');
        $this->writes($ana, false);
        $this->writes($this->player('Beto'), true);
        $this->writes($this->player('Test', ['is_test' => true]), false);
        $this->writes($this->player('Viejo', ['last_inbound_at' => now()->subDays(2)]), false);

        $this->assertSame(['Ana'], User::awaitingReply()->pluck('alias')->all());
        $this->assertStringContainsString('1 persona escribió algo que el bot no entendió', $this->pending());
        $this->actingAs($this->admin, 'admin')->get(route('admin.conversations', ['estado' => 'sin_responder']))
            ->assertOk()->assertSee('Ana')->assertDontSee('Beto')->assertDontSee('Viejo');

        Message::create(['user_id' => $ana->id, 'direction' => 'out', 'type' => 'text', 'body' => 'Hola', 'sent_by' => 'admin']);
        $this->assertSame(0, User::awaitingReply()->count());

        $this->writes($ana, false);
        $this->assertSame(1, User::awaitingReply()->count());
    }
}

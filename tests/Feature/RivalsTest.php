<?php

namespace Tests\Feature;

use App\Models\DailyChallenge;
use App\Models\RivalMatch;
use App\Models\User;
use App\Support\Settings;
use App\Telegram\TelegramBot;
use App\Telegram\TelegramClient;
use App\Telegram\TelegramException;
use App\Telegram\TelegramLinker;
use Illuminate\Support\Sleep;
use Tests\Support\FakeTelegramClient;

/** El desafío entre dos: quién le ganó a quién, con la animación de la carita. */
class RivalsTest extends BotTestCase
{
    private FakeTelegramClient $tg;

    private int $updateId = 0;

    private User $ana;

    private User $beto;

    private DailyChallenge $challenge;

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
        config(['telegram.token' => '123:X']);
        $this->tg = new FakeTelegramClient;
        $this->app->instance(TelegramClient::class, $this->tg);
        app(Settings::class)->set('telegram_bot_username', 'bocho_test_bot');
        $this->ana = $this->player('Ana', ['wa_id' => null, 'telegram_id' => '800']);
        $this->beto = $this->player('Beto', ['wa_id' => null, 'telegram_id' => '801']);
        $this->challenge = $this->challengeOn('2026-11-30'); // Mate
    }

    private function tgSay(string $text, int $from = 801): void
    {
        $person = ['id' => $from, 'first_name' => 'Caro'];
        $this->postJson('/webhook/telegram', ['update_id' => ++$this->updateId, 'message' => [
            'message_id' => 1, 'chat' => ['id' => $from, 'type' => 'private'], 'from' => $person, 'text' => $text,
        ]], ['X-Telegram-Bot-Api-Secret-Token' => TelegramBot::webhookSecret()])->assertOk();
    }

    private function link(?DailyChallenge $challenge = null): string
    {
        return "/start j-{$this->ana->referral_code}-".($challenge ?? $this->challenge)->number;
    }

    /** @return array<string,array> chat => animación */
    private function animations(): array
    {
        return collect($this->tg->calls)->where('method', 'sendAnimation')->keyBy('chat_id')->all();
    }

    /** Los dos ya terminaron con esos puntajes y Beto abre el link de Ana. */
    private function duel(int $ana, int $beto): array
    {
        $this->finished($this->ana, $this->challenge, $ana, '2026-11-30 09:00');
        $this->finished($this->beto, $this->challenge, $beto, '2026-11-30 09:30');
        $this->tgSay($this->link());

        return $this->animations();
    }

    public function test_both_get_the_result_when_the_friend_finishes(): void
    {
        $this->finished($this->ana, $this->challenge, 10, '2026-11-30 09:00');
        $this->get("/d/{$this->ana->referral_code}/{$this->challenge->number}")->assertSee("start=j-{$this->ana->referral_code}-{$this->challenge->number}");
        $this->tgSay($this->link());
        $this->assertSame([], $this->animations());
        $this->tgSay('A E O R S');
        $this->tgSay('mate');

        $score = $this->beto->plays()->sole()->score;
        $sent = $this->animations();
        $this->assertEqualsCanonicalizing(['800', '801'], array_map(strval(...), array_keys($sent)));
        foreach ($sent as $message) {
            $this->assertStringContainsString("<b>Beto</b> tiene de hijo a <b>Ana</b>: $score a 10 en Palabra oculta", $message['caption']);
            $this->assertStringEndsWith('/animaciones/hijo.mp4', $message['animation']);
        }
        // Cada uno comparte su propio link.
        $this->assertStringContainsString($this->ana->referral_code, rawurldecode($sent['800']['reply_markup']['inline_keyboard'][0][0]['url']));
        $this->assertStringContainsString($this->beto->referral_code, rawurldecode($sent['801']['reply_markup']['inline_keyboard'][0][0]['url']));

        $calls = count($this->tg->calls);
        $this->tgSay($this->link()); // el link de nuevo no repite el resultado
        $this->assertCount(2, collect($this->tg->calls)->where('method', 'sendAnimation'));
        $this->assertGreaterThan($calls, count($this->tg->calls));
    }

    public function test_a_new_player_is_referred_and_gets_the_duel(): void
    {
        $this->finished($this->ana, $this->challenge, 10, '2026-11-30 09:00');
        foreach ([$this->link(), 'ARRANCO', 'Caro', 'A E O R S', 'mate'] as $text) {
            $this->tgSay($text, 900);
        }
        $caro = User::where('telegram_id', '900')->sole();
        $this->assertSame($this->ana->id, $caro->referred_by_user_id);
        $this->assertStringContainsString('Caro', $this->animations()['800']['caption']);
    }

    public function test_animation_depends_on_the_difference(): void
    {
        foreach ([[80, 60, 'gano', '<b>Ana</b> le ganó a <b>Beto</b>: 80 a 60'], [80, 77, 'pelito', 'por un pelito'],
            [70, 70, 'empate', 'empataron'], [30, 90, 'hijo', '<b>Beto</b> tiene de hijo a <b>Ana</b>: 90 a 30']] as [$ana, $beto, $file, $text]) {
            $sent = $this->duel($ana, $beto);
            $this->assertStringEndsWith("/$file.mp4", $sent['800']['animation']);
            $this->assertStringContainsString($text, $sent['801']['caption']);
            $this->assertFileExists(public_path("animaciones/$file.mp4"));
            $this->ana->plays()->delete();
            $this->beto->plays()->delete();
            RivalMatch::query()->delete();
        }
    }

    public function test_three_in_a_row_even_by_little(): void
    {
        foreach (['2026-11-27', '2026-11-28'] as $i => $day) {
            RivalMatch::create(['daily_challenge_id' => $this->challengeOn($day)->id, 'challenger_id' => $i ? $this->ana->id : $this->beto->id,
                'rival_id' => $i ? $this->beto->id : $this->ana->id, 'challenger_score' => $i ? 80 : 50, 'rival_score' => $i ? 50 : 80, 'resolved_at' => now()]);
        }
        $this->assertStringContainsString('<b>Ana</b> tiene de hijo a <b>Beto</b>: ya le ganó 3 seguidas', $this->duel(80, 78)['800']['caption']);
    }

    public function test_what_does_not_start_a_duel(): void
    {
        $this->tgSay($this->link());                                       // Ana todavía no terminó
        $yesterday = $this->challengeOn('2026-11-29');
        $this->finished($this->ana, $yesterday, 50, '2026-11-29 10:00');
        $this->tgSay($this->link($yesterday));                             // el de ayer
        $this->finished($this->ana, $this->challenge, 50, '2026-11-30 09:00');
        $this->tgSay($this->link(), 800);                                  // el propio
        $this->tgSay('JUGAR '.$this->ana->referral_code.' '.$this->challenge->number); // escrito en el chat
        $this->assertSame(0, RivalMatch::count());

        // Si se desafían los dos, es un solo duelo.
        $this->beto->plays()->sole()->update(['status' => 'won', 'score' => 40, 'finished_at' => now()]); // la había abierto con el primer link
        $this->tgSay($this->link());
        $this->tgSay("/start j-{$this->beto->referral_code}-{$this->challenge->number}", 800);
        $this->assertSame(1, RivalMatch::count());
    }

    public function test_challenger_is_not_bothered_when_paused_or_after_many(): void
    {
        $this->ana->update(['bot_paused' => true]);
        $this->assertSame(['801'], array_map(strval(...), array_keys($this->duel(80, 60))));
    }

    public function test_text_goes_out_if_telegram_cannot_fetch_the_animation(): void
    {
        $this->tg = new class extends FakeTelegramClient
        {
            public function call(string $method, array $params = []): mixed
            {
                return $method === 'sendAnimation'
                    ? throw new TelegramException('x', ['code' => 400, 'description' => 'Bad Request: failed to get HTTP URL content'])
                    : parent::call($method, $params);
            }
        };
        $this->app->instance(TelegramClient::class, $this->tg);
        $this->duel(80, 60);
        $texts = array_filter($this->tg->calls, fn ($c) => str_contains($c['text'] ?? '', 'le ganó a'));
        $this->assertCount(2, $texts);
        $this->assertArrayNotHasKey('caption', end($texts));
    }

    public function test_linking_accounts_moves_the_duels(): void
    {
        $this->duel(80, 60);
        $wa = $this->player('Beto WA', ['telegram_link_token' => str_repeat('a', 40)]);
        $this->assertNotNull(app(TelegramLinker::class)->link(str_repeat('a', 40), '801'));
        $this->assertSame($wa->id, RivalMatch::sole()->rival_id);
    }
}

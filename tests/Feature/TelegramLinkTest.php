<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TelegramLinkTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'telegram_test',
            'database.connections.telegram_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'cache.default' => 'array',
            'session.driver' => 'array',
            'services.telegram.bot_token' => 'offline',
            'services.telegram.bot_username' => 'OfflineTestBot',
        ]);
        Http::preventStrayRequests();
        $this->withoutVite();
        foreach ([
            '2014_10_12_000000_create_users_table',
            '2026_10_23_175151_add_telegram_chat_id_to_users_table',
            '2026_12_20_000001_add_telegram_link_tokens_to_users',
        ] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }
    }

    public function test_legacy_chat_can_be_verified_and_the_link_is_consumed_once(): void
    {
        $user = User::factory()->create(['telegram_chat_id' => '111']);
        $this->actingAs($user)->get('/profile')->assertOk()->assertSee('Verify connection')->assertDontSee('Telegram Connected');
        $link = $this->post('/telegram/link')->assertRedirect()->headers->get('Location');
        parse_str(parse_url($link, PHP_URL_QUERY), $params);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{64}$/', $params['start']);
        Http::fakeSequence()
            ->push(['ok' => true, 'result' => [['update_id' => 10, 'message' => ['text' => '/start']]]])
            ->push(['ok' => true, 'result' => [[
                'update_id' => 11,
                'message' => [
                    'text' => '/start '.$params['start'],
                    'from' => ['id' => 222],
                    'chat' => ['type' => 'private', 'id' => 222],
                ],
            ]]]);

        $this->post('/telegram/sync')->assertSessionHas('error');
        $this->assertTelegramToast('No matching Start message yet.', 'alert');
        $this->assertNull($user->refresh()->telegram_link_verified_at);
        $this->assertSame('111', $user->telegram_chat_id);
        $this->post('/telegram/sync')->assertSessionHas('success')->assertRedirect(route('profile.edit').'#telegram-feedback');
        $this->assertSame('222', $user->refresh()->telegram_chat_id);
        $this->assertNotNull($user->telegram_link_verified_at);
        $this->assertNull($user->telegram_link_token_hash);
        $this->assertTelegramToast('Telegram connected! Tap Send test message to verify delivery.', 'status');
        $this->get('/profile')->assertOk()->assertSee('Telegram Connected')->assertDontSee('Dismiss Telegram notification');
        $this->post('/telegram/sync')->assertSessionHas('success');
        Http::assertSentCount(2);
    }

    public function test_test_message_shows_one_toast_for_each_result(): void
    {
        $user = User::factory()->create(['telegram_chat_id' => '222', 'telegram_link_verified_at' => now()]);
        Http::fakeSequence()
            ->push(['ok' => true, 'result' => ['message_id' => 1]])
            ->push(['ok' => false, 'description' => 'private API details'], 403);

        $this->actingAs($user)->post('/telegram/test')->assertSessionHas('success');
        $this->assertTelegramToast('Test message sent! Check your Telegram app.', 'status');
        $this->post('/telegram/test')->assertSessionHas('error');
        $this->assertTelegramToast('Telegram could not send the message.', 'alert');
        Http::assertSentCount(2);
    }

    private function assertTelegramToast(string $text, string $role): void
    {
        $page = $this->get('/profile')->assertOk()
            ->assertSee('role="'.$role.'"', false)
            ->assertSee('Dismiss Telegram notification')
            ->assertDontSee('private API details');
        $this->assertSame(1, substr_count($page->getContent(), $text));
    }
}

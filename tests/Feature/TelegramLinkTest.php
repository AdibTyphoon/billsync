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
        $this->assertNull($user->refresh()->telegram_link_verified_at);
        $this->assertSame('111', $user->telegram_chat_id);
        $this->post('/telegram/sync')->assertSessionHas('success')->assertRedirect(route('profile.edit').'#telegram-feedback');
        $this->assertSame('222', $user->refresh()->telegram_chat_id);
        $this->assertNotNull($user->telegram_link_verified_at);
        $this->assertNull($user->telegram_link_token_hash);
        $this->get('/profile')->assertOk()->assertSee('Telegram Connected');
        $this->post('/telegram/sync')->assertSessionHas('success');
        Http::assertSentCount(2);
    }
}

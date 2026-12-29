<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class TelegramLinkTest extends TestCase
{
    private const WEBHOOK = '/api/telegram/webhook';
    private const HEADERS = ['X-Telegram-Bot-Api-Secret-Token' => 'offline-secret'];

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
            'services.telegram.webhook_enabled' => false,
            'services.telegram.webhook_secret' => 'offline-secret',
            'services.telegram.verify_ssl' => true,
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

    public function test_webhook_checks_the_secret_and_ignores_unrelated_or_unsafe_updates(): void
    {
        Http::fake();
        $message = $this->startMessage();
        $this->postJson(self::WEBHOOK, ['message' => $message], self::HEADERS)->assertOk();
        config(['services.telegram.webhook_enabled' => true]);
        $this->postJson(self::WEBHOOK, ['message' => $message])->assertForbidden();
        $this->postJson(self::WEBHOOK, ['message' => $message], [
            'X-Telegram-Bot-Api-Secret-Token' => 'wrong',
        ])->assertForbidden()->assertDontSee('offline');

        foreach ([
            [], ['edited_message' => $message], ['channel_post' => $message],
            ['message' => 'malformed'], ['message' => ['text' => []] + $message],
            ['message' => ['chat' => ['type' => 'group', 'id' => 222]] + $message],
            ['message' => ['from' => ['id' => 111]] + $message],
            ['message' => ['text' => '/starting'] + $message],
        ] as $update) {
            $this->postJson(self::WEBHOOK, $update, self::HEADERS)->assertOk()->assertExactJson(['ok' => true]);
        }

        config(['services.telegram.webhook_secret' => '']);
        $this->postJson(self::WEBHOOK, ['message' => $message], self::HEADERS)->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_webhook_links_once_and_verify_reads_the_database_without_polling(): void
    {
        config(['services.telegram.webhook_enabled' => true]);
        Http::fake(['*/sendMessage' => Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);
        $user = User::factory()->create(['telegram_chat_id' => '111']);
        $this->actingAs($user)->get('/profile')->assertSee('The bot will reply')->assertSee('Verify connection');
        $location = $this->post('/telegram/link')->assertRedirect()->headers->get('Location');
        parse_str(parse_url($location, PHP_URL_QUERY), $params);
        $token = $params['start'];
        $this->assertSame(hash('sha256', $token), $user->refresh()->telegram_link_token_hash);
        $this->post('/telegram/sync')->assertSessionHas('error', fn ($text) => str_contains($text, 'Not connected yet'));
        Http::assertNothingSent();

        $this->deliverStart();
        $this->deliverStart('/start '.$token);
        $this->assertSame('222', $user->refresh()->telegram_chat_id);
        $this->assertNotNull($user->telegram_link_verified_at);
        $this->assertNull($user->telegram_link_token_hash);
        $this->assertNull($user->telegram_link_expires_at);
        $this->deliverStart('/start '.$token, 333);
        $this->assertSame('222', $user->refresh()->telegram_chat_id);
        $this->deliverStart();
        $this->post('/telegram/sync')->assertSessionHas('success', 'Telegram is connected!');
        $this->get('/profile')->assertSee('Telegram Connected')->assertSee('Send test message');
        $this->post('/telegram/test')->assertSessionHas('success');

        Http::assertSentInOrder([
            fn ($request) => str_contains($request['text'], 'Please connect'),
            fn ($request) => (string) $request['chat_id'] === '222' && str_contains($request['text'], 'BillSync connected!'),
            fn ($request) => (string) $request['chat_id'] === '333' && str_contains($request['text'], 'expired or is invalid'),
            fn ($request) => str_contains($request['text'], 'already connected'),
            fn ($request) => str_contains($request['text'], 'Success!'),
        ]);
    }

    public function test_reconnecting_to_a_shared_chat_only_changes_the_account_that_issued_the_link(): void
    {
        config(['services.telegram.webhook_enabled' => true]);
        Http::fake(['*/sendMessage' => Http::response(['ok' => true, 'result' => []])]);
        $other = User::factory()->create(['telegram_chat_id' => '222', 'telegram_link_verified_at' => now()]);
        $user = User::factory()->create(['telegram_chat_id' => '111', 'telegram_link_verified_at' => now()]);
        $oldLocation = $this->actingAs($user)->post('/telegram/link')->assertRedirect()->headers->get('Location');
        parse_str(parse_url($oldLocation, PHP_URL_QUERY), $oldParams);
        $location = $this->post('/telegram/link')->assertRedirect()->headers->get('Location');
        parse_str(parse_url($location, PHP_URL_QUERY), $params);
        $this->deliverStart('/start '.$oldParams['start']);
        $this->assertSame('111', $user->refresh()->telegram_chat_id);
        $this->deliverStart('/start '.$params['start']);
        $this->assertSame('222', $user->refresh()->telegram_chat_id);
        $this->assertSame('222', $other->refresh()->telegram_chat_id);
        $this->assertNotNull($other->telegram_link_verified_at);
    }

    public function test_expired_and_invalid_links_cannot_replace_a_verified_chat(): void
    {
        config(['services.telegram.webhook_enabled' => true]);
        Http::fake(['*/sendMessage' => Http::response(['ok' => true, 'result' => []])]);
        $token = str_repeat('a', 64);
        $user = User::factory()->create([
            'telegram_chat_id' => '111', 'telegram_link_verified_at' => now(),
            'telegram_link_token_hash' => hash('sha256', $token), 'telegram_link_expires_at' => now()->subSecond(),
        ]);
        $this->deliverStart('/start '.$token);
        $this->deliverStart('/start 1');
        $this->assertSame('111', $user->refresh()->telegram_chat_id);
        Http::assertSentCount(2);
        Http::assertNotSent(fn ($request) => ! str_contains($request['text'], 'expired or is invalid'));
    }

    public function test_failed_reply_logs_only_safe_metadata_and_preserves_link(): void
    {
        config(['services.telegram.webhook_enabled' => true]);
        $token = str_repeat('b', 64);
        $user = User::factory()->create([
            'telegram_link_token_hash' => hash('sha256', $token), 'telegram_link_expires_at' => now()->addMinute(),
        ]);
        Log::spy();
        Http::fake(fn () => throw new ConnectionException('offline-secret '.$token));
        $this->deliverStart('/start '.$token);
        $this->assertSame('222', $user->refresh()->telegram_chat_id);
        $this->assertNull($user->telegram_link_token_hash);
        Log::shouldHaveReceived('warning')->once()->with('Telegram request failed.', [
            'action' => 'sendMessage', 'type' => 'connection', 'http_status' => null,
        ]);
    }

    public function test_webhook_command_registers_inspects_and_deletes_without_exposing_secrets(): void
    {
        config(['app.url' => 'https://example.test/', 'services.telegram.webhook_enabled' => true]);
        Http::fakeSequence()
            ->push(['ok' => true, 'result' => true])
            ->push(['ok' => true, 'result' => [
                'url' => 'https://example.test/api/telegram/webhook?secret=offline-secret',
                'pending_update_count' => 3, 'last_error_date' => 123, 'last_error_message' => 'Failed offline-secret',
            ]])
            ->push(['ok' => true, 'result' => true]);
        $this->artisan('telegram:webhook set')->doesntExpectOutputToContain('offline')->assertSuccessful();
        $this->artisan('telegram:webhook info')->expectsOutputToContain('url: https://example.test/api/telegram/webhook')
            ->expectsOutputToContain('pending_update_count: 3')->expectsOutputToContain('last_error_date: 123')
            ->expectsOutputToContain('last_error_message: Failed [redacted]')->doesntExpectOutputToContain('offline')->assertSuccessful();
        $this->artisan('telegram:webhook delete')->assertSuccessful();
        Http::assertSentInOrder([
            fn ($request) => str_ends_with($request->url(), '/setWebhook') && $request->data() === [
                'url' => 'https://example.test/api/telegram/webhook', 'secret_token' => 'offline-secret',
                'allowed_updates' => ['message'], 'drop_pending_updates' => false,
            ],
            fn ($request) => str_ends_with($request->url(), '/getWebhookInfo'),
            fn ($request) => str_ends_with($request->url(), '/deleteWebhook') && $request['drop_pending_updates'] === false,
        ]);
    }

    public function test_webhook_command_uses_custom_url_and_suppresses_raw_api_errors(): void
    {
        Http::fake(['*/setWebhook' => Http::response(['ok' => false, 'description' => 'offline-secret'], 401)]);
        $this->artisan('telegram:webhook set --url=https://example.test/custom')
            ->expectsOutputToContain('unauthorized')->doesntExpectOutputToContain('offline')->assertFailed();
        Http::assertSent(fn ($request) => $request['url'] === 'https://example.test/custom');
    }

    public function test_set_requires_https_bot_token_and_valid_secret_before_contacting_telegram(): void
    {
        Http::fake();
        $this->artisan('telegram:webhook set --url=http://example.test/webhook')->assertFailed();
        config(['services.telegram.webhook_secret' => '']);
        $this->artisan('telegram:webhook set --url=https://example.test/webhook')->assertFailed();
        config(['services.telegram.webhook_secret' => 'valid', 'services.telegram.bot_token' => '']);
        $this->artisan('telegram:webhook set --url=https://example.test/webhook')->assertFailed();
        Http::assertNothingSent();
    }

    private function startMessage(string $text = '/start', int $id = 222): array
    {
        return ['text' => $text, 'chat' => ['id' => $id, 'type' => 'private'], 'from' => ['id' => $id]];
    }

    private function deliverStart(string $text = '/start', int $id = 222): void
    {
        $this->postJson(self::WEBHOOK, ['message' => $this->startMessage($text, $id)], self::HEADERS)
            ->assertOk()->assertExactJson(['ok' => true]);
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

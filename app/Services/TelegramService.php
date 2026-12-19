<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class TelegramService
{
    public function isConfigured(): bool
    {
        $token = config('services.telegram.bot_token');

        return is_string($token) && trim($token) !== '';
    }

    public function getUpdates(int|string|null $userId = null): array
    {
        return $this->request('getUpdates', [], $userId);
    }

    public function sendMessage(int|string|null $chatId, string $message, int|string|null $userId = null): array
    {
        if (empty(trim((string) $chatId))) {
            return ['ok' => false, 'error' => 'missing_chat'];
        }

        return $this->request('sendMessage', [
            'chat_id' => $chatId,
            'text' => $message,
        ], $userId);
    }

    private function request(string $action, array $data, int|string|null $userId): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'error' => 'configuration'];
        }

        try {
            $token = trim(config('services.telegram.bot_token'));
            $url = "https://api.telegram.org/bot{$token}/{$action}";
            $client = Http::timeout(10)
                ->connectTimeout(5)
                ->withOptions(['verify' => (bool) config('services.telegram.verify_ssl', true)]);

            $response = $action === 'getUpdates'
                ? $client->get($url)
                : $client->post($url, $data);

            if (! $response->successful() || $response->json('ok') !== true || ! is_array($response->json('result'))) {
                $this->logFailure($action, $userId, 'api', $response->status());

                return ['ok' => false, 'error' => 'api'];
            }

            return ['ok' => true, 'result' => $response->json('result')];
        } catch (ConnectionException $exception) {
            $this->logFailure($action, $userId, 'connection');

            return ['ok' => false, 'error' => 'connection'];
        } catch (Throwable $exception) {
            $this->logFailure($action, $userId, 'unexpected');

            return ['ok' => false, 'error' => 'unexpected'];
        }
    }

    private function logFailure(string $action, int|string|null $userId, string $type, ?int $status = null): void
    {
        try {
            // HTTP exceptions and response bodies can contain the bot token.
            Log::warning('Telegram request failed.', [
                'action' => $action,
                'user_id' => $userId,
                'type' => $type,
                'http_status' => $status,
            ]);
        } catch (Throwable $exception) {
            // A logging failure must not interrupt Telegram error handling.
        }
    }
}

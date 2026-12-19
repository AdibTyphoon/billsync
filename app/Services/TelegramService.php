<?php

namespace App\Services;

use GuzzleHttp\Exception\RequestException;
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

    public function getUpdates(int|string|null $userId = null, ?int $offset = null): array
    {
        return $this->request('getUpdates', $offset === null ? [] : ['offset' => $offset], $userId);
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
                ->withOptions(['verify' => $this->certificateVerification()]);

            $response = $action === 'getUpdates'
                ? $client->get($url, $data)
                : $client->post($url, $data);

            if (! $response->successful() || $response->json('ok') !== true || ! is_array($response->json('result'))) {
                $error = match ($response->status()) {
                    401 => 'unauthorized',
                    409 => 'conflict',
                    429 => 'rate_limit',
                    default => 'api',
                };
                $this->logFailure($action, $userId, $error, $response->status());

                return ['ok' => false, 'error' => $error];
            }

            return ['ok' => true, 'result' => $response->json('result')];
        } catch (ConnectionException $exception) {
            $this->logFailure($action, $userId, 'connection');

            return ['ok' => false, 'error' => 'connection'];
        } catch (Throwable $exception) {
            $errno = $exception instanceof RequestException ? ($exception->getHandlerContext()['errno'] ?? null) : null;
            $error = in_array($errno, [60, 77], true) ? 'certificate' : 'unexpected';
            $this->logFailure($action, $userId, $error);

            return ['ok' => false, 'error' => $error];
        }
    }

    private function certificateVerification(): bool|string
    {
        $verify = (bool) config('services.telegram.verify_ssl', true);

        // Standalone Windows PHP can use a different php.ini from Laragon's Apache.
        if ($verify && PHP_OS_FAMILY === 'Windows' && app()->environment('local')
            && ! ini_get('curl.cainfo') && ! ini_get('openssl.cafile')) {
            $root = dirname(base_path(), 2);
            $bundle = $root.'/etc/ssl/cacert.pem';
            if (is_file($root.'/laragon.exe') && is_file($bundle)) {
                return $bundle;
            }
        }

        return $verify;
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

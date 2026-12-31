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

    public function setWebhook(string $url, string $secret): array
    {
        return $this->request('setWebhook', [
            'url' => $url,
            'secret_token' => $secret,
            'allowed_updates' => ['message'],
            'drop_pending_updates' => false,
        ]);
    }

    public function getWebhookInfo(): array
    {
        return $this->request('getWebhookInfo', []);
    }

    public function deleteWebhook(): array
    {
        return $this->request('deleteWebhook', ['drop_pending_updates' => false]);
    }

    public function getUpdates(?int $offset = null): array
    {
        return $this->request('getUpdates', $offset === null ? [] : ['offset' => $offset]);
    }

    public function sendMessage(int|string|null $chatId, string $message): array
    {
        if (empty(trim((string) $chatId))) {
            return ['ok' => false, 'error' => 'missing_chat'];
        }

        return $this->request('sendMessage', [
            'chat_id' => $chatId,
            'text' => $message,
        ]);
    }

    private function request(string $action, array $data): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'error' => 'configuration'];
        }

        try {
            $token = trim(config('services.telegram.bot_token'));
            $url = "https://api.telegram.org/bot{$token}/{$action}";
            $client = Http::timeout(10)
                ->connectTimeout(5)
                ->withoutRedirecting()
                ->withOptions(['verify' => $this->certificateVerification()]);

            $response = in_array($action, ['getUpdates', 'getWebhookInfo'], true)
                ? $client->get($url, $data)
                : $client->post($url, $data);

            $result = $response->json('result');
            $valid = in_array($action, ['setWebhook', 'deleteWebhook'], true) ? $result === true : is_array($result);
            if (! $response->successful() || $response->json('ok') !== true || ! $valid) {
                $error = match ($response->status()) {
                    401 => 'unauthorized',
                    409 => 'conflict',
                    429 => 'rate_limit',
                    default => 'api',
                };
                $this->logFailure($action, $error, $response->status());

                // An explicit rejection is safe to retry. Delivery after a timeout or server error is uncertain.
                if ($action === 'sendMessage' && $response->json('ok') === false
                    && ($response->successful() || $response->clientError()) && $response->status() !== 408) {
                    return ['ok' => false, 'error' => $error, 'rejected' => true];
                }

                return ['ok' => false, 'error' => $error];
            }

            return ['ok' => true, 'result' => $result];
        } catch (ConnectionException $exception) {
            $this->logFailure($action, 'connection');

            return ['ok' => false, 'error' => 'connection'];
        } catch (Throwable $exception) {
            $errno = $exception instanceof RequestException ? ($exception->getHandlerContext()['errno'] ?? null) : null;
            $error = in_array($errno, [60, 77], true) ? 'certificate' : 'unexpected';
            $this->logFailure($action, $error);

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

    private function logFailure(string $action, string $type, ?int $status = null): void
    {
        try {
            // HTTP exceptions and response bodies can contain the bot token.
            Log::warning('Telegram request failed.', [
                'action' => $action,
                'type' => $type,
                'http_status' => $status,
            ]);
        } catch (Throwable $exception) {
            // A logging failure must not interrupt Telegram error handling.
        }
    }
}

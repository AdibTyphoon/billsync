<?php

namespace App\Console\Commands;

use App\Services\TelegramService;
use Illuminate\Console\Command;
use Symfony\Component\Console\Output\OutputInterface;

class TelegramWebhookCommand extends Command
{
    protected $signature = 'telegram:webhook {action : set|info|delete} {--url=}';

    protected $description = 'Register, inspect or remove the Telegram webhook';

    public function handle(TelegramService $telegram): int
    {
        $action = $this->argument('action');
        if (! in_array($action, ['set', 'info', 'delete'], true)) {
            $this->error('Choose set, info or delete.');

            return self::INVALID;
        }

        if (! $telegram->isConfigured()) {
            $this->error('Configure TELEGRAM_BOT_TOKEN first.');

            return self::FAILURE;
        }

        if ($action === 'set') {
            $secret = config('services.telegram.webhook_secret');
            if (! is_string($secret) || ! preg_match('/\A[A-Za-z0-9_-]{1,256}\z/', $secret)) {
                $this->error('TELEGRAM_WEBHOOK_SECRET must contain 1 to 256 letters, digits, underscores or hyphens.');

                return self::FAILURE;
            }

            $url = $this->option('url') ?? rtrim(config('app.url'), '/').'/api/telegram/webhook';
            if (! filter_var($url, FILTER_VALIDATE_URL) || ! str_starts_with($url, 'https://')
                || array_intersect(['user', 'pass', 'query', 'fragment'], array_keys(parse_url($url)))) {
                $this->error('Use a public HTTPS URL without credentials, query parameters or a fragment.');

                return self::FAILURE;
            }

            $response = $telegram->setWebhook($url, $secret);
        } else {
            $response = $action === 'info' ? $telegram->getWebhookInfo() : $telegram->deleteWebhook();
        }

        if (! $response['ok']) {
            $this->error("Telegram webhook {$action} failed ({$response['error']}).");

            return self::FAILURE;
        }

        if ($action === 'info') {
            $info = $response['result'];
            foreach (['url', 'pending_update_count', 'last_error_date', 'last_error_message'] as $field) {
                $value = $info[$field] ?? null;
                $text = is_string($value) || is_int($value) ? $this->redact((string) $value) : '';
                $this->output->writeln($field.': '.($text === '' ? '(none)' : $text), OutputInterface::OUTPUT_RAW);
            }
        } elseif ($action === 'set') {
            $this->info('Telegram webhook registered. Ensure TELEGRAM_WEBHOOK_ENABLED=true on the web service.');
        } else {
            $this->info('Telegram webhook removed. Set TELEGRAM_WEBHOOK_ENABLED=false to resume polling.');
        }

        return self::SUCCESS;
    }

    private function redact(string $value): string
    {
        // Telegram can return a previous webhook URL or echo it in an error.
        $secrets = [];
        foreach (['bot_token', 'webhook_secret'] as $key) {
            $secret = trim((string) config("services.telegram.{$key}"));
            if ($secret !== '') {
                $secrets[$secret] = '[redacted]';
            }
        }

        $value = strtr(rawurldecode($value), $secrets);

        return preg_replace([
            '~(?<=://)[^/\s]+@~',
            '~[?#]\S+~',
            '~\d+:[A-Za-z0-9_-]{20,}|[A-Za-z0-9_-]{64,}~',
            '~[[:cntrl:]]~',
        ], '[redacted]', $value);
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\TelegramService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

class TelegramController extends Controller
{
    public function beginLink(TelegramService $telegram)
    {
        $user = Auth::user();
        $username = config('services.telegram.bot_username');

        if (! $user || ! $telegram->isConfigured() || ! is_string($username)
            || ! preg_match('/\A[A-Za-z0-9_]{5,32}\z/', $username)) {
            return to_route('profile.edit')->withFragment('telegram-feedback')->with('error', 'Telegram linking is unavailable. Please contact the administrator.');
        }

        // Telegram start payloads allow up to 64 URL-safe characters.
        $token = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
        $user->telegram_link_token_hash = hash('sha256', $token);
        $user->telegram_link_expires_at = now()->addMinutes(15);
        $user->save();

        return redirect()->away('https://t.me/'.$username.'?start='.$token);
    }

    public function sync(TelegramService $telegram)
    {
        $user = Auth::user();

        if (! $user || ! $telegram->isConfigured()) {
            return to_route('profile.edit')->withFragment('telegram-feedback')->with('error', 'Telegram linking is unavailable. Please contact the administrator.');
        }

        if (! $user->telegram_link_token_hash || ! $user->telegram_link_expires_at?->isFuture()) {
            if ($user->telegram_link_verified_at && ! $user->telegram_link_token_hash) {
                return to_route('profile.edit')->withFragment('telegram-feedback')->with('success', 'Telegram is already linked.');
            }

            return to_route('profile.edit')->withFragment('telegram-feedback')->with('error', 'Please open the bot again to start a new linking session.');
        }

        try {
            // Process all pending users before acknowledging updates to Telegram.
            // A shared lock prevents concurrent pollers from advancing the offset.
            $error = Cache::lock('billsync_telegram_updates', 90)->block(3, function () use ($telegram, $user) {
                $offset = Cache::get('billsync_telegram_update_offset');

                for ($page = 0; $page < 5; $page++) {
                    $result = $telegram->getUpdates($user->getAuthIdentifier(), is_numeric($offset) ? (int) $offset : null);
                    if (! $result['ok']) {
                        return $result['error'];
                    }

                    $updates = $result['result'];
                    foreach ($updates as $update) {
                        if (! isset($update['update_id']) || ! is_int($update['update_id'])) {
                            continue;
                        }

                        $this->consumeLinkUpdate($update);
                        $offset = max((int) $offset, $update['update_id'] + 1);
                    }

                    if ($updates !== [] && $offset !== null) {
                        // Telegram retains updates for at most 24 hours.
                        Cache::put('billsync_telegram_update_offset', $offset, now()->addHours(24));
                    }

                    if (count($updates) < 100) {
                        break;
                    }
                }

                return null;
            });
        } catch (\Throwable $exception) {
            return to_route('profile.edit')->withFragment('telegram-feedback')->with('error', 'Telegram linking is temporarily unavailable. Please try again.');
        }

        $user->refresh();
        if (! $user->telegram_link_token_hash && $user->telegram_link_verified_at) {
            return to_route('profile.edit')->withFragment('telegram-feedback')->with('success', 'Telegram connected! Tap Send test message to verify delivery.');
        }

        if ($error !== null) {
            return $this->failureResponse($error, 'Telegram could not retrieve updates. Please try again later.');
        }

        return to_route('profile.edit')->withFragment('telegram-feedback')->with('error', 'No matching Start message yet. Use the latest link from this page, tap Start in Telegram, then return here and select Verify connection.');
    }

    private function consumeLinkUpdate(array $update): void
    {
        $text = $update['message']['text'] ?? null;
        $chatId = $update['message']['chat']['id'] ?? null;
        $senderId = $update['message']['from']['id'] ?? null;
        $chatType = $update['message']['chat']['type'] ?? null;

        if (! is_string($text) || ! preg_match('/\A\/start ([A-Za-z0-9_-]{64})\z/', trim($text), $match)
            || $chatType !== 'private' || (! is_int($chatId) && ! is_string($chatId))
            || (! is_int($senderId) && ! is_string($senderId))
            || ! ctype_digit((string) $chatId) || (string) $chatId !== (string) $senderId) {
            return;
        }

        // The conditional update consumes each token once, even with concurrent requests.
        User::where('telegram_link_token_hash', hash('sha256', $match[1]))
            ->where('telegram_link_expires_at', '>', now())
            ->update([
                'telegram_chat_id' => (string) $chatId,
                'telegram_link_verified_at' => now(),
                'telegram_link_token_hash' => null,
                'telegram_link_expires_at' => null,
            ]);
    }

    public function testMessage(TelegramService $telegram)
    {
        $user = Auth::user();

        if (! $user) {
            return to_route('profile.edit')->withFragment('telegram-feedback')->with('error', 'Please sign in to send a test message.');
        }

        if (! $telegram->isConfigured()) {
            return to_route('profile.edit')->withFragment('telegram-feedback')->with('error', 'Telegram is not configured. Please contact the administrator.');
        }

        if (empty(trim((string) $user->telegram_chat_id)) || ! $user->telegram_link_verified_at) {
            return to_route('profile.edit')->withFragment('telegram-feedback')->with('error', 'Please link your Telegram chat before sending a test message.');
        }

        $message = "\u{1F389} Success! BillSync is now officially connected to your Telegram, {$user->name}.\n\nYou will start receiving bill due date notifications right here.";
        $result = $telegram->sendMessage($user->telegram_chat_id, $message, $user->getAuthIdentifier());

        if (! $result['ok']) {
            return $this->failureResponse($result['error'], 'Telegram could not send the message. Please check your linked chat and try again.');
        }

        return to_route('profile.edit')->withFragment('telegram-feedback')->with('success', 'Test message sent! Check your Telegram app.');
    }

    private function failureResponse(string $error, string $fallback)
    {
        $message = match ($error) {
            'connection' => 'BillSync could not reach Telegram. Please try again in a moment.',
            'certificate' => 'BillSync could not verify the Telegram server certificate. Please check the PHP CA certificate bundle.',
            'unauthorized' => 'Telegram rejected the bot credentials. Please check the configured bot token.',
            'conflict' => 'Telegram reported a conflict. Check for an active webhook or another bot process reading updates.',
            'rate_limit' => 'Telegram is limiting requests. Wait a moment before trying again.',
            'configuration' => 'Telegram is not configured. Please contact the administrator.',
            'missing_chat' => 'Please link your Telegram chat before sending a test message.',
            default => $fallback,
        };

        return to_route('profile.edit')->withFragment('telegram-feedback')->with('error', $message);
    }
}

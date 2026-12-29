<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\TelegramService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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

    public function webhook(Request $request, TelegramService $telegram): JsonResponse
    {
        $secret = config('services.telegram.webhook_secret');
        $provided = $request->header('X-Telegram-Bot-Api-Secret-Token');

        if (! is_string($secret) || trim($secret) === '' || ! is_string($provided)
            || ! hash_equals($secret, $provided)) {
            return response()->json(['ok' => false], 403);
        }

        if (config('services.telegram.webhook_enabled')) {
            $this->consumeLinkUpdate($request->json()->all(), $telegram);
        }

        return response()->json(['ok' => true]);
    }

    public function sync(TelegramService $telegram)
    {
        $user = Auth::user();

        if ($user && config('services.telegram.webhook_enabled')) {
            // Telegram disables getUpdates while a webhook is registered.
            $user->refresh();
            $response = to_route('profile.edit')->withFragment('telegram-feedback');

            return filled($user->telegram_chat_id) && $user->telegram_link_verified_at
                ? $response->with('success', 'Telegram is connected!')
                : $response->with('error', "Not connected yet. Tap Start in Telegram and wait for the bot's reply, then check again.");
        }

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
            $error = Cache::lock('billsync_telegram_updates', 90)->block(3, function () use ($telegram) {
                $offset = Cache::get('billsync_telegram_update_offset');

                for ($page = 0; $page < 5; $page++) {
                    $result = $telegram->getUpdates(is_numeric($offset) ? (int) $offset : null);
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

    // Only webhook delivery sends a reply. Local polling consumes tokens silently.
    private function consumeLinkUpdate(array $update, ?TelegramService $replyBot = null): void
    {
        $text = $update['message']['text'] ?? null;
        $chatId = $update['message']['chat']['id'] ?? null;
        $senderId = $update['message']['from']['id'] ?? null;
        $chatType = $update['message']['chat']['type'] ?? null;

        if (! is_string($text) || ! preg_match('/\A\/start(?:\s|\z)/', trim($text))
            || $chatType !== 'private' || (! is_int($chatId) && ! is_string($chatId))
            || (! is_int($senderId) && ! is_string($senderId))
            || ! preg_match('/\A[1-9][0-9]{0,15}\z/', (string) $chatId) || (string) $chatId !== (string) $senderId) {
            return;
        }

        $text = trim($text);
        if ($text === '/start') {
            if ($replyBot) {
                $linked = User::where('telegram_chat_id', (string) $chatId)
                    ->whereNotNull('telegram_link_verified_at')->exists();
                $replyBot->sendMessage($chatId, $linked
                    ? 'Your Telegram is already connected to BillSync. You can manage notifications in your Profile page.'
                    : "Please connect your account from the BillSync Profile page using 'Open Telegram & click Start'.");
            }

            return;
        }

        $linked = preg_match('/\A\/start ([A-Za-z0-9_-]{64})\z/', $text, $match)
            && $this->consumeToken($match[1], (string) $chatId);

        $replyBot?->sendMessage($chatId, $linked
            ? 'BillSync connected! Your account is now linked and you will receive billing alerts here.'
            : 'This link has expired or is invalid. Please return to BillSync Profile and tap Open Telegram & click Start again.');
    }

    private function consumeToken(string $token, string $chatId): bool
    {
        // The conditional update consumes each token once, even with concurrent requests.
        return User::where('telegram_link_token_hash', hash('sha256', $token))
            ->where('telegram_link_expires_at', '>', now())
            ->update([
                'telegram_chat_id' => $chatId,
                'telegram_link_verified_at' => now(),
                'telegram_link_token_hash' => null,
                'telegram_link_expires_at' => null,
            ]) === 1;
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
        $result = $telegram->sendMessage($user->telegram_chat_id, $message);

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

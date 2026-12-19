<?php

namespace App\Http\Controllers;

use App\Services\TelegramService;
use Illuminate\Support\Facades\Auth;

class TelegramController extends Controller
{
    public function sync(TelegramService $telegram)
    {
        $user = Auth::user();

        if (! $user) {
            return back()->with('error', 'Please sign in to link Telegram.');
        }

        if (! $telegram->isConfigured()) {
            return back()->with('error', 'Telegram is not configured. Please contact the administrator.');
        }

        // Sync must work before a chat ID has been linked.
        $result = $telegram->getUpdates($user->getAuthIdentifier());

        if (! $result['ok']) {
            return $this->failureResponse($result['error'], 'Telegram could not retrieve updates. Please try again later.');
        }

        foreach ($result['result'] as $update) {
            $text = $update['message']['text'] ?? null;
            $chatId = $update['message']['chat']['id'] ?? null;

            if (is_string($text) && trim($text) === '/start '.$user->getAuthIdentifier()
                && (is_int($chatId) || is_string($chatId)) && ! empty(trim((string) $chatId))) {
                $user->telegram_chat_id = $chatId;
                $user->save();

                return back()->with('success', 'Telegram successfully linked!');
            }
        }

        return back()->with('error', 'Please click START in Telegram first before clicking Sync.');
    }

    public function testMessage(TelegramService $telegram)
    {
        $user = Auth::user();

        if (! $user) {
            return back()->with('error', 'Please sign in to send a test message.');
        }

        if (! $telegram->isConfigured()) {
            return back()->with('error', 'Telegram is not configured. Please contact the administrator.');
        }

        if (empty(trim((string) $user->telegram_chat_id))) {
            return back()->with('error', 'Please link your Telegram chat before sending a test message.');
        }

        $message = "🎉 Success! BillSync is now officially connected to your Telegram, {$user->name}.\n\nYou will start receiving bill due date notifications right here.";
        $result = $telegram->sendMessage($user->telegram_chat_id, $message, $user->getAuthIdentifier());

        if (! $result['ok']) {
            return $this->failureResponse($result['error'], 'Telegram could not send the message. Please check your linked chat and try again.');
        }

        return back()->with('success', 'Test message successfully sent to Telegram!');
    }

    private function failureResponse(string $error, string $fallback)
    {
        $message = match ($error) {
            'connection' => 'Unable to reach Telegram server from this hosting environment right now. Please try again later.',
            'configuration' => 'Telegram is not configured. Please contact the administrator.',
            'missing_chat' => 'Please link your Telegram chat before sending a test message.',
            default => $fallback,
        };

        return back()->with('error', $message);
    }
}

<?php

namespace App\Services;

use App\Models\Bill;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;
use Webklex\IMAP\Facades\Client;

class BillSyncService
{
    public function __construct(private EmailParserService $parser)
    {
    }

    public function isConfigured(): bool
    {
        $account = config('imap.accounts.default', []);
        $host = trim((string) ($account['host'] ?? ''));
        $username = trim((string) ($account['username'] ?? ''));
        $password = trim((string) ($account['password'] ?? ''));

        return $host !== '' && $username !== '' && $username !== 'root@example.com' && $password !== '';
    }

    public function isMailboxOwner(User $user): bool
    {
        $owner = config('imap.sync_user_id');

        return (is_int($owner) || is_string($owner)) && ctype_digit((string) $owner)
            && (int) $owner > 0 && (string) (int) $owner === (string) $user->getKey();
    }

    /**
     * Sync the configured mailbox for this user's active biller subscriptions.
     *
     * @return array{status: string, new_count: int, skipped_count: int}
     */
    public function syncForUser(User $user): array
    {
        $summary = ['status' => 'success', 'new_count' => 0, 'skipped_count' => 0];
        if (! $this->isMailboxOwner($user)) {
            $summary['status'] = 'restricted';

            return $summary;
        }

        $client = null;

        try {
            $activeBillerIds = DB::table('user_billers')
                ->where('user_id', $user->getKey())
                ->where('status', 'active')
                ->pluck('biller_id')
                ->all();

            if (empty($activeBillerIds)) {
                $summary['status'] = 'no_subscriptions';

                return $summary;
            }

            if (! $this->isConfigured()) {
                $summary['status'] = 'unconfigured';

                return $summary;
            }

            $client = Client::account('default');
            $client->connect();
            $folder = $client->getFolder('INBOX');
            $since = now()->subDays(7)->format('d-M-Y');

            $appleMessages = $folder->query()->since($since)->whereSubject('Apple')->get();
            $tnbMessages = $folder->query()->since($since)->whereSubject('TNB')->get();
            $unifiMessages = $folder->query()->since($since)->whereSubject('Unifi')->get();
            $messages = $appleMessages->merge($tnbMessages)->merge($unifiMessages);

            foreach ($messages as $message) {
                try {
                    $subject = mb_decode_mimeheader((string) $message->getSubject());
                    $senderEmail = $message->getFrom()[0]->mail ?? '';
                    $data = null;
                    $billerId = null;

                    if (str_contains(strtolower($senderEmail), 'tnb.com.my') || str_contains(strtolower($subject), 'tnb')) {
                        $billerId = 1;
                        if ($message->hasAttachments()) {
                            foreach ($message->getAttachments() as $attachment) {
                                if (strtolower($attachment->getExtension()) === 'pdf') {
                                    $data = $this->parser->parseTnbEmail($attachment->getContent());
                                    break;
                                }
                            }
                        }

                        $data ??= $this->parser->parseTnbEmail((string) $message->getTextBody());
                    } elseif (str_contains(strtolower($senderEmail), 'apple.com') || str_contains(strtolower($subject), 'apple')) {
                        $html = $message->getHTMLBody();
                        $cleanHtml = html_entity_decode(strip_tags(str_replace(
                            ['<br>', '<br/>', '</div>', '</p>', '</td>', '</tr>'], " \n ", $html
                        )));
                        $body = $cleanHtml." \n ".$message->getTextBody();
                        $bodyLower = strtolower($body);

                        if (str_contains($bodyLower, 'icloud')) {
                            $billerId = 4;
                            $data = $this->parser->parseAppleMusicEmail($body);
                        } elseif (str_contains($bodyLower, 'apple music')) {
                            $billerId = 2;
                            $data = $this->parser->parseAppleMusicEmail($body);
                        }
                    } elseif (str_contains(strtolower($senderEmail), 'unifi.com.my') || str_contains(strtolower($subject), 'unifi')) {
                        $billerId = 3;
                        if ($message->hasAttachments()) {
                            foreach ($message->getAttachments() as $attachment) {
                                if (strtolower($attachment->getExtension()) === 'pdf') {
                                    $data = $this->parser->parseUnifiEmail($attachment->getContent());
                                    break;
                                }
                            }
                        }

                        $data ??= $this->parser->parseUnifiEmail((string) $message->getTextBody());
                    }
                } catch (Throwable $exception) {
                    $summary['skipped_count']++;
                    $this->logFailure($user->getKey(), $exception);
                    continue;
                }

                if (! $data || ! isset($data['amount']) || $data['amount'] <= 0 || ! $billerId || ! in_array($billerId, $activeBillerIds)) {
                    $summary['skipped_count']++;
                    continue;
                }

                // Keep the existing user, biller, amount and due-date deduplication key.
                $bill = Bill::firstOrCreate([
                    'user_id' => $user->getKey(),
                    'biller_id' => $billerId,
                    'amount' => $data['amount'],
                    'due_date' => $data['due_date'] ?? null,
                ], [
                    'tajuk_emel' => $subject,
                    'payment_status' => $data['status'] ?? 'unpaid',
                    'paid_at' => ($data['status'] ?? 'unpaid') === 'paid' ? now() : null,
                ]);

                $summary[$bill->wasRecentlyCreated ? 'new_count' : 'skipped_count']++;
            }
        } catch (Throwable $exception) {
            $summary['status'] = 'failed';
            $this->logFailure($user->getKey(), $exception);
        } finally {
            if ($client !== null) {
                try {
                    $client->disconnect();
                } catch (Throwable $exception) {
                    $this->logFailure($user->getKey(), $exception);
                }
            }
        }

        return $summary;
    }

    private function logFailure(int|string $userId, Throwable $exception): void
    {
        try {
            // Exception messages can contain connection credentials.
            Log::warning('Bill email sync failed.', [
                'user_id' => $userId,
                'exception_type' => get_class($exception),
            ]);
        } catch (Throwable $loggingException) {
            // Preserve the sync summary even if logging is unavailable.
        }
    }
}

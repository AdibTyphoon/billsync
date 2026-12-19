<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\BillSyncService;
use App\Services\CronRunStatus;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncEmails extends Command
{
    protected $signature = 'billsync:sync-emails {--user= : Sync only the specified user ID}';

    protected $description = 'Sync bills from the configured IMAP mailbox for active subscribers';

    public function handle(BillSyncService $sync, CronRunStatus $cron): int
    {
        $userId = $this->option('user');
        if ($userId !== null && (! ctype_digit((string) $userId) || (int) $userId < 1)) {
            $this->error('The --user option must be a positive user ID.');

            return self::FAILURE;
        }

        if (! $sync->isConfigured()) {
            $this->error('IMAP is not configured. Check the default account settings.');

            return self::FAILURE;
        }

        $users = User::query();
        $mailboxOwner = null;
        if ($userId !== null) {
            $users->where('user_id', $userId);
        } else {
            $users->whereExists(function ($query) {
                $query->selectRaw('1')
                    ->from('user_billers')
                    ->whereColumn('user_billers.user_id', 'users.user_id')
                    ->where('user_billers.status', 'active');
            });

            $mailboxOwner = config('imap.sync_user_id');
            if ($mailboxOwner !== null && $mailboxOwner !== '') {
                if (! ctype_digit((string) $mailboxOwner) || (int) $mailboxOwner < 1) {
                    $this->error('IMAP_SYNC_USER_ID must be a positive user ID.');

                    return self::FAILURE;
                }
                $users->where('user_id', $mailboxOwner);
            } elseif ((clone $users)->count() > 1) {
                $this->error('Multiple users have active subscriptions. Set IMAP_SYNC_USER_ID to the owner of the configured mailbox.');

                return self::FAILURE;
            }
        }

        $processed = $created = $skipped = $failures = 0;
        $users->chunkById(100, function ($batch) use ($sync, &$processed, &$created, &$skipped, &$failures) {
            foreach ($batch as $user) {
                $processed++;
                try {
                    $result = $sync->syncForUser($user);
                    $created += $result['new_count'];
                    $skipped += $result['skipped_count'];
                    if ($result['status'] !== 'success' && $result['status'] !== 'no_subscriptions') {
                        $failures++;
                    }
                    $this->line("User {$user->getKey()}: {$result['status']}, {$result['new_count']} new, {$result['skipped_count']} skipped.");
                } catch (Throwable $exception) {
                    $failures++;
                    try {
                        Log::warning('Scheduled bill sync failed for a user.', [
                            'user_id' => $user->getKey(),
                            'exception_type' => get_class($exception),
                        ]);
                    } catch (Throwable $loggingException) {
                        // Continue with the remaining users if logging is unavailable.
                    }
                    $this->warn("User {$user->getKey()}: sync failed.");
                }
            }
        }, 'user_id');

        if ($processed === 0 && ($userId !== null || ($mailboxOwner !== null && $mailboxOwner !== ''))) {
            $this->error($userId !== null
                ? 'User not found.'
                : 'Configured mailbox owner was not found or has no active subscriptions.');

            return self::FAILURE;
        }

        $this->info("Sync finished. Users: {$processed}, new bills: {$created}, skipped: {$skipped}, failures: {$failures}.");
        if ($failures > 0) {
            return self::FAILURE;
        }

        $cron->recordSuccess();

        return self::SUCCESS;
    }
}

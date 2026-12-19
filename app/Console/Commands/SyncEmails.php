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

        $mailboxOwner = config('imap.sync_user_id');
        if ((! is_int($mailboxOwner) && ! is_string($mailboxOwner))
            || ! ctype_digit((string) $mailboxOwner) || (int) $mailboxOwner < 1) {
            $this->error('Set IMAP_SYNC_USER_ID to the owner of the configured mailbox.');

            return self::FAILURE;
        }

        if ($userId !== null && (int) $userId !== (int) $mailboxOwner) {
            $this->error('Only the configured mailbox owner can sync this mailbox.');

            return self::FAILURE;
        }

        $users = User::query()->where('user_id', (int) $mailboxOwner);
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

        if ($processed === 0) {
            $this->error('Configured mailbox owner was not found.');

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

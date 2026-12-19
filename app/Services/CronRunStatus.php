<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class CronRunStatus
{
    private const KEY = 'billsync_last_cron_run';

    public function recordSuccess(): void
    {
        try {
            // The file store persists across requests and CLI invocations.
            Cache::store('file')->forever(self::KEY, now()->toIso8601String());
        } catch (Throwable $exception) {
            try {
                Log::warning('Unable to record the BillSync cron completion time.');
            } catch (Throwable $loggingException) {
                // A status display failure should not interrupt the command.
            }
        }
    }

    public function lastRun(): ?Carbon
    {
        try {
            $timestamp = Cache::store('file')->get(self::KEY);

            return is_string($timestamp) ? Carbon::parse($timestamp) : null;
        } catch (Throwable $exception) {
            return null;
        }
    }
}

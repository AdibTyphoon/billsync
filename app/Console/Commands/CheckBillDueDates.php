<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\User;
use App\Services\TelegramService;
use App\Services\CronRunStatus;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class CheckBillDueDates extends Command
{
    // Ini nama command untuk run di terminal nanti
    protected $signature = 'billsync:check-due';
    protected $description = 'Check for outstanding bills and send a Telegram notification 3 days before the due date.';

    public function handle(TelegramService $telegram, CronRunStatus $cron): int
    {
        if (! $telegram->isConfigured()) {
            $this->error('Telegram is not configured.');

            return self::FAILURE;
        }

        $targetDate = Carbon::now()->addDays(3)->endOfDay();
        $dayStart = now()->startOfDay();

        // Cari semua pengguna yang sudah menautkan Telegram
        $users = User::whereNotNull('telegram_chat_id')->whereNotNull('telegram_link_verified_at')->get();
        $count = 0;
        $failures = 0;

        foreach ($users as $user) {
            if (trim((string) $user->telegram_chat_id) === '') {
                continue;
            }
            // Tarik tagihan yang belum dibayar berdasarkan kolom 'payment_status' = 'unpaid'
            // NOTA: Pastikan model User memiliki fungsi relationship bills()
            $dueBills = $user->bills()->where('payment_status', 'unpaid')
                             ->where('due_date', '<=', $targetDate)
                             ->get();

            if ($dueBills->isEmpty()) {
                continue;
            }

            // Claim each bill before sending so concurrent runs cannot send it twice.
            $claimedAt = now();
            $dueBills = $dueBills->filter(function ($bill) use ($user, $dayStart, $targetDate, $claimedAt) {
                return DB::table('bills')
                    ->where('bill_id', $bill->getKey())
                    ->where('user_id', $user->getKey())
                    ->where('payment_status', 'unpaid')
                    ->where('due_date', '<=', $targetDate)
                    ->where(function ($query) use ($dayStart) {
                        $query->whereNull('last_reminded_at')->orWhere('last_reminded_at', '<', $dayStart);
                    })
                    ->update(['last_reminded_at' => $claimedAt]) === 1;
            });

            if ($dueBills->isEmpty()) {
                continue;
            }

            // Format pesan peringatan 
            $message = "⚠️ *BILLSYNC REMINDER* ⚠️\n\nHi {$user->name}, you have upcoming bills due in 3 days or less:\n\n";

            foreach ($dueBills as $bill) {
                $amount = number_format($bill->amount, 2);
                $date = Carbon::parse($bill->due_date)->format('d M Y');
                
                // Menggunakan tajuk_emel sebagai nama pengenal tagihan
                $title = $bill->tajuk_emel ?? 'Unknown Bill';
                
                $message .= "🏢 Bill: {$title}\n💰 Amount: RM {$amount}\n📅 Due Date: {$date}\n\n";
            }

            $message .= "Please make your payment soon. Ignore this message if you have already paid.";

            $result = $telegram->sendMessage($user->telegram_chat_id, $message);
            if ($result['ok']) {
                $count++;
            } else {
                $failures++;
                if ($result['rejected'] ?? false) {
                    // Restore only this attempt's claims, preserving any later reminder.
                    foreach ($dueBills as $bill) {
                        DB::table('bills')
                            ->where('bill_id', $bill->getKey())
                            ->where('user_id', $user->getKey())
                            ->where('last_reminded_at', $claimedAt)
                            ->update(['last_reminded_at' => $bill->last_reminded_at]);
                    }
                }

                if ($result['error'] === 'connection') {
                    $this->warn("Telegram is unreachable. Sent {$count} notifications before stopping.");

                    return self::FAILURE;
                }
            }
        }

        $this->info("Notifications sent to {$count} users.");
        if ($failures > 0) {
            $this->warn("Failed to send {$failures} notifications.");
        }

        if ($failures > 0) {
            return self::FAILURE;
        }

        $cron->recordSuccess();

        return self::SUCCESS;
    }
}

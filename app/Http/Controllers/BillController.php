<?php

namespace App\Http\Controllers;

use App\Models\Bill;
use App\Services\BillSyncService;
use Illuminate\Support\Facades\Auth;

class BillController extends Controller
{
    public function ekstrakDanSimpan(BillSyncService $sync)
    {
        set_time_limit(300);

        $result = $sync->syncForUser(Auth::user());

        if ($result['status'] === 'restricted') {
            return back()->with('error', 'The shared IMAP mailbox is restricted to its configured owner. Please contact the administrator.');
        }

        if ($result['status'] === 'no_subscriptions') {
            return back()->with('info', 'You have no active biller subscriptions to sync yet.');
        }

        if ($result['status'] !== 'success') {
            return back()->with('error', 'Failed to sync bills. Please ensure your internet connection is stable and try again shortly.');
        }

        $count = $result['new_count'];
        if ($count > 0) {
            $billWord = $count === 1 ? 'bill' : 'bills';

            return back()->with('success', "Sync complete — {$count} new {$billWord} added to your dashboard.");
        }

        return back()->with('info', 'Your dashboard is already up to date. No new bills found.');
    }

    public function markAsPaid($id)
    {
        $bill = Bill::where('bill_id', $id)
            ->where('user_id', Auth::id())
            ->firstOrFail();

        if ($bill->payment_status === 'paid') {
            return back()->with('info', 'This bill is already paid.');
        }

        $bill->payment_status = 'paid';
        $bill->paid_at = now();
        $bill->save();

        return back()->with('success', 'Bill status successfully changed to Paid.');
    }
}

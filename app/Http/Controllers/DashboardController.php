<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Bill; 
use Carbon\Carbon; // Tambah fungsi masa/tarikh

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $currentMonth = Carbon::now()->format('Y-m');
        $requestedMonth = $request->query('month');
        $selectedMonth = $currentMonth;

        if (is_string($requestedMonth) && ($requestedMonth === 'all' ||
            (preg_match('/\A[1-9]\d{3}-(0[1-9]|1[0-2])\z/', $requestedMonth) && substr($requestedMonth, 0, 4) !== '9999'))) {
            $selectedMonth = $requestedMonth;
        }

        $start = $selectedMonth === 'all' ? null : Carbon::createFromFormat('!Y-m', $selectedMonth);
        $end = $start?->copy()->addMonthNoOverflow();
        $periodLabel = $start ? $start->format('F Y') : 'All Months';

        $userBills = Bill::query()->where('user_id', $request->user()->getAuthIdentifier());
        $billQuery = (clone $userBills)->with('biller');

        if ($start) {
            $billQuery->where(function ($query) use ($start, $end) {
                $query->where(function ($query) use ($start, $end) {
                    $query->where('due_date', '>=', $start->toDateString())
                        ->where('due_date', '<', $end->toDateString());
                })->orWhere(function ($query) use ($start, $end) {
                    $query->whereNull('due_date')
                        ->where('created_at', '>=', $start)
                        ->where('created_at', '<', $end);
                });
            });
        }

        $bills = $billQuery
            ->orderByRaw("CASE WHEN payment_status = 'unpaid' THEN 0 ELSE 1 END")
            ->orderByRaw('COALESCE(due_date, created_at) ASC')
            ->orderByDesc('created_at')
            ->get();

        $unpaidBills = $bills->where('payment_status', 'unpaid');
        $totalOutstanding = $unpaidBills->sum('amount');

        // Payments belong to the month they were made, regardless of the due date.
        $paidQuery = (clone $userBills)->where('payment_status', 'paid');
        if ($start) {
            $paidQuery->where('paid_at', '>=', $start)->where('paid_at', '<', $end);
        }
        $totalPaid = $paidQuery->sum('amount');

        $chartLabels = [];
        $chartValues = [];
        foreach ($unpaidBills->groupBy('biller_id') as $group) {
            $chartLabels[] = $group->first()->biller->biller_name ?? 'Unknown';
            $chartValues[] = $group->sum('amount');
        }

        return view('dashboard', compact(
            'bills', 'totalOutstanding', 'totalPaid', 'chartLabels', 'chartValues',
            'selectedMonth', 'currentMonth', 'periodLabel'
        ));
    }

    public function monitoredBillers()
    {
        $billers = \App\Models\Biller::all();
        return view('monitored-billers', compact('billers'));
    }

    public function adminPortal()
    {
        // Admin (User ID 1) yang boleh masuk
        if (auth()->id() != 1) {
            abort(403, 'Access Denied. You are not an administrator.');
        }

        // 1. Kira jumlah pengguna sebenar dari pangkalan data
        $totalActiveUsers = \App\Models\User::count();
        
        // 2. Data statik untuk success rate
        $parsingSuccessRate = '99.1';

        return view('admin-portal', compact('totalActiveUsers', 'parsingSuccessRate'));
    }
}

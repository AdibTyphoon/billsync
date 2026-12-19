<x-app-layout>
    @php
        $unpaidBills = $bills->where('payment_status', 'unpaid');
        $scheduledBills = $unpaidBills->filter(fn ($bill) => $bill->due_date !== null)->sortBy('due_date')->take(5);
        $chartColors = ['#4f46e5', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6', '#0ea5e9'];
    @endphp

    <div class="min-w-0 bg-slate-50 py-7 sm:py-10">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            @foreach (['success' => 'emerald', 'info' => 'blue', 'error' => 'rose'] as $messageType => $color)
                @if (session($messageType))
                    <div role="{{ $messageType === 'error' ? 'alert' : 'status' }}"
                         class="mb-5 rounded-xl border px-4 py-3 text-sm font-medium {{ match ($color) {
                             'emerald' => 'border-emerald-200 bg-emerald-50 text-emerald-800',
                             'blue' => 'border-blue-200 bg-blue-50 text-blue-800',
                             default => 'border-rose-200 bg-rose-50 text-rose-800',
                         } }}">
                        {{ session($messageType) }}
                    </div>
                @endif
            @endforeach

            <header class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                <div class="min-w-0">
                    <p class="text-xs font-bold uppercase tracking-[0.16em] text-indigo-600">BillSync dashboard</p>
                    <h1 class="mt-2 break-words text-2xl font-bold tracking-tight text-slate-950 sm:text-3xl">
                        Welcome back, {{ explode(' ', trim(Auth::user()->name))[0] }}
                    </h1>
                    <p class="mt-1 text-sm text-slate-600">Review your bills and payments by month.</p>
                </div>
                <form method="POST" action="{{ url('/baca-emel') }}" onsubmit="showSyncLoading()">
                    @csrf
                    <button type="submit"
                            class="inline-flex min-h-11 shrink-0 items-center justify-center gap-2 rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8 8 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8 8 0 01-15.357-2m15.357 2H15"></path></svg>
                        Sync latest bills
                    </button>
                </form>
            </header>

            <section aria-labelledby="period-heading" class="mb-6 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                    <div>
                        <h2 id="period-heading" class="text-base font-bold text-slate-950">Monthly Bill Filter</h2>
                        <p class="mt-1 text-sm text-slate-600">Viewing <span class="font-semibold text-indigo-700">{{ $periodLabel }}</span></p>
                    </div>
                    <div class="flex min-w-0 flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-end">
                        <form method="GET" action="{{ route('dashboard') }}" class="flex min-w-0 flex-col gap-2 sm:flex-row sm:items-end">
                            <div class="min-w-0">
                                <label for="bill-month" class="mb-1 block text-xs font-semibold text-slate-600">Choose month</label>
                                <input id="bill-month" type="month" name="month" required min="1000-01" max="9998-12"
                                       value="{{ $selectedMonth === 'all' ? '' : $selectedMonth }}"
                                       onchange="if (this.validity.valid && /^\d{4}-\d{2}$/.test(this.value)) this.form.submit()"
                                       class="block min-h-11 w-full min-w-0 rounded-xl border-slate-300 bg-white px-3 py-2 text-base text-slate-900 focus:border-indigo-500 focus:ring-indigo-500 sm:w-auto">
                            </div>
                            <button type="submit" class="min-h-11 rounded-xl border border-slate-200 bg-slate-50 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">Apply</button>
                        </form>
                        <div class="flex flex-wrap gap-2" aria-label="Quick period filters">
                            <a href="{{ route('dashboard', ['month' => $currentMonth]) }}"
                               @if($selectedMonth === $currentMonth) aria-current="true" @endif
                               class="inline-flex min-h-11 items-center justify-center rounded-xl border px-3 py-2 text-sm font-semibold focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 {{ $selectedMonth === $currentMonth ? 'border-indigo-200 bg-indigo-50 text-indigo-700' : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50' }}">Current Month</a>
                            <a href="{{ route('dashboard', ['month' => 'all']) }}"
                               @if($selectedMonth === 'all') aria-current="true" @endif
                               class="inline-flex min-h-11 items-center justify-center rounded-xl border px-3 py-2 text-sm font-semibold focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 {{ $selectedMonth === 'all' ? 'border-indigo-200 bg-indigo-50 text-indigo-700' : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50' }}">All Months</a>
                        </div>
                    </div>
                </div>
            </section>

            <section class="mb-8 grid min-w-0 grid-cols-2 gap-3 md:grid-cols-3 md:gap-5" aria-label="Billing overview for {{ $periodLabel }}">
                <div class="col-span-2 min-w-0 rounded-2xl bg-slate-900 p-5 text-white shadow-sm sm:p-6 md:col-span-1">
                    <p class="text-sm font-medium text-slate-300">Outstanding</p>
                    <p class="mt-3 break-words text-3xl font-bold tracking-tight tabular-nums lg:text-4xl"><span class="text-lg text-slate-400">RM</span> {{ number_format($totalOutstanding, 2) }}</p>
                    <p class="mt-3 text-xs text-slate-300">Unpaid bills · {{ $periodLabel }}</p>
                </div>
                <div class="min-w-0 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6">
                    <p class="text-sm font-medium text-slate-600">Payments received</p>
                    <p class="mt-3 break-words text-xl font-bold tracking-tight text-slate-950 tabular-nums sm:text-3xl"><span class="text-sm text-slate-500">RM</span> {{ number_format($totalPaid, 2) }}</p>
                    <p class="mt-3 text-xs text-slate-600">{{ $selectedMonth === 'all' ? 'All paid bills' : 'By payment date · '.$periodLabel }}</p>
                </div>
                <div class="min-w-0 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6">
                    <p class="text-sm font-medium text-slate-600">Bills detected</p>
                    <p class="mt-3 text-xl font-bold tracking-tight text-slate-950 tabular-nums sm:text-3xl">{{ $bills->count() }}</p>
                    <p class="mt-3 text-xs text-slate-600">{{ $unpaidBills->count() }} unpaid · {{ $periodLabel }}</p>
                </div>
            </section>

            <div class="grid min-w-0 grid-cols-1 items-start gap-6 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                <section class="min-w-0" aria-labelledby="bills-heading">
                    <div class="mb-4 flex flex-col gap-3">
                        <div>
                            <h2 id="bills-heading" class="text-xl font-bold tracking-tight text-slate-950">Bill list</h2>
                            <p class="mt-1 text-sm text-slate-600">Bills for {{ $periodLabel }}. Bills without a due date use their creation date.</p>
                        </div>
                        @if ($bills->isNotEmpty())
                            <div class="flex flex-wrap gap-2" role="group" aria-label="Filter bills by status">
                                @foreach (['all' => 'All', 'unpaid' => 'Unpaid', 'overdue' => 'Overdue', 'paid' => 'Paid'] as $filter => $label)
                                    <button type="button" data-filter="{{ $filter }}" aria-pressed="{{ $filter === 'all' ? 'true' : 'false' }}"
                                            class="bill-filter min-h-10 rounded-full border px-3.5 py-2 text-xs font-semibold focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 {{ $filter === 'all' ? 'border-slate-900 bg-slate-900 text-white' : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-100' }}">
                                        {{ $label }}
                                    </button>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    @if ($bills->isEmpty())
                        <div class="rounded-2xl border border-dashed border-slate-300 bg-white p-6 text-center sm:p-10">
                            <div class="mx-auto flex h-11 w-11 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600">
                                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M7 3h10v18l-2.5-1.5L12 21l-2.5-1.5L7 21V3Zm3 5h4m-4 4h4"></path></svg>
                            </div>
                            <h3 class="mt-4 font-bold text-slate-900">No bills for {{ $periodLabel }}</h3>
                            <p class="mx-auto mt-2 max-w-sm text-sm text-slate-600">Try another period, or sync your email to find new bills.</p>
                            <div class="mt-5 flex flex-wrap justify-center gap-2">
                                @if ($selectedMonth !== 'all')
                                    <a href="{{ route('dashboard', ['month' => 'all']) }}" class="inline-flex min-h-11 items-center rounded-xl border border-slate-200 px-4 text-sm font-semibold text-slate-700 hover:bg-slate-50">View all months</a>
                                @endif
                                <a href="{{ route('monitored-billers') }}" class="inline-flex min-h-11 items-center rounded-xl border border-slate-200 px-4 text-sm font-semibold text-slate-700 hover:bg-slate-50">Choose billers</a>
                            </div>
                        </div>
                    @else
                        <div id="billCards" class="grid min-w-0 grid-cols-1 gap-4 md:grid-cols-2">
                            @foreach ($bills as $bill)
                                @php
                                    $dueDate = $bill->due_date ? \Carbon\Carbon::parse($bill->due_date) : null;
                                    $isUnpaid = $bill->payment_status === 'unpaid';
                                    $isOverdue = $isUnpaid && $dueDate && $dueDate->lt(\Carbon\Carbon::today());
                                    $isDueToday = $isUnpaid && $dueDate && $dueDate->isToday();
                                    $isDueSoon = $isUnpaid && $dueDate && !$isOverdue && !$isDueToday && $dueDate->lte(\Carbon\Carbon::today()->addDays(7));
                                    $statusLabel = $isOverdue ? 'Overdue' : ($isDueToday ? 'Due today' : ($isDueSoon ? 'Due soon' : ($isUnpaid ? 'Unpaid' : 'Paid')));
                                    $statusClass = $isOverdue ? 'bg-rose-50 text-rose-700' : (($isDueToday || $isDueSoon) ? 'bg-amber-50 text-amber-800' : ($isUnpaid ? 'bg-indigo-50 text-indigo-700' : 'bg-emerald-50 text-emerald-700'));
                                @endphp
                                <article class="bill-card flex min-w-0 flex-col rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5"
                                         data-status="{{ $isUnpaid ? 'unpaid' : 'paid' }}" data-overdue="{{ $isOverdue ? 'true' : 'false' }}">
                                    <div class="flex min-w-0 flex-wrap items-start justify-between gap-2">
                                        <div class="min-w-0 flex-1">
                                            <h3 class="break-words text-base font-bold text-slate-950">{{ $bill->biller->biller_name ?? 'Unknown provider' }}</h3>
                                            @if ($bill->tajuk_emel)
                                                <p class="mt-1 break-words text-xs text-slate-600">{{ $bill->tajuk_emel }}</p>
                                            @endif
                                        </div>
                                        <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $statusClass }}">{{ $statusLabel }}</span>
                                    </div>
                                    <div class="mt-5">
                                        <p class="text-xs font-medium text-slate-600">Bill amount</p>
                                        <p class="mt-1 break-words text-2xl font-bold tracking-tight text-slate-950 tabular-nums"><span class="text-sm text-slate-500">RM</span> {{ number_format($bill->amount, 2) }}</p>
                                    </div>
                                    <div class="mt-4 border-t border-slate-100 pt-3">
                                        <p class="text-xs font-medium text-slate-600">Due date</p>
                                        <p class="mt-1 text-sm font-semibold text-slate-900">{{ $dueDate ? $dueDate->format('d M Y') : 'Not specified' }}</p>
                                    </div>
                                    @if ($isUnpaid)
                                        <div class="mt-auto grid grid-cols-1 gap-2 pt-4 min-[380px]:grid-cols-2">
                                            <a href="{{ $bill->payment_url }}" target="_blank" rel="noopener noreferrer"
                                               class="inline-flex min-h-11 items-center justify-center rounded-xl bg-indigo-600 px-3 py-2 text-sm font-semibold text-white hover:bg-indigo-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">Pay bill</a>
                                            <form action="{{ route('bills.mark-as-paid', $bill->bill_id) }}" method="POST">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit" class="min-h-11 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">Mark as paid</button>
                                            </form>
                                        </div>
                                    @endif
                                </article>
                            @endforeach
                        </div>
                        <div id="noBillsForFilter" class="mt-4 hidden rounded-2xl border border-dashed border-slate-300 bg-white p-6 text-center" role="status">
                            <p class="font-semibold text-slate-900">No bills with this status</p>
                            <p class="mt-1 text-sm text-slate-600">Choose another status or month.</p>
                        </div>
                    @endif
                </section>

                <aside class="grid min-w-0 gap-5 sm:grid-cols-2 xl:grid-cols-1" aria-label="Bill insights">
                    <section class="min-w-0 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                        <h2 class="text-lg font-bold tracking-tight text-slate-950">Due dates to review</h2>
                        <p class="mt-1 text-sm text-slate-600">Unpaid bills with a due date in this view.</p>
                        @if ($scheduledBills->isNotEmpty())
                            <ul class="mt-4 divide-y divide-slate-100">
                                @foreach ($scheduledBills as $scheduledBill)
                                    <li class="flex min-w-0 flex-wrap items-center justify-between gap-2 py-3">
                                        <div class="min-w-0">
                                            <p class="break-words text-sm font-semibold text-slate-900">{{ $scheduledBill->biller->biller_name ?? 'Unknown provider' }}</p>
                                            <p class="mt-0.5 text-xs text-slate-600">{{ \Carbon\Carbon::parse($scheduledBill->due_date)->format('d M Y') }}</p>
                                        </div>
                                        <span class="text-sm font-semibold text-slate-800 tabular-nums">RM {{ number_format($scheduledBill->amount, 2) }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        @else
                            <p class="mt-4 rounded-xl bg-slate-50 p-4 text-sm text-slate-600">No unpaid bills with due dates in this view.</p>
                        @endif
                    </section>

                    <section class="min-w-0 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                        <h2 class="text-lg font-bold tracking-tight text-slate-950">Unpaid breakdown</h2>
                        <p class="mt-1 text-sm text-slate-600">Outstanding amounts by provider.</p>
                        @if (count($chartValues) > 0)
                            <div class="relative mt-4 h-48 w-full min-w-0 sm:h-56">
                                <canvas id="expenseChart" role="img" aria-label="Unpaid amounts by provider"></canvas>
                            </div>
                            <ul class="mt-4 divide-y divide-slate-100">
                                @foreach ($chartLabels as $index => $label)
                                    <li class="flex min-w-0 flex-wrap items-center justify-between gap-2 py-2">
                                        <span class="flex min-w-0 items-center gap-2 text-sm text-slate-700">
                                            <span class="h-2.5 w-2.5 shrink-0 rounded-full" style="background-color: {{ $chartColors[$index % count($chartColors)] }}"></span>
                                            <span class="break-words">{{ $label }}</span>
                                        </span>
                                        <span class="text-sm font-semibold text-slate-900 tabular-nums">RM {{ number_format($chartValues[$index], 2) }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        @else
                            <p class="mt-4 rounded-xl bg-slate-50 p-4 text-sm text-slate-600">No outstanding amounts to break down for this period.</p>
                        @endif
                    </section>
                </aside>
            </div>
        </div>
    </div>

    @if (count($chartValues) > 0)
        <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    @endif
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const canvas = document.getElementById('expenseChart');
            if (canvas && typeof Chart !== 'undefined') {
                const labels = @json($chartLabels);
                const colors = @json($chartColors);
                new Chart(canvas, {
                    type: 'doughnut',
                    data: {
                        labels: labels,
                        datasets: [{
                            data: @json($chartValues),
                            backgroundColor: labels.map((_, index) => colors[index % colors.length]),
                            borderColor: '#ffffff',
                            borderWidth: 2
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '68%',
                        plugins: {
                            legend: { display: false },
                            tooltip: { callbacks: { label: context => ' RM ' + Number(context.parsed || 0).toFixed(2) } }
                        }
                    }
                });
            }

            const buttons = document.querySelectorAll('.bill-filter');
            const cards = document.querySelectorAll('.bill-card');
            const empty = document.getElementById('noBillsForFilter');
            buttons.forEach(function (button) {
                button.addEventListener('click', function () {
                    const filter = button.dataset.filter;
                    let visible = 0;
                    buttons.forEach(function (item) {
                        const active = item === button;
                        item.setAttribute('aria-pressed', String(active));
                        item.classList.toggle('border-slate-900', active);
                        item.classList.toggle('bg-slate-900', active);
                        item.classList.toggle('text-white', active);
                        item.classList.toggle('border-slate-200', !active);
                        item.classList.toggle('bg-white', !active);
                        item.classList.toggle('text-slate-700', !active);
                        item.classList.toggle('hover:bg-slate-100', !active);
                    });
                    cards.forEach(function (card) {
                        const matches = filter === 'all' || (filter === 'overdue' ? card.dataset.overdue === 'true' : card.dataset.status === filter);
                        card.classList.toggle('hidden', !matches);
                        if (matches) visible++;
                    });
                    if (empty) empty.classList.toggle('hidden', visible > 0);
                });
            });
        });

        function showSyncLoading() {
            const screen = document.getElementById('syncLoadingScreen');
            if (screen) screen.classList.remove('hidden');
        }
        window.addEventListener('pageshow', function () {
            const screen = document.getElementById('syncLoadingScreen');
            if (screen) screen.classList.add('hidden');
        });
    </script>
    <div id="syncLoadingScreen" role="status" aria-live="polite" class="fixed inset-0 z-[9999] hidden bg-slate-950/90 p-6 text-center text-white">
        <div class="flex h-full flex-col items-center justify-center">
            <div class="h-10 w-10 animate-spin rounded-full border-4 border-white/20 border-t-indigo-400 motion-reduce:animate-none" aria-hidden="true"></div>
            <p class="mt-4 text-lg font-semibold">Syncing your bills</p>
            <p class="mt-1 text-sm text-slate-300">Checking your monitored billers for recent emails.</p>
        </div>
    </div>
</x-app-layout>

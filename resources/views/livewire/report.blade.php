<div class="min-h-screen bg-slate-100 p-6 text-slate-800">
    <div class="mx-auto max-w-7xl">
        @include('livewire.partials.navigation')

        <header class="mb-8 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
            <p class="text-sm uppercase tracking-[0.2em] text-slate-500">Business overview</p>
            <h1 class="mt-1 text-3xl font-bold">Sales Report</h1>
        </header>

        <section class="mb-8 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
            <form wire:submit="applyFilters" class="flex flex-col gap-4 sm:flex-row sm:flex-wrap sm:items-end">
                <div>
                    <label for="report-document-type" class="mb-2 block text-xs font-semibold uppercase tracking-wide text-slate-500">Report</label>
                    <select id="report-document-type" wire:model="documentType" class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2 text-sm outline-none focus:border-indigo-500">
                        <option value="2">Sales</option>
                        <option value="1">Purchases</option>
                    </select>
                </div>
                <div>
                    <label for="report-start-date" class="mb-2 block text-xs font-semibold uppercase tracking-wide text-slate-500">From</label>
                    <input id="report-start-date" type="date" wire:model="startDate" class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2 text-sm outline-none focus:border-indigo-500">
                    @error('startDate') <p class="mt-1 text-sm text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="report-end-date" class="mb-2 block text-xs font-semibold uppercase tracking-wide text-slate-500">To</label>
                    <input id="report-end-date" type="date" wire:model="endDate" class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2 text-sm outline-none focus:border-indigo-500">
                    @error('endDate') <p class="mt-1 text-sm text-rose-600">{{ $message }}</p> @enderror
                </div>
                <button type="submit" wire:loading.attr="disabled" wire:target="applyFilters" class="rounded-xl bg-slate-900 px-5 py-2 text-sm font-semibold text-white hover:bg-slate-700 disabled:opacity-60">Run report</button>
                <button type="button" wire:click="resetFilters" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Reset</button>
                <button type="button" wire:click="exportCsv" class="inline-flex items-center gap-2 rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50"><i class="fa-solid fa-download" aria-hidden="true"></i>Export CSV</button>
            </form>
            @include('livewire.partials.saved-report-views')
            <p class="mt-4 text-sm font-medium text-slate-600">{{ $documentTypeLabel }} · {{ \Carbon\Carbon::parse($startDate)->format('M j, Y') }} to {{ \Carbon\Carbon::parse($endDate)->format('M j, Y') }}</p>
        </section>

        <p wire:loading wire:target="applyFilters" role="status" class="mb-4 text-sm font-medium text-indigo-700">Updating report for the selected filters...</p>
        @if ($transactionCount === 0)
            <p role="status" class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">No {{ strtolower($documentTypeLabel) }} transactions were found. Try a wider date range or switch the report type.</p>
        @endif

        <section id="report-summary" class="mb-8 grid gap-5 sm:grid-cols-2 xl:grid-cols-6" aria-label="{{ $documentTypeLabel }} summary">
            <div class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
                <p class="text-sm text-slate-500">{{ $documentTypeLabel }}</p>
                <p class="mt-3 text-2xl font-bold">₱{{ number_format($salesTotal, 2) }}</p>
            </div>
            @if ($documentTypeLabel === 'Sales')
                <div class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
                    <p class="text-sm text-slate-500">Profit</p>
                    <p class="mt-3 text-2xl font-bold {{ $profitTotal < 0 ? 'text-rose-700' : 'text-emerald-700' }}">₱{{ number_format($profitTotal, 2) }}</p>
                </div>
                <div class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
                    <p class="text-sm text-slate-500">Payments received</p>
                    <p class="mt-3 text-2xl font-bold">₱{{ number_format($paymentsReceivedTotal, 2) }}</p>
                </div>
                <div class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
                    <p class="text-sm text-slate-500">Discounts</p>
                    <p class="mt-3 text-2xl font-bold">₱{{ number_format($discountTotal, 2) }}</p>
                </div>
            @endif
            <div class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
                <p class="text-sm text-slate-500">Transactions</p>
                <p class="mt-3 text-2xl font-bold">{{ number_format($transactionCount) }}</p>
            </div>
            <div class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
                <p class="text-sm text-slate-500">Average sale</p>
                <p class="mt-3 text-2xl font-bold">₱{{ number_format($averageSale, 2) }}</p>
            </div>
            <div class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
                <p class="text-sm text-slate-500">Units {{ $documentTypeLabel === 'Purchases' ? 'purchased' : 'sold' }}</p>
                <p class="mt-3 text-2xl font-bold">{{ rtrim(rtrim(number_format($unitsSold, 2), '0'), '.') }}</p>
            </div>
        </section>

        <section class="mb-8 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
            <h2 class="text-xl font-bold">Top products {{ $documentTypeLabel === 'Purchases' ? 'purchased' : 'sold' }}</h2>
            <div class="mt-4 overflow-x-auto">
                <table class="w-full min-w-120 text-left text-sm">
                    <thead class="border-b border-slate-200 text-xs uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-3 py-3 font-semibold">Code</th>
                            <th class="px-3 py-3 font-semibold">Product</th>
                            <th class="px-3 py-3 text-right font-semibold">Units {{ $documentTypeLabel === 'Purchases' ? 'purchased' : 'sold' }}</th>
                            <th class="px-3 py-3 text-right font-semibold">Sales</th>
                            <th class="px-3 py-3 text-right font-semibold">Profit</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($topProducts as $product)
                            <tr>
                                <td class="px-3 py-3 text-slate-500">{{ $product->Code ?: '-' }}</td>
                                <td class="px-3 py-3 font-medium">{{ $product->Name }}</td>
                                <td class="px-3 py-3 text-right tabular-nums">{{ rtrim(rtrim(number_format((float) $product->quantity_sold, 2), '0'), '.') }}</td>
                                <td class="px-3 py-3 text-right tabular-nums">₱{{ number_format((float) $product->sales_total, 2) }}</td>
                                <td class="px-3 py-3 text-right tabular-nums">₱{{ number_format((float) $product->profit, 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-3 py-8 text-center text-slate-500">No products in this date range. Try widening the dates or changing the report type.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
            <h2 class="text-xl font-bold">{{ $documentTypeLabel }} transactions</h2>
            <div class="mt-4 overflow-x-auto">
                <table class="w-full min-w-120 text-left text-sm">
                    <thead class="border-b border-slate-200 text-xs uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-3 py-3 font-semibold">Date</th>
                            <th class="px-3 py-3 font-semibold">Transaction</th>
                            <th class="px-3 py-3 font-semibold">Customer</th>
                            <th class="px-3 py-3 text-right font-semibold">Total</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($sales as $sale)
                            <tr>
                                <td class="px-3 py-3 text-slate-600">{{ \Carbon\Carbon::parse($sale->DateCreated)->format('M j, Y g:i A') }}</td>
                                <td class="px-3 py-3 font-medium">{{ $sale->Number }}</td>
                                <td class="px-3 py-3">{{ $sale->customer_name ?: 'Walk-in customer' }}</td>
                                <td class="px-3 py-3 text-right font-semibold tabular-nums">₱{{ number_format((float) $sale->Total, 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-3 py-8 text-center text-slate-500">No {{ strtolower($documentTypeLabel) }} transactions in this date range. Try widening the dates or changing the report type.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $sales->links(data: ['scrollTo' => false]) }}</div>
        </section>

    </div>
</div>


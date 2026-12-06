<div class="min-h-screen bg-slate-100 p-6 text-slate-800">
    <div class="mx-auto max-w-7xl">
        @include('livewire.partials.navigation')

        <header class="mb-6 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
            <p class="text-sm uppercase tracking-[0.2em] text-slate-500">Reports / Finance</p>
            <h1 class="mt-1 text-3xl font-bold">Sales vs Expenses</h1>
        </header>

        <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p class="text-sm uppercase tracking-[0.2em] text-slate-500">Revenue compared with purchases</p>
                    <h2 class="mt-1 text-2xl font-bold">Sales and purchase expenses</h2>
                    <p class="mt-1 text-sm text-slate-500">Net after purchases: <span class="font-semibold {{ $netTotal >= 0 ? 'text-emerald-700' : 'text-rose-700' }}">₱{{ number_format($netTotal, 2) }}</span></p>
                </div>
                <button type="button" wire:click="exportCsv" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                    <i class="fa-solid fa-download mr-2" aria-hidden="true"></i>Export CSV
                </button>
            </div>

            <div class="mt-5 grid gap-3 md:grid-cols-[minmax(9rem,1fr)_minmax(10rem,1fr)_minmax(10rem,1fr)_auto_auto] md:items-end">
                <div>
                    <label for="sales-expenses-period" class="mb-2 block text-sm font-medium text-slate-600">Interval</label>
                    <select id="sales-expenses-period" wire:model="period" class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2 text-sm">
                        <option value="Daily">Daily</option>
                        <option value="Monthly">Monthly</option>
                    </select>
                </div>
                <div>
                    <label for="sales-expenses-start" class="mb-2 block text-xs font-semibold uppercase tracking-wide text-slate-500">From</label>
                    <input id="sales-expenses-start" type="date" wire:model="startDate" class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2 text-sm">
                </div>
                <div>
                    <label for="sales-expenses-end" class="mb-2 block text-xs font-semibold uppercase tracking-wide text-slate-500">To</label>
                    <input id="sales-expenses-end" type="date" wire:model="endDate" class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2 text-sm">
                </div>
                <button type="button" wire:click="applyFilters" class="rounded-xl bg-slate-900 px-5 py-2 text-sm font-semibold text-white hover:bg-slate-700">Apply</button>
                <button type="button" wire:click="resetFilters" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Reset</button>
            </div>
            @include('livewire.partials.saved-report-views')

            @error('period') <p class="mt-2 text-sm text-rose-600">{{ $message }}</p> @enderror
            @error('startDate') <p class="mt-2 text-sm text-rose-600">{{ $message }}</p> @enderror
            @error('endDate') <p class="mt-2 text-sm text-rose-600">{{ $message }}</p> @enderror

            <div class="mt-6 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <article class="rounded-xl border border-emerald-200 bg-emerald-50 p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-emerald-800">Sales</p>
                    <p class="mt-2 text-2xl font-bold tabular-nums text-emerald-950">₱{{ number_format($comparison['salesTotal'], 2) }}</p>
                    <p class="mt-1 text-xs text-emerald-800">{{ number_format($salesCount) }} documents</p>
                </article>
                <article class="rounded-xl border border-rose-200 bg-rose-50 p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-rose-800">Purchase expenses</p>
                    <p class="mt-2 text-2xl font-bold tabular-nums text-rose-950">₱{{ number_format($comparison['expenseTotal'], 2) }}</p>
                    <p class="mt-1 text-xs text-rose-800">{{ number_format($expenseCount) }} documents</p>
                </article>
                <article class="rounded-xl border border-slate-200 bg-slate-50 p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Net after purchases</p>
                    <p class="mt-2 text-2xl font-bold tabular-nums">₱{{ number_format($netTotal, 2) }}</p>
                </article>
                <article class="rounded-xl border border-slate-200 bg-slate-50 p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Reporting period</p>
                    <p class="mt-2 text-base font-bold">{{ \Carbon\Carbon::parse($comparison['startDate'])->format('M j, Y') }}</p>
                    <p class="text-base font-bold">to {{ \Carbon\Carbon::parse($comparison['endDate'])->format('M j, Y') }}</p>
                </article>
            </div>

            @php($hasComparisonData = $comparison['salesTotal'] != 0 || $comparison['expenseTotal'] != 0)
            @unless ($hasComparisonData)
                <output class="mt-6 block rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">No sales or purchase expenses in this period. Try a wider date range.</output>
            @endunless

            <div class="mt-8 overflow-x-auto pb-2">
                <div class="relative h-80 min-w-160">
                    <canvas
                        id="sales-vs-expenses-chart"
                        data-labels="{{ json_encode($comparison['labels']) }}"
                        data-sales="{{ json_encode($comparison['salesValues']) }}"
                        data-expenses="{{ json_encode($comparison['expenseValues']) }}"
                        wire:ignore
                        aria-label="Side-by-side sales and purchase expenses by {{ strtolower($period) }} interval"
                    ></canvas>
                </div>
            </div>
        </section>
    </div>
</div>

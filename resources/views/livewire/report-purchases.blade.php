<div class="min-h-screen bg-slate-100 p-6 text-slate-800">
    <div class="mx-auto max-w-7xl">
        @include('livewire.partials.navigation')

        <header class="mb-6 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
            <p class="text-sm uppercase tracking-[0.2em] text-slate-500">Reports / Finance</p>
            <h1 class="mt-1 text-3xl font-bold">Purchase Report</h1>
        </header>

        <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p class="text-sm uppercase tracking-[0.2em] text-slate-500">Supplier spend and document detail</p>
                    <h2 class="mt-1 text-2xl font-bold">Purchasing activity</h2>
                </div>
                <button type="button" wire:click="exportCsv" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                    <i class="fa-solid fa-download mr-2" aria-hidden="true"></i>Export CSV
                </button>
            </div>

            <div class="mt-5 grid gap-3 md:grid-cols-[minmax(12rem,1.3fr)_minmax(10rem,1fr)_minmax(10rem,1fr)_auto_auto] md:items-end">
                <div>
                    <label for="purchase-supplier" class="mb-2 block text-sm font-medium text-slate-600">Supplier</label>
                    <select id="purchase-supplier" wire:model="supplierId" class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2 text-sm">
                        <option value="">All suppliers</option>
                        @foreach ($supplierOptions as $supplier)
                            <option value="{{ $supplier->Id }}">{{ $supplier->Name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="purchase-start" class="mb-2 block text-xs font-semibold uppercase tracking-wide text-slate-500">From</label>
                    <input id="purchase-start" type="date" wire:model="startDate" class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2 text-sm">
                </div>
                <div>
                    <label for="purchase-end" class="mb-2 block text-xs font-semibold uppercase tracking-wide text-slate-500">To</label>
                    <input id="purchase-end" type="date" wire:model="endDate" class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2 text-sm">
                </div>
                <button type="button" wire:click="applyFilters" class="rounded-xl bg-slate-900 px-5 py-2 text-sm font-semibold text-white hover:bg-slate-700">Apply</button>
                <button type="button" wire:click="resetFilters" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Reset</button>
            </div>
            @include('livewire.partials.saved-report-views')

            @error('startDate') <p class="mt-2 text-sm text-rose-600">{{ $message }}</p> @enderror
            @error('endDate') <p class="mt-2 text-sm text-rose-600">{{ $message }}</p> @enderror
            @error('supplierId') <p class="mt-2 text-sm text-rose-600">{{ $message }}</p> @enderror

            <div class="mt-6 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <article class="rounded-xl border border-slate-200 bg-slate-50 p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Total purchase spend</p>
                    <p class="mt-2 text-2xl font-bold tabular-nums">₱{{ number_format($purchaseTotal, 2) }}</p>
                </article>
                <article class="rounded-xl border border-slate-200 bg-slate-50 p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Purchase documents</p>
                    <p class="mt-2 text-2xl font-bold tabular-nums">{{ number_format($purchaseCount) }}</p>
                </article>
                <article class="rounded-xl border border-slate-200 bg-slate-50 p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Average document</p>
                    <p class="mt-2 text-2xl font-bold tabular-nums">₱{{ number_format($averagePurchase, 2) }}</p>
                </article>
                <article class="rounded-xl border border-slate-200 bg-slate-50 p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Item discounts</p>
                    <p class="mt-2 text-2xl font-bold tabular-nums">₱{{ number_format($discountTotal, 2) }}</p>
                </article>
            </div>

            <section class="mt-8">
                <div class="flex items-baseline justify-between gap-3">
                    <h3 class="text-lg font-bold">Supplier spend</h3>
                    <span class="text-sm text-slate-500">{{ $suppliers->count() }} suppliers</span>
                </div>
                <div class="mt-3 overflow-x-auto">
                    <table class="w-full min-w-120 text-left text-sm">
                        <thead class="border-b border-slate-200 text-xs uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="py-3 pr-3 font-semibold">Supplier</th>
                                <th class="px-3 py-3 text-right font-semibold">Documents</th>
                                <th class="px-3 py-3 text-right font-semibold">Spend</th>
                                <th class="py-3 pl-3 text-right font-semibold">Share of spend</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($suppliers as $supplier)
                                <tr>
                                    <td class="py-3 pr-3 font-medium">{{ $supplier->Name }}</td>
                                    <td class="px-3 py-3 text-right tabular-nums">{{ number_format($supplier->document_count) }}</td>
                                    <td class="px-3 py-3 text-right tabular-nums">₱{{ number_format((float) $supplier->purchase_total, 2) }}</td>
                                    <td class="py-3 pl-3 text-right tabular-nums">{{ $purchaseTotal > 0 ? number_format(((float) $supplier->purchase_total / $purchaseTotal) * 100, 1) : '0.0' }}%</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="py-6 text-center text-slate-500">No purchases match these filters.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="mt-8">
                <div class="flex flex-wrap items-baseline justify-between gap-3">
                    <h3 class="text-lg font-bold">Purchase documents and items</h3>
                    <span class="text-sm text-slate-500">{{ $purchases->total() }} documents</span>
                </div>
                <div class="mt-3 space-y-3">
                    @forelse ($purchases as $purchase)
                        <article class="overflow-hidden rounded-xl border border-slate-200">
                            <div class="flex flex-wrap items-center justify-between gap-3 bg-slate-50 px-4 py-3">
                                <div>
                                    <p class="font-semibold">{{ $purchase->supplier_name ?: 'Supplier not recorded' }}</p>
                                    <p class="mt-1 text-xs text-slate-500">{{ \Carbon\Carbon::parse($purchase->Date)->format('M j, Y') }} · Document {{ $purchase->Number }}</p>
                                </div>
                                <p class="text-lg font-bold tabular-nums">₱{{ number_format((float) $purchase->Total, 2) }}</p>
                            </div>
                            <div class="overflow-x-auto px-4">
                                <table class="w-full min-w-140 text-left text-sm">
                                    <thead class="border-b border-slate-200 text-xs uppercase tracking-wide text-slate-500">
                                        <tr>
                                            <th class="py-2 pr-3 font-semibold">Item</th>
                                            <th class="px-3 py-2 text-right font-semibold">Quantity</th>
                                            <th class="px-3 py-2 text-right font-semibold">Unit price</th>
                                            <th class="px-3 py-2 text-right font-semibold">Discount</th>
                                            <th class="py-2 pl-3 text-right font-semibold">Line total</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        @forelse ($purchase->items as $item)
                                            <tr>
                                                <td class="py-2 pr-3">{{ $item->product_name }}</td>
                                                <td class="px-3 py-2 text-right tabular-nums">{{ rtrim(rtrim(number_format((float) $item->Quantity, 2), '0'), '.') }}</td>
                                                <td class="px-3 py-2 text-right tabular-nums">₱{{ number_format((float) $item->Price, 2) }}</td>
                                                <td class="px-3 py-2 text-right tabular-nums">₱{{ number_format((float) $item->Discount, 2) }}</td>
                                                <td class="py-2 pl-3 text-right tabular-nums">₱{{ number_format((float) $item->line_total, 2) }}</td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="5" class="py-4 text-center text-slate-500">No item details recorded.</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </article>
                    @empty
                        <p class="rounded-lg border border-dashed border-slate-300 px-4 py-8 text-center text-sm text-slate-500">No purchase documents match these filters.</p>
                    @endforelse
                </div>
                <div class="mt-4">{{ $purchases->links() }}</div>
            </section>
        </section>
    </div>
</div>

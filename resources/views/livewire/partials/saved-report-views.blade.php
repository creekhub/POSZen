<div id="saved-report-views" class="mt-4 flex flex-wrap items-end gap-3 border-t border-slate-200 pt-4">
    <div class="w-full sm:w-64">
        <label for="saved-report-view" class="mb-1 block text-xs font-semibold uppercase tracking-wide text-slate-500">Saved views</label>
        <select id="saved-report-view" wire:model.live="selectedSavedReportViewId" class="w-full rounded-lg border border-slate-300 bg-slate-50 px-3 py-2 text-sm outline-none focus:border-indigo-500">
            <option value="">Choose a saved view</option>
            @foreach ($savedReportViews as $savedReportView)
                <option value="{{ $savedReportView->id }}">{{ $savedReportView->name }}</option>
            @endforeach
        </select>
    </div>
    <button type="button" wire:click="deleteSavedReportView" wire:confirm="Delete the selected saved view?" @disabled($savedReportViews->isEmpty()) class="rounded-lg border border-rose-300 px-3 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-50 disabled:cursor-not-allowed disabled:opacity-50">Delete view</button>
    <div class="flex min-w-0 flex-1 items-end gap-2">
        <div class="min-w-40 flex-1">
            <label for="saved-report-view-name" class="mb-1 block text-xs font-semibold uppercase tracking-wide text-slate-500">Save current filters as</label>
            <input id="saved-report-view-name" wire:model="savedReportViewName" maxlength="100" type="text" placeholder="e.g. Weekly drinks" class="w-full rounded-lg border border-slate-300 bg-slate-50 px-3 py-2 text-sm outline-none focus:border-indigo-500">
            @error('savedReportViewName') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
        </div>
        <button type="button" wire:click="saveReportView" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Save view</button>
    </div>
    @if ($savedReportViewMessage)
        <output class="w-full text-sm text-emerald-700">{{ $savedReportViewMessage }}</output>
    @endif
</div>

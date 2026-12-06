<?php

namespace App\Livewire\Concerns;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

trait ManagesSavedReportViews
{
    public string $savedReportViewName = '';

    public string $selectedSavedReportViewId = '';

    public string $savedReportViewMessage = '';

    abstract protected function savedReportKey(): string;

    abstract protected function captureReportFilters(): array;

    abstract protected function restoreReportFilters(array $filters): void;

    public function savedReportViews(): Collection
    {
        if (! Schema::hasTable('saved_report_views')) {
            return collect();
        }

        return DB::table('saved_report_views')
            ->where('user_id', Auth::id())
            ->where('report_key', $this->savedReportKey())
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    public function saveReportView(): void
    {
        $validated = $this->validate([
            'savedReportViewName' => ['required', 'string', 'max:100'],
        ]);

        DB::table('saved_report_views')->updateOrInsert(
            [
                'user_id' => Auth::id(),
                'report_key' => $this->savedReportKey(),
                'name' => trim($validated['savedReportViewName']),
            ],
            [
                'filters' => json_encode($this->captureReportFilters(), JSON_THROW_ON_ERROR),
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );

        $this->savedReportViewName = '';
        $this->savedReportViewMessage = 'Report view saved.';
    }

    public function updatedSelectedSavedReportViewId(string $viewId): void
    {
        if (filter_var($viewId, FILTER_VALIDATE_INT) === false || (int) $viewId < 1) {
            return;
        }

        $this->loadSavedReportView((int) $viewId);
    }

    public function loadSavedReportView(int $viewId): void
    {
        $view = DB::table('saved_report_views')
            ->where('id', $viewId)
            ->where('user_id', Auth::id())
            ->where('report_key', $this->savedReportKey())
            ->first();

        if (! $view) {
            return;
        }

        $filters = json_decode((string) $view->filters, true);
        $this->restoreReportFilters(is_array($filters) ? $filters : []);
        $this->savedReportViewMessage = 'Applied "'.$view->name.'".';
    }

    public function deleteSavedReportView(): void
    {
        if (filter_var($this->selectedSavedReportViewId, FILTER_VALIDATE_INT) === false) {
            return;
        }

        DB::table('saved_report_views')
            ->where('id', (int) $this->selectedSavedReportViewId)
            ->where('user_id', Auth::id())
            ->where('report_key', $this->savedReportKey())
            ->delete();

        $this->selectedSavedReportViewId = '';
        $this->savedReportViewMessage = 'Report view deleted.';
    }
}

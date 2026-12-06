<?php

namespace App\Livewire;

use App\Livewire\Concerns\ManagesSavedReportViews;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class ReportSalesVsExpenses extends Component
{
    use ManagesSavedReportViews;

    public string $period = 'Daily';

    public string $startDate = '';

    public string $endDate = '';

    private ?array $comparisonCache = null;

    public function mount(): void
    {
        $today = Carbon::today();
        $requestedStart = request()->query('startDate');
        $requestedEnd = request()->query('endDate');
        $requestedPeriod = request()->query('period');

        $this->period = in_array($requestedPeriod, ['Daily', 'Monthly'], true) ? $requestedPeriod : 'Daily';
        $this->startDate = is_string($requestedStart) && Carbon::hasFormat($requestedStart, 'Y-m-d')
            ? $requestedStart
            : $today->copy()->startOfMonth()->toDateString();
        $this->endDate = is_string($requestedEnd) && Carbon::hasFormat($requestedEnd, 'Y-m-d')
            ? $requestedEnd
            : $today->toDateString();
        $this->comparisonCache = $this->buildComparison();
    }

    public function applyFilters(): void
    {
        $this->validate([
            'period' => ['required', 'in:Daily,Monthly'],
            'startDate' => ['required', 'date'],
            'endDate' => ['required', 'date', 'after_or_equal:startDate'],
        ]);

        $this->refreshComparison();
    }

    public function resetFilters(): void
    {
        $today = Carbon::today();
        $this->period = 'Daily';
        $this->startDate = $today->copy()->startOfMonth()->toDateString();
        $this->endDate = $today->toDateString();
        $this->resetValidation();
        $this->refreshComparison();
    }

    protected function savedReportKey(): string
    {
        return 'sales-vs-expenses';
    }

    protected function captureReportFilters(): array
    {
        return [
            'period' => $this->period,
            'startDate' => $this->startDate,
            'endDate' => $this->endDate,
        ];
    }

    protected function restoreReportFilters(array $filters): void
    {
        $this->period = in_array($filters['period'] ?? null, ['Daily', 'Monthly'], true)
            ? $filters['period']
            : 'Daily';
        $this->startDate = is_string($filters['startDate'] ?? null) && Carbon::hasFormat($filters['startDate'], 'Y-m-d')
            ? $filters['startDate']
            : Carbon::today()->startOfMonth()->toDateString();
        $this->endDate = is_string($filters['endDate'] ?? null) && Carbon::hasFormat($filters['endDate'], 'Y-m-d')
            ? $filters['endDate']
            : Carbon::today()->toDateString();
        $this->refreshComparison();
    }

    public function render(): View
    {
        $comparison = $this->comparisonCache ??= $this->buildComparison();

        return view('livewire.report-sales-vs-expenses', [
            'comparison' => $comparison,
            'netTotal' => $comparison['salesTotal'] - $comparison['expenseTotal'],
            'salesCount' => $comparison['salesCount'],
            'expenseCount' => $comparison['expenseCount'],
            'savedReportViews' => $this->savedReportViews(),
        ]);
    }

    public function exportCsv()
    {
        $this->validate([
            'period' => ['required', 'in:Daily,Monthly'],
            'startDate' => ['required', 'date'],
            'endDate' => ['required', 'date', 'after_or_equal:startDate'],
        ]);

        $comparison = $this->buildComparison();
        $fileName = 'sales-vs-expenses-'.$comparison['startDate'].'-'.$comparison['endDate'].'.csv';

        return response()->streamDownload(function () use ($comparison): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Date range', $comparison['startDate'].' to '.$comparison['endDate']]);
            fputcsv($output, ['Interval', 'Sales', 'Purchase expenses', 'Net after purchases']);

            foreach ($comparison['labels'] as $index => $label) {
                $sales = $comparison['salesValues'][$index];
                $expenses = $comparison['expenseValues'][$index];
                fputcsv($output, [$label, $sales, $expenses, $sales - $expenses]);
            }

            fclose($output);
        }, $fileName, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function refreshComparison(): void
    {
        $this->comparisonCache = $this->buildComparison();
        $this->dispatch(
            'sales-vs-expenses-updated',
            labels: $this->comparisonCache['labels'],
            salesValues: $this->comparisonCache['salesValues'],
            expenseValues: $this->comparisonCache['expenseValues'],
        );
    }

    private function buildComparison(): array
    {
        $startDate = Carbon::parse($this->startDate ?: Carbon::today()->startOfMonth()->toDateString())->startOfDay();
        $endDate = Carbon::parse($this->endDate ?: Carbon::today()->toDateString())->endOfDay();

        if ($endDate->lessThan($startDate)) {
            [$startDate, $endDate] = [$endDate->copy()->startOfDay(), $startDate->copy()->endOfDay()];
        }

        $dateExpression = 'COALESCE(document.Date, document.DateCreated)';
        $bucketExpression = $this->bucketExpression($dateExpression);

        $aggregates = DB::table('Document as document')
            ->whereIn('document.DocumentTypeId', [1, 2])
            ->whereBetween(DB::raw($dateExpression), [$startDate, $endDate])
            ->selectRaw($bucketExpression.' as bucket')
            ->selectRaw('COALESCE(SUM(CASE WHEN document.DocumentTypeId = 2 THEN document.Total ELSE 0 END), 0) as sales_total')
            ->selectRaw('COALESCE(SUM(CASE WHEN document.DocumentTypeId = 1 THEN document.Total ELSE 0 END), 0) as expense_total')
            ->selectRaw('SUM(CASE WHEN document.DocumentTypeId = 2 THEN 1 ELSE 0 END) as sales_count')
            ->selectRaw('SUM(CASE WHEN document.DocumentTypeId = 1 THEN 1 ELSE 0 END) as expense_count')
            ->groupByRaw($bucketExpression)
            ->get()
            ->keyBy('bucket');

        [$keys, $labels] = $this->buildPeriodBuckets($startDate, $endDate);

        $salesValues = [];
        $expenseValues = [];
        foreach ($keys as $key) {
            $aggregate = $aggregates->get($key);
            $salesValues[] = (float) ($aggregate->sales_total ?? 0);
            $expenseValues[] = (float) ($aggregate->expense_total ?? 0);
        }

        return [
            'labels' => $labels,
            'salesValues' => $salesValues,
            'expenseValues' => $expenseValues,
            'salesTotal' => array_sum($salesValues),
            'expenseTotal' => array_sum($expenseValues),
            'salesCount' => (int) $aggregates->sum('sales_count'),
            'expenseCount' => (int) $aggregates->sum('expense_count'),
            'startDate' => $startDate->toDateString(),
            'endDate' => $endDate->toDateString(),
        ];
    }

    private function bucketExpression(string $dateExpression): string
    {
        $driver = DB::connection()->getDriverName();
        if ($driver === 'sqlite') {
            return $this->period === 'Monthly'
                ? "strftime('%Y-%m', {$dateExpression})"
                : "date({$dateExpression})";
        }

        return $this->period === 'Monthly'
            ? "DATE_FORMAT({$dateExpression}, '%Y-%m')"
            : "DATE({$dateExpression})";
    }

    private function buildPeriodBuckets(Carbon $startDate, Carbon $endDate): array
    {
        $keys = [];
        $labels = [];
        if ($this->period === 'Monthly') {
            $month = $startDate->copy()->startOfMonth();
            $lastMonth = $endDate->copy()->startOfMonth();
            while ($month->lessThanOrEqualTo($lastMonth)) {
                $keys[] = $month->format('Y-m');
                $labels[] = $month->format('M Y');
                $month->addMonth();
            }
        } else {
            $day = $startDate->copy()->startOfDay();
            $lastDay = $endDate->copy()->startOfDay();
            while ($day->lessThanOrEqualTo($lastDay)) {
                $keys[] = $day->toDateString();
                $labels[] = $day->format('M j');
                $day->addDay();
            }
        }

        return [$keys, $labels];
    }
}

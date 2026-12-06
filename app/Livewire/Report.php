<?php

namespace App\Livewire;

use App\Livewire\Concerns\ManagesSavedReportViews;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\WithPagination;

class Report extends Component
{
    use WithPagination;
    use ManagesSavedReportViews;

    private const DOCUMENT_TABLE = 'Document as document';

    public string $startDate = '';

    public string $endDate = '';

    public int $documentType = 2;

    public function mount(): void
    {
        $today = Carbon::today();
        $requestedStart = request()->query('startDate');
        $requestedEnd = request()->query('endDate');
        $requestedType = (int) request()->query('documentType', 2);
        $this->startDate = is_string($requestedStart) && Carbon::hasFormat($requestedStart, 'Y-m-d') ? $requestedStart : $today->toDateString();
        $this->endDate = is_string($requestedEnd) && Carbon::hasFormat($requestedEnd, 'Y-m-d') ? $requestedEnd : $today->toDateString();
        $this->documentType = in_array($requestedType, [1, 2], true) ? $requestedType : 2;
    }

    public function applyFilters(): void
    {
        $this->validate([
            'startDate' => ['required', 'date'],
            'endDate' => ['required', 'date', 'after_or_equal:startDate'],
            'documentType' => ['required', 'integer', 'in:1,2'],
        ]);

        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->startDate = Carbon::today()->toDateString();
        $this->endDate = Carbon::today()->toDateString();
        $this->documentType = 2;
        $this->resetValidation();
        $this->resetPage();
    }

    protected function savedReportKey(): string
    {
        return 'sales-overview';
    }

    protected function captureReportFilters(): array
    {
        return [
            'startDate' => $this->startDate,
            'endDate' => $this->endDate,
            'documentType' => $this->documentType,
        ];
    }

    protected function restoreReportFilters(array $filters): void
    {
        $this->startDate = is_string($filters['startDate'] ?? null) && Carbon::hasFormat($filters['startDate'], 'Y-m-d')
            ? $filters['startDate']
            : Carbon::today()->toDateString();
        $this->endDate = is_string($filters['endDate'] ?? null) && Carbon::hasFormat($filters['endDate'], 'Y-m-d')
            ? $filters['endDate']
            : $this->startDate;
        $type = (int) ($filters['documentType'] ?? 2);
        $this->documentType = in_array($type, [1, 2], true) ? $type : 2;
        $this->resetPage();
    }

    public function render(): View
    {
        $startDate = Carbon::parse($this->startDate)->startOfDay();
        $endDate = Carbon::parse($this->endDate)->endOfDay();

        $salesQuery = DB::table(self::DOCUMENT_TABLE)
            ->leftJoin('Customer as customer', 'customer.Id', '=', 'document.CustomerId')
            ->where('document.DocumentTypeId', $this->documentType)
            ->whereBetween('document.DateCreated', [$startDate, $endDate]);

        $transactionCount = (clone $salesQuery)->count('document.Id');
        $salesTotal = (float) (clone $salesQuery)->sum('document.Total');
        $averageSale = $transactionCount > 0 ? $salesTotal / $transactionCount : 0;

        $sales = (clone $salesQuery)
            ->select([
                'document.Id',
                'document.Number',
                'document.DateCreated',
                'document.Total',
                'customer.Name as customer_name',
            ])
            ->orderByDesc('document.DateCreated')
            ->orderByDesc('document.Id')
            ->paginate(20);

        $documentSubtotals = DB::table('DocumentItem as discount_item')
            ->join(self::DOCUMENT_TABLE, 'document.Id', '=', 'discount_item.DocumentId')
            ->where('document.DocumentTypeId', 2)
            ->whereBetween('document.DateCreated', [$startDate, $endDate])
            ->select('discount_item.DocumentId')
            ->selectRaw('COALESCE(SUM(COALESCE(discount_item.TotalAfterDocumentDiscount, discount_item.Total, discount_item.PriceAfterDiscount * discount_item.Quantity)), 0) as subtotal')
            ->groupBy('discount_item.DocumentId');
        $lineAmount = 'COALESCE(item.TotalAfterDocumentDiscount, item.Total, item.PriceAfterDiscount * item.Quantity)';
        $documentSubtotal = 'COALESCE(document_subtotal.subtotal, 0)';
        $effectiveOrderDiscount = '(CASE WHEN COALESCE(document.Discount, 0) > '.$documentSubtotal.' THEN '.$documentSubtotal.' ELSE COALESCE(document.Discount, 0) END)';
        $orderDiscountAllocation = '('.$effectiveOrderDiscount.' * '.$lineAmount.' / NULLIF('.$documentSubtotal.', 0))';
        $netAmount = '(CASE WHEN '.$lineAmount.' <= '.$orderDiscountAllocation.' THEN 0 ELSE '.$lineAmount.' - '.$orderDiscountAllocation.' END)';
        $productCost = 'COALESCE(NULLIF(item.ProductCost, 0), NULLIF(product.Cost, 0), product.LastPurchasePrice, 0)';
        $lineProfit = '(('.$netAmount.') - ('.$productCost.') * item.Quantity)';

        $productQuery = DB::table('DocumentItem as item')
            ->join(self::DOCUMENT_TABLE, 'document.Id', '=', 'item.DocumentId')
            ->join('Product as product', 'product.Id', '=', 'item.ProductId')
            ->leftJoinSub($documentSubtotals, 'document_subtotal', 'document_subtotal.DocumentId', '=', 'document.Id')
            ->where('document.DocumentTypeId', $this->documentType)
            ->whereBetween('document.DateCreated', [$startDate, $endDate]);

        $unitsSold = (float) (clone $productQuery)->sum('item.Quantity');
        $profitTotal = $this->documentType === 2
            ? (float) (clone $productQuery)
                ->whereRaw($productCost.' > 0')
                ->selectRaw('COALESCE(SUM('.$lineProfit.'), 0) as profit')
                ->value('profit')
            : 0.0;
        $topProducts = (clone $productQuery)
            ->select('product.Id', 'product.Name', 'product.Code')
            ->selectRaw('COALESCE(SUM(item.Quantity), 0) as quantity_sold')
            ->selectRaw('COALESCE(SUM(COALESCE(item.TotalAfterDocumentDiscount, item.Total, item.PriceAfterDiscount * item.Quantity)), 0) as sales_total')
            ->selectRaw($this->documentType === 2
                ? 'COALESCE(SUM(CASE WHEN '.$productCost.' > 0 THEN '.$lineProfit.' ELSE 0 END), 0) as profit'
                : '0 as profit')
            ->groupBy('product.Id', 'product.Name', 'product.Code')
            ->orderByDesc('quantity_sold')
            ->limit(10)
            ->get();

        $discountTotal = $this->documentType === 2
            ? (float) (clone $salesQuery)->sum('document.Discount') + (float) DB::table('DocumentItem as item')
                ->join(self::DOCUMENT_TABLE, 'document.Id', '=', 'item.DocumentId')
                ->where('document.DocumentTypeId', 2)
                ->whereBetween('document.DateCreated', [$startDate, $endDate])
                ->sum('item.Discount')
            : 0.0;

        $paymentsReceivedTotal = 0.0;
        if ($this->documentType === 2 && Schema::hasTable('Payment')) {
            $paymentsReceivedTotal = (float) DB::table('Payment as payment')
                ->join(self::DOCUMENT_TABLE, 'document.Id', '=', 'payment.DocumentId')
                ->where('document.DocumentTypeId', 2)
                ->where('document.IsClockedOut', 1)
                ->whereBetween('payment.Date', [$startDate, $endDate])
                ->sum('payment.Amount');
        }

        $documentTypeLabel = $this->documentType === 1 ? 'Purchases' : 'Sales';

        return view('livewire.report', [
            'sales' => $sales,
            'salesTotal' => $salesTotal,
            'profitTotal' => $profitTotal,
            'transactionCount' => $transactionCount,
            'averageSale' => $averageSale,
            'unitsSold' => $unitsSold,
            'topProducts' => $topProducts,
            'discountTotal' => $discountTotal,
            'paymentsReceivedTotal' => $paymentsReceivedTotal,
            'documentTypeLabel' => $documentTypeLabel,
            'savedReportViews' => $this->savedReportViews(),
        ]);
    }

    public function exportCsv()
    {
        $this->validate([
            'startDate' => ['required', 'date'],
            'endDate' => ['required', 'date', 'after_or_equal:startDate'],
            'documentType' => ['required', 'integer', 'in:1,2'],
        ]);

        $startDate = Carbon::parse($this->startDate)->startOfDay();
        $endDate = Carbon::parse($this->endDate)->endOfDay();
        $documentType = $this->documentType;
        $fileName = strtolower($documentType === 1 ? 'purchases' : 'sales').'-'.$startDate->toDateString().'-'.$endDate->toDateString().'.csv';

        return response()->streamDownload(function () use ($startDate, $endDate, $documentType): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Date range', $startDate->toDateString().' to '.$endDate->toDateString()]);
            fputcsv($output, ['Type', $documentType === 1 ? 'Purchases' : 'Sales']);
            fputcsv($output, ['Date', 'Transaction', 'Customer', 'Total']);

            DB::table(self::DOCUMENT_TABLE)
                ->leftJoin('Customer as customer', 'customer.Id', '=', 'document.CustomerId')
                ->where('document.DocumentTypeId', $documentType)
                ->whereBetween('document.DateCreated', [$startDate, $endDate])
                ->orderBy('document.DateCreated')
                ->orderBy('document.Id')
                ->select(['document.DateCreated', 'document.Number', 'customer.Name as customer_name', 'document.Total'])
                ->chunk(500, function ($documents) use ($output): void {
                    foreach ($documents as $document) {
                        fputcsv($output, [
                            $document->DateCreated,
                            $this->safeCsvValue($document->Number),
                            $this->safeCsvValue($document->customer_name ?: 'Walk-in customer'),
                            $document->Total,
                        ]);
                    }
                });

            fclose($output);
        }, $fileName, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function safeCsvValue(?string $value): string
    {
        return preg_match('/^[\s\x00-\x1F]*[=+\-@]/', $value ?? '') === 1 ? "'".$value : (string) $value;
    }
}

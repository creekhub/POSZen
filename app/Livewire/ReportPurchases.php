<?php

namespace App\Livewire;

use App\Livewire\Concerns\ManagesSavedReportViews;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithPagination;

class ReportPurchases extends Component
{
    use WithPagination;
    use ManagesSavedReportViews;

    private const DOCUMENT_TABLE = 'Document as document';

    private const SUPPLIER_TABLE = 'Customer as supplier';

    private const ITEM_TABLE = 'DocumentItem as item';

    public string $startDate = '';

    public string $endDate = '';

    public string $supplierId = '';

    public function mount(): void
    {
        $today = Carbon::today();
        $requestedStart = request()->query('startDate');
        $requestedEnd = request()->query('endDate');
        $this->startDate = is_string($requestedStart) && Carbon::hasFormat($requestedStart, 'Y-m-d')
            ? $requestedStart
            : $today->copy()->startOfMonth()->toDateString();
        $this->endDate = is_string($requestedEnd) && Carbon::hasFormat($requestedEnd, 'Y-m-d')
            ? $requestedEnd
            : $today->toDateString();
        $this->supplierId = (string) request()->query('supplierId', '');
    }

    public function applyFilters(): void
    {
        $this->validate([
            'startDate' => ['required', 'date'],
            'endDate' => ['required', 'date', 'after_or_equal:startDate'],
            'supplierId' => ['nullable', 'integer', 'exists:Customer,Id'],
        ]);

        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $today = Carbon::today();
        $this->startDate = $today->copy()->startOfMonth()->toDateString();
        $this->endDate = $today->toDateString();
        $this->supplierId = '';
        $this->resetValidation();
        $this->resetPage();
    }

    protected function savedReportKey(): string
    {
        return 'purchases';
    }

    protected function captureReportFilters(): array
    {
        return [
            'startDate' => $this->startDate,
            'endDate' => $this->endDate,
            'supplierId' => $this->supplierId,
        ];
    }

    protected function restoreReportFilters(array $filters): void
    {
        $this->startDate = is_string($filters['startDate'] ?? null) && Carbon::hasFormat($filters['startDate'], 'Y-m-d')
            ? $filters['startDate']
            : Carbon::today()->startOfMonth()->toDateString();
        $this->endDate = is_string($filters['endDate'] ?? null) && Carbon::hasFormat($filters['endDate'], 'Y-m-d')
            ? $filters['endDate']
            : Carbon::today()->toDateString();
        $supplierId = $filters['supplierId'] ?? '';
        $this->supplierId = is_numeric($supplierId) && DB::table('Customer')->where('Id', $supplierId)->exists()
            ? (string) $supplierId
            : '';
        $this->resetPage();
    }

    public function render(): View
    {
        $startDate = Carbon::parse($this->startDate)->startOfDay();
        $endDate = Carbon::parse($this->endDate)->endOfDay();
        $purchaseQuery = DB::table(self::DOCUMENT_TABLE)
            ->leftJoin(self::SUPPLIER_TABLE, 'supplier.Id', '=', 'document.CustomerId')
            ->where('document.DocumentTypeId', 1)
            ->whereBetween('document.Date', [$startDate, $endDate])
            ->when($this->supplierId !== '', fn ($query) => $query->where('document.CustomerId', $this->supplierId));

        $purchaseCount = (clone $purchaseQuery)->count('document.Id');
        $purchaseTotal = (float) (clone $purchaseQuery)->sum('document.Total');
        $averagePurchase = $purchaseCount > 0 ? $purchaseTotal / $purchaseCount : 0;
        $discountTotal = (float) DB::table(self::ITEM_TABLE)
            ->join(self::DOCUMENT_TABLE, 'document.Id', '=', 'item.DocumentId')
            ->where('document.DocumentTypeId', 1)
            ->whereBetween('document.Date', [$startDate, $endDate])
            ->when($this->supplierId !== '', fn ($query) => $query->where('document.CustomerId', $this->supplierId))
            ->sum('item.Discount');

        $suppliers = DB::table(self::SUPPLIER_TABLE)
            ->join(self::DOCUMENT_TABLE, 'document.CustomerId', '=', 'supplier.Id')
            ->where('document.DocumentTypeId', 1)
            ->whereBetween('document.Date', [$startDate, $endDate])
            ->when($this->supplierId !== '', fn ($query) => $query->where('document.CustomerId', $this->supplierId))
            ->select('supplier.Id', 'supplier.Name')
            ->selectRaw('COUNT(DISTINCT document.Id) as document_count')
            ->selectRaw('COALESCE(SUM(document.Total), 0) as purchase_total')
            ->groupBy('supplier.Id', 'supplier.Name')
            ->orderByDesc('purchase_total')
            ->get();

        $supplierOptions = DB::table(self::SUPPLIER_TABLE)
            ->join(self::DOCUMENT_TABLE, 'document.CustomerId', '=', 'supplier.Id')
            ->where('document.DocumentTypeId', 1)
            ->distinct()
            ->orderBy('supplier.Name')
            ->get(['supplier.Id', 'supplier.Name']);

        $purchases = (clone $purchaseQuery)
            ->select([
                'document.Id',
                'document.Number',
                'document.Date',
                'document.Total',
                'supplier.Name as supplier_name',
            ])
            ->orderByDesc('document.Date')
            ->orderByDesc('document.Id')
            ->paginate(15);

        $purchaseItems = DB::table(self::ITEM_TABLE)
            ->join('Product as product', 'product.Id', '=', 'item.ProductId')
            ->whereIn('item.DocumentId', $purchases->getCollection()->pluck('Id'))
            ->select([
                'item.DocumentId',
                'product.Name as product_name',
                'item.Quantity',
                'item.Price',
                'item.Discount',
            ])
            ->selectRaw('COALESCE(item.Total, item.Price * item.Quantity) as line_total')
            ->orderBy('product.Name')
            ->get()
            ->groupBy('DocumentId');

        $purchases->getCollection()->transform(function ($purchase) use ($purchaseItems) {
            $purchase->items = $purchaseItems->get($purchase->Id, collect());

            return $purchase;
        });

        return view('livewire.report-purchases', [
            'purchases' => $purchases,
            'purchaseCount' => $purchaseCount,
            'purchaseTotal' => $purchaseTotal,
            'averagePurchase' => $averagePurchase,
            'discountTotal' => $discountTotal,
            'suppliers' => $suppliers,
            'supplierOptions' => $supplierOptions,
            'savedReportViews' => $this->savedReportViews(),
        ]);
    }

    public function exportCsv()
    {
        $this->validate([
            'startDate' => ['required', 'date'],
            'endDate' => ['required', 'date', 'after_or_equal:startDate'],
            'supplierId' => ['nullable', 'integer', 'exists:Customer,Id'],
        ]);

        $startDate = Carbon::parse($this->startDate)->startOfDay();
        $endDate = Carbon::parse($this->endDate)->endOfDay();
        $fileName = 'purchases-'.$startDate->toDateString().'-'.$endDate->toDateString().'.csv';

        return response()->streamDownload(function () use ($startDate, $endDate): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Date range', $startDate->toDateString().' to '.$endDate->toDateString()]);
            fputcsv($output, ['Document date', 'Document number', 'Supplier', 'Item', 'Quantity', 'Unit price', 'Discount', 'Line total']);

            DB::table(self::ITEM_TABLE)
                ->join(self::DOCUMENT_TABLE, 'document.Id', '=', 'item.DocumentId')
                ->leftJoin(self::SUPPLIER_TABLE, 'supplier.Id', '=', 'document.CustomerId')
                ->leftJoin('Product as product', 'product.Id', '=', 'item.ProductId')
                ->where('document.DocumentTypeId', 1)
                ->whereBetween('document.Date', [$startDate, $endDate])
                ->when($this->supplierId !== '', fn ($query) => $query->where('document.CustomerId', $this->supplierId))
                ->orderBy('document.Date')
                ->orderBy('document.Id')
                ->orderBy('item.Id')
                ->select([
                    'document.Date',
                    'document.Number',
                    'supplier.Name as supplier_name',
                    'product.Name as product_name',
                    'item.Quantity',
                    'item.Price',
                    'item.Discount',
                ])
                ->selectRaw('COALESCE(item.Total, item.Price * item.Quantity) as line_total')
                ->chunk(500, function ($items) use ($output): void {
                    foreach ($items as $item) {
                        fputcsv($output, [
                            $item->Date,
                            $this->safeCsvValue($item->Number),
                            $this->safeCsvValue($item->supplier_name),
                            $this->safeCsvValue($item->product_name),
                            $item->Quantity,
                            $item->Price,
                            $item->Discount,
                            $item->line_total,
                        ]);
                    }
                });

            fclose($output);
        }, $fileName, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function safeCsvValue(?string $value): string
    {
        return preg_match('/^[\x00-\x20]*[=+\-@]/', $value ?? '') === 1 ? "'".$value : (string) $value;
    }
}

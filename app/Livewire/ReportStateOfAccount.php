<?php

namespace App\Livewire;

use App\Livewire\Concerns\ManagesSavedReportViews;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class ReportStateOfAccount extends Component
{
    use ManagesSavedReportViews;

    public ?int $accountCustomerId = null;
    public string $accountCustomerSearch = '';
    public string $startDate = '';
    public string $endDate = '';

    public function mount(): void
    {
        $requestedStart = request()->query('startDate');
        $requestedEnd = request()->query('endDate');
        $this->startDate = is_string($requestedStart) && Carbon::hasFormat($requestedStart, 'Y-m-d') ? $requestedStart : '';
        $this->endDate = is_string($requestedEnd) && Carbon::hasFormat($requestedEnd, 'Y-m-d') ? $requestedEnd : '';

        $this->accountCustomerId = DB::table('Document')
            ->where('DocumentTypeId', 2)
            ->where('PaidStatus', 1)
            ->whereNotNull('CustomerId')
            ->when($this->hasDateRange(), fn ($query) => $query->whereBetween('Date', $this->dateRangeBounds()))
            ->orderBy('CustomerId')
            ->value('CustomerId');

        $this->accountCustomerSearch = (string) DB::table('Customer')
            ->where('Id', $this->accountCustomerId)
            ->value('Name');
    }

    public function applyFilters(): void
    {
        $this->validate([
            'startDate' => ['nullable', 'date'],
            'endDate' => ['nullable', 'date', 'after_or_equal:startDate'],
        ]);
    }

    public function resetFilters(): void
    {
        $this->startDate = '';
        $this->endDate = '';
        $this->resetValidation();
    }

    protected function savedReportKey(): string
    {
        return 'state-of-account';
    }

    protected function captureReportFilters(): array
    {
        return [
            'startDate' => $this->startDate,
            'endDate' => $this->endDate,
            'accountCustomerId' => $this->accountCustomerId,
        ];
    }

    protected function restoreReportFilters(array $filters): void
    {
        $this->startDate = is_string($filters['startDate'] ?? null) && Carbon::hasFormat($filters['startDate'], 'Y-m-d')
            ? $filters['startDate']
            : '';
        $this->endDate = is_string($filters['endDate'] ?? null) && Carbon::hasFormat($filters['endDate'], 'Y-m-d')
            ? $filters['endDate']
            : '';
        $customerId = filter_var($filters['accountCustomerId'] ?? null, FILTER_VALIDATE_INT);
        $customer = $customerId === false ? null : DB::table('Customer')->where('Id', $customerId)->first(['Id', 'Name']);
        $this->accountCustomerId = $customer ? (int) $customer->Id : null;
        $this->accountCustomerSearch = (string) ($customer->Name ?? '');
    }

    public function updatedAccountCustomerSearch(string $value): void
    {
        $customerId = DB::table('Customer')
            ->where('Name', trim($value))
            ->where('IsEnabled', 1)
            ->where('IsCustomer', 1)
            ->value('Id');

        $this->accountCustomerId = $customerId ? (int) $customerId : null;
    }

    public function render(): View
    {
        $accountCustomers = DB::table('Customer as customer')
            ->join('Document as document', 'document.CustomerId', '=', 'customer.Id')
            ->where('document.DocumentTypeId', 2)
            ->where('document.PaidStatus', 1)
            ->when($this->hasDateRange(), fn ($query) => $query->whereBetween('document.Date', $this->dateRangeBounds()))
            ->where('customer.IsEnabled', 1)
            ->where('customer.IsCustomer', 1)
            ->select('customer.Id', 'customer.Name')
            ->distinct()
            ->orderBy('customer.Name')
            ->get();

        $unpaidSales = DB::table('Document as document')
            ->leftJoin('Payment as payment', 'payment.DocumentId', '=', 'document.Id')
            ->leftJoin('PaymentType as payment_type', 'payment_type.Id', '=', 'payment.PaymentTypeId')
            ->where('document.DocumentTypeId', 2)
            ->where('document.PaidStatus', 1)
            ->where('document.CustomerId', $this->accountCustomerId)
            ->when($this->hasDateRange(), fn ($query) => $query->whereBetween('document.Date', $this->dateRangeBounds()))
            ->select([
                'document.Id',
                'document.Number',
                'document.Date',
                'document.DueDate',
                'document.Total',
                'document.PaidStatus',
            ])
            ->selectRaw('COALESCE(SUM(CASE WHEN payment_type.MarkAsPaid = 1 AND LOWER(payment_type.Name) <> "credit" THEN payment.Amount ELSE 0 END), 0) as paid_amount')
            ->groupBy('document.Id', 'document.Number', 'document.Date', 'document.DueDate', 'document.Total', 'document.PaidStatus')
            ->orderByDesc('document.Date')
            ->orderByDesc('document.Id')
            ->get();

        $saleItems = DB::table('DocumentItem as item')
            ->join('Product as product', 'product.Id', '=', 'item.ProductId')
            ->whereIn('item.DocumentId', $unpaidSales->pluck('Id'))
            ->select([
                'item.DocumentId',
                'item.ProductId',
                'product.Name as product_name',
                'item.Quantity',
                'item.Price',
                'item.Discount',
                'item.Total',
            ])
            ->orderBy('product.Name')
            ->get()
            ->groupBy('DocumentId');

        $unpaidSales->each(function ($sale) use ($saleItems): void {
            $sale->balance = max(0, (float) $sale->Total - (float) $sale->paid_amount);
            $sale->items = $saleItems->get($sale->Id, collect());
        });

        $accountCustomer = $accountCustomers->firstWhere('Id', $this->accountCustomerId);

        return view('livewire.report-state-of-account', [
            'accountCustomers' => $accountCustomers,
            'accountCustomer' => $accountCustomer,
            'unpaidSales' => $unpaidSales,
            'accountGrandTotal' => $unpaidSales->sum('Total'),
            'accountTotalPayment' => $unpaidSales->sum('paid_amount'),
            'accountBalance' => $unpaidSales->sum('balance'),
            'activeDateRange' => $this->hasDateRange()
                ? Carbon::parse($this->startDate)->format('M j, Y').' to '.Carbon::parse($this->endDate)->format('M j, Y')
                : 'All dates',
            'savedReportViews' => $this->savedReportViews(),
        ]);
    }

    private function hasDateRange(): bool
    {
        return Carbon::hasFormat($this->startDate, 'Y-m-d')
            && Carbon::hasFormat($this->endDate, 'Y-m-d')
            && $this->endDate >= $this->startDate;
    }

    private function dateRangeBounds(): array
    {
        return [Carbon::parse($this->startDate)->startOfDay(), Carbon::parse($this->endDate)->endOfDay()];
    }
}

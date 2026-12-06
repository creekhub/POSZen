<?php

namespace App\Livewire;

use App\Livewire\Concerns\ManagesSavedReportViews;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Async;
use Livewire\Component;

class ReportProductSales extends Component
{
    use ManagesSavedReportViews;

    public array $productCategoryIds = [];
    public array $selectedProductIds = [];
    public string $productStartDate = '';
    public string $productEndDate = '';
    public array $productReport = [];

    public function mount(): void
    {
        $today = Carbon::today();
        $this->productStartDate = $today->copy()->subDays(6)->toDateString();
        $this->productEndDate = $today->toDateString();
        $this->productReport = [
            'productOptions' => [],
            'selectedProducts' => [],
            'products' => [],
            'trend' => [],
            'startDate' => $this->productStartDate,
            'endDate' => $this->productEndDate,
            'totalAmount' => 0,
            'totalProfit' => 0,
            'totalDiscount' => 0,
            'totalQuantity' => 0,
        ];
    }

    public function updatedProductCategoryIds(): void
    {
        $this->selectedProductIds = [];
    }

    public function resetFilters(): void
    {
        $today = Carbon::today();
        $this->productCategoryIds = [];
        $this->selectedProductIds = [];
        $this->productStartDate = $today->copy()->subDays(6)->toDateString();
        $this->productEndDate = $today->toDateString();
        $this->resetValidation();
        $this->searchProducts();
        $this->dispatch('product-report-filters-restored', categoryIds: [], products: []);
    }

    protected function savedReportKey(): string
    {
        return 'product-sales';
    }

    protected function captureReportFilters(): array
    {
        return [
            'productCategoryIds' => $this->productCategoryIds,
            'selectedProductIds' => $this->selectedProductIds,
            'productStartDate' => $this->productStartDate,
            'productEndDate' => $this->productEndDate,
        ];
    }

    protected function restoreReportFilters(array $filters): void
    {
        $categories = is_array($filters['productCategoryIds'] ?? null) ? $filters['productCategoryIds'] : [];
        $this->productCategoryIds = in_array('all', $categories, true)
            ? ['all']
            : DB::table('ProductGroup')->whereIn('Id', array_filter($categories, 'is_numeric'))->pluck('Id')->map(fn ($id) => (string) $id)->all();
        $productIds = is_array($filters['selectedProductIds'] ?? null) ? $filters['selectedProductIds'] : [];
        $this->selectedProductIds = DB::table('Product')
            ->whereIn('Id', array_filter($productIds, 'is_numeric'))
            ->pluck('Id')
            ->map(fn ($id) => (string) $id)
            ->all();
        $this->productStartDate = is_string($filters['productStartDate'] ?? null) && Carbon::hasFormat($filters['productStartDate'], 'Y-m-d')
            ? $filters['productStartDate']
            : Carbon::today()->subDays(6)->toDateString();
        $this->productEndDate = is_string($filters['productEndDate'] ?? null) && Carbon::hasFormat($filters['productEndDate'], 'Y-m-d')
            ? $filters['productEndDate']
            : Carbon::today()->toDateString();

        $this->searchProducts();
        $selectedProductOptions = DB::table('Product')
            ->whereIn('Id', $this->selectedProductIds)
            ->orderBy('Name')
            ->get(['Id', 'Name'])
            ->map(fn ($product) => (array) $product)
            ->all();
        $this->dispatch(
            'product-report-filters-restored',
            categoryIds: $this->productCategoryIds,
            products: $selectedProductOptions,
        );
    }

    #[Async]
    public function searchProducts(): void
    {
        $categoryRules = in_array('all', $this->productCategoryIds, true)
            ? ['productCategoryIds.*' => ['in:all']]
            : ['productCategoryIds.*' => ['integer', 'exists:ProductGroup,Id']];

        $this->validate([
            'productCategoryIds' => ['array', 'max:100'],
            'selectedProductIds' => ['array', 'max:100'],
            'selectedProductIds.*' => ['integer', 'exists:Product,Id'],
            'productStartDate' => ['required', 'date'],
            'productEndDate' => ['required', 'date', 'after_or_equal:productStartDate'],
        ] + $categoryRules);

        $this->productReport = $this->buildProductReport();

        $this->dispatch(
            'product-report-updated',
            labels: $this->productReport['trend']['labels'],
            datasets: $this->productReport['trend']['datasets'],
        );
    }

    public function exportCsv()
    {
        $this->searchProducts();
        $startDate = $this->productReport['startDate'];
        $endDate = $this->productReport['endDate'];
        $categories = in_array('all', $this->productCategoryIds, true)
            ? 'All categories'
            : DB::table('ProductGroup')
                ->whereIn('Id', array_filter($this->productCategoryIds, 'is_numeric'))
                ->orderBy('Name')
                ->pluck('Name')
                ->join(', ');
        $products = DB::table('Product')
            ->whereIn('Id', array_filter($this->selectedProductIds, 'is_numeric'))
            ->orderBy('Name')
            ->pluck('Name')
            ->join(', ');

        return response()->streamDownload(function () use ($startDate, $endDate, $categories, $products): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Date range', $startDate.' to '.$endDate]);
            fputcsv($output, ['Categories', $categories ?: 'None']);
            fputcsv($output, ['Products', $products ?: (in_array('all', $this->productCategoryIds, true) || $this->productCategoryIds !== [] ? 'All products in selected categories' : 'None')]);
            fputcsv($output, ['Product or category', 'Quantity', 'Sales', 'Profit', 'Discount']);

            foreach ($this->productReport['products'] as $product) {
                fputcsv($output, [
                    $this->safeCsvValue((string) $product['product_name']),
                    $product['total_quantity'],
                    $product['total_amount'],
                    $product['total_profit'],
                    $product['total_discount'],
                ]);
            }

            fclose($output);
        }, 'product-sales-'.$startDate.'-'.$endDate.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function render(): View
    {
        $productCategories = DB::table('ProductGroup')->orderBy('Name')->get(['Id', 'Name']);

        return view('livewire.report-product-sales', [
            'productReport' => $this->productReport,
            'productCategories' => $productCategories,
            'savedReportViews' => $this->savedReportViews(),
        ]);
    }

    private function buildProductReport(): array
    {
        $startDate = Carbon::parse($this->productStartDate)->startOfDay();
        $endDate = Carbon::parse($this->productEndDate)->startOfDay();

        if ($endDate->lessThan($startDate)) {
            [$startDate, $endDate] = [$endDate->copy(), $startDate->copy()];
        }

        $selectedProductIds = collect($this->selectedProductIds)
            ->filter(fn ($productId) => filter_var($productId, FILTER_VALIDATE_INT) !== false && (int) $productId > 0)
            ->map(fn ($productId) => (int) $productId)
            ->unique()
            ->values();
        $allCategoriesSelected = in_array('all', $this->productCategoryIds, true);
        $selectedCategoryIds = $this->selectedCategoryIds();

        if ($selectedProductIds->isEmpty() && $selectedCategoryIds !== [] && ! $allCategoriesSelected) {
            $selectedProductIds = DB::table('Product')
                ->whereIn('ProductGroupId', $selectedCategoryIds)
                ->orderBy('Name')
                ->pluck('Id')
                ->map(fn ($productId) => (int) $productId)
                ->values();
        }

        $selectedProducts = $selectedProductIds->isNotEmpty()
            ? DB::table('Product')
                ->whereIn('Id', $selectedProductIds)
                ->when($selectedCategoryIds !== [], fn ($query) => $query->whereIn('ProductGroupId', $selectedCategoryIds))
                ->orderBy('Name')
                ->get(['Id', 'Name'])
                ->map(fn ($product) => (array) $product)
                ->all()
            : [];
        $groupByCategory = $allCategoriesSelected || $selectedCategoryIds !== [];
        $groupIdColumn = $groupByCategory ? 'product_group.Id' : 'product.Id';
        $groupNameColumn = $groupByCategory ? 'product_group.Name' : 'product.Name';
        $trendGroups = $groupByCategory
            ? DB::table('ProductGroup')
                ->when(! $allCategoriesSelected, fn ($query) => $query->whereIn('Id', $selectedCategoryIds))
                ->orderBy('Name')
                ->get(['Id', 'Name'])
                ->map(fn ($category) => (array) $category)
                ->all()
            : $selectedProducts;

        $products = [];
        $dailyQuantities = collect();
        $lineAmount = 'COALESCE(item.TotalAfterDocumentDiscount, item.Total, item.PriceAfterDiscount * item.Quantity)';
        $documentSubtotals = DB::table('DocumentItem as discount_item')
            ->join('Document as subtotal_document', 'subtotal_document.Id', '=', 'discount_item.DocumentId')
            ->where('subtotal_document.DocumentTypeId', 2)
            ->whereBetween('subtotal_document.Date', [$startDate->copy()->startOfDay(), $endDate->copy()->endOfDay()])
            ->select('discount_item.DocumentId')
            ->selectRaw('COALESCE(SUM(COALESCE(discount_item.TotalAfterDocumentDiscount, discount_item.Total, discount_item.PriceAfterDiscount * discount_item.Quantity)), 0) as subtotal')
            ->groupBy('discount_item.DocumentId');
        $documentSubtotal = 'COALESCE(document_subtotal.subtotal, 0)';
        $effectiveOrderDiscount = '(CASE WHEN COALESCE(document.Discount, 0) > '.$documentSubtotal.' THEN '.$documentSubtotal.' ELSE COALESCE(document.Discount, 0) END)';
        $orderDiscountAllocation = '('.$effectiveOrderDiscount.' * '.$lineAmount.' / NULLIF('.$documentSubtotal.', 0))';
        $netAmount = '(CASE WHEN '.$lineAmount.' <= '.$orderDiscountAllocation.' THEN 0 ELSE '.$lineAmount.' - '.$orderDiscountAllocation.' END)';
        $productCost = 'COALESCE(NULLIF(item.ProductCost, 0), NULLIF(product.Cost, 0), product.LastPurchasePrice, 0)';

        if ($selectedProductIds->isNotEmpty() || $allCategoriesSelected) {
            $baseQuery = DB::table('DocumentItem as item')
                ->join('Document as document', 'document.Id', '=', 'item.DocumentId')
                ->join('Product as product', 'product.Id', '=', 'item.ProductId')
                ->leftJoin('ProductGroup as product_group', 'product_group.Id', '=', 'product.ProductGroupId')
                ->where('document.DocumentTypeId', 2)
                ->whereBetween('document.Date', [$startDate->copy()->startOfDay(), $endDate->copy()->endOfDay()])
                ->when($selectedProductIds->isNotEmpty(), fn ($query) => $query->whereIn('item.ProductId', $selectedProductIds))
                ->when($allCategoriesSelected, fn ($query) => $query->whereNotNull('product_group.Id'))
                ->when(! $allCategoriesSelected && $selectedCategoryIds !== [], fn ($query) => $query->whereIn('product.ProductGroupId', $selectedCategoryIds));

            $products = (clone $baseQuery)
                ->leftJoinSub($documentSubtotals, 'document_subtotal', 'document_subtotal.DocumentId', '=', 'document.Id')
                ->selectRaw($groupIdColumn.' as product_id, '.$groupNameColumn.' as product_name, COALESCE(SUM(item.Quantity), 0) as total_quantity')
                ->selectRaw('COALESCE(SUM('.$netAmount.'), 0) as total_amount')
                ->selectRaw('COALESCE(SUM(CASE WHEN '.$productCost.' > 0 THEN ('.$netAmount.') - ('.$productCost.') * item.Quantity ELSE 0 END), 0) as total_profit')
                ->selectRaw('COALESCE(SUM(COALESCE(item.Discount, 0) + '.$orderDiscountAllocation.'), 0) as total_discount')
                ->groupBy($groupIdColumn, $groupNameColumn)
                ->orderBy($groupNameColumn)
                ->get()
                ->map(fn ($product) => (array) $product)
                ->all();

            $dailyQuantities = (clone $baseQuery)
                ->selectRaw($groupIdColumn.' as product_id, DATE(document.Date) as sale_date, COALESCE(SUM(item.Quantity), 0) as quantity')
                ->groupBy($groupIdColumn)
                ->groupByRaw('DATE(document.Date)')
                ->orderBy('sale_date')
                ->get()
                ->groupBy('product_id')
                ->map(fn ($days) => $days->mapWithKeys(fn ($day) => [$day->sale_date => (float) $day->quantity])->all());
        }

        $trendLabels = [];

        for ($day = $startDate->copy(); $day->lessThanOrEqualTo($endDate); $day->addDay()) {
            $trendLabels[] = $day->format('M j');
        }

        $trendDatasets = array_map(function (array $group) use ($dailyQuantities, $startDate, $endDate): array {
            $dailyValues = $dailyQuantities->get($group['Id'], []);
            $values = [];

            for ($day = $startDate->copy(); $day->lessThanOrEqualTo($endDate); $day->addDay()) {
                $values[] = (float) ($dailyValues[$day->toDateString()] ?? 0);
            }

            return [
                'label' => $group['Name'],
                'data' => $values,
            ];
        }, $trendGroups);

        return [
            'productOptions' => [],
            'selectedProducts' => $selectedProducts,
            'products' => $products,
            'trend' => [
                'labels' => $trendLabels,
                'datasets' => $trendDatasets,
            ],
            'startDate' => $startDate->toDateString(),
            'endDate' => $endDate->toDateString(),
            'totalAmount' => array_sum(array_column($products, 'total_amount')),
            'totalProfit' => array_sum(array_column($products, 'total_profit')),
            'totalDiscount' => array_sum(array_column($products, 'total_discount')),
            'totalQuantity' => array_sum(array_column($products, 'total_quantity')),
        ];
    }

    private function selectedCategoryIds(): array
    {
        if (in_array('all', $this->productCategoryIds, true)) {
            return [];
        }

        return collect($this->productCategoryIds)
            ->filter(fn ($categoryId) => filter_var($categoryId, FILTER_VALIDATE_INT) !== false && (int) $categoryId > 0)
            ->map(fn ($categoryId) => (int) $categoryId)
            ->unique()
            ->values()
            ->all();
    }

    private function safeCsvValue(string $value): string
    {
        return preg_match('/^[\s\x00-\x1F]*[=+\-@]/', $value) === 1 ? "'".$value : $value;
    }
}

<?php

namespace App\Livewire;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;

class Dashboard extends Component
{
    private const DASHBOARD_WIDGET_KEYS = [
        'sales', 'purchases', 'discounts', 'receivables', 'period_receivables',
        'profit', 'starting_cash', 'credit_collected', 'cash_onhand',
    ];

    public string $taskTitle = '';
    public string $taskDescription = '';
    public string $taskDueDate = '';
    public ?int $taskCustomerId = null;
    public ?int $taskDocumentId = null;
    public string $taskCustomerSearch = '';
    public string $taskDocumentSearch = '';
    public string $taskMessage = '';
    public string $taskError = '';
    public bool $showTaskReminder = true;
    public string $calendarMonth = '';
    public string $dashboardPeriod = 'today';
    public string $dashboardStartDate = '';
    public string $dashboardEndDate = '';
    public array $dashboardWidgetOrder = self::DASHBOARD_WIDGET_KEYS;
    public array $hiddenDashboardWidgets = [];
    public bool $showCalendarCreateModal = false;
    public bool $showCalendarHolidayModal = false;
    public ?int $calendarHolidayId = null;
    public string $calendarHolidayName = '';
    public string $calendarHolidayDate = '';
    public string $calendarHolidayType = 'Regular';
    public ?int $viewingTaskId = null;
    public ?int $viewingPurchaseId = null;
    public ?int $editingTaskId = null;
    public string $editTaskTitle = '';
    public string $editTaskDescription = '';
    public string $editTaskDueDate = '';

    public function mount(): void
    {
        $today = Carbon::today();
        $this->taskDueDate = $today->toDateString();
        $this->calendarMonth = $today->format('Y-m');
        $this->dashboardStartDate = $today->toDateString();
        $this->dashboardEndDate = $today->toDateString();
        $this->loadDashboardPreferences();
    }

    public function updatedDashboardPeriod(string $period): void
    {
        $this->setDashboardPeriod($period);
    }

    public function setDashboardPeriod(string $period): void
    {
        if (! in_array($period, ['today', 'yesterday', 'last_7_days', 'this_month', 'custom'], true)) {
            return;
        }

        $today = Carbon::today();
        [$start, $end] = match ($period) {
            'yesterday' => [$today->copy()->subDay(), $today->copy()->subDay()],
            'last_7_days' => [$today->copy()->subDays(6), $today],
            'this_month' => [$today->copy()->startOfMonth(), $today],
            'custom' => [Carbon::parse($this->dashboardStartDate), Carbon::parse($this->dashboardEndDate)],
            default => [$today, $today],
        };

        $this->dashboardPeriod = $period;
        $this->dashboardStartDate = $start->toDateString();
        $this->dashboardEndDate = $end->toDateString();
        $this->persistDashboardPreferences();
    }

    public function applyDashboardDateRange(): void
    {
        $this->validate([
            'dashboardStartDate' => ['required', 'date'],
            'dashboardEndDate' => ['required', 'date', 'after_or_equal:dashboardStartDate'],
        ]);

        $this->dashboardPeriod = 'custom';
        $this->persistDashboardPreferences();
    }

    public function toggleDashboardWidget(string $widget): void
    {
        if (! in_array($widget, self::DASHBOARD_WIDGET_KEYS, true)) {
            return;
        }

        $this->hiddenDashboardWidgets = in_array($widget, $this->hiddenDashboardWidgets, true)
            ? array_values(array_diff($this->hiddenDashboardWidgets, [$widget]))
            : [...$this->hiddenDashboardWidgets, $widget];
        $this->persistDashboardPreferences();
    }

    public function moveDashboardWidget(string $widget, int $direction): void
    {
        if (! in_array($widget, self::DASHBOARD_WIDGET_KEYS, true) || ! in_array($direction, [-1, 1], true)) {
            return;
        }

        $index = array_search($widget, $this->dashboardWidgetOrder, true);
        $target = $index + $direction;

        if ($index === false || ! array_key_exists($target, $this->dashboardWidgetOrder)) {
            return;
        }

        [$this->dashboardWidgetOrder[$index], $this->dashboardWidgetOrder[$target]] = [
            $this->dashboardWidgetOrder[$target],
            $this->dashboardWidgetOrder[$index],
        ];
        $this->persistDashboardPreferences();
    }

    private function loadDashboardPreferences(): void
    {
        if (! Schema::hasTable('dashboard_preferences') || Auth::id() === null) {
            return;
        }

        $preferences = DB::table('dashboard_preferences')->where('user_id', Auth::id())->first();

        if (! $preferences) {
            return;
        }

        $storedOrder = $this->decodePreferenceArray($preferences->widget_order);
        $this->dashboardWidgetOrder = array_values(array_unique(array_merge(
            array_values(array_intersect($storedOrder, self::DASHBOARD_WIDGET_KEYS)),
            self::DASHBOARD_WIDGET_KEYS,
        )));
        $this->hiddenDashboardWidgets = array_values(array_intersect(
            $this->decodePreferenceArray($preferences->hidden_widgets),
            self::DASHBOARD_WIDGET_KEYS,
        ));

        if (in_array($preferences->date_preset, ['today', 'yesterday', 'last_7_days', 'this_month', 'custom'], true)) {
            $this->dashboardPeriod = $preferences->date_preset;
        }

        if (is_string($preferences->start_date) && Carbon::hasFormat($preferences->start_date, 'Y-m-d')) {
            $this->dashboardStartDate = $preferences->start_date;
        }

        if (is_string($preferences->end_date) && Carbon::hasFormat($preferences->end_date, 'Y-m-d')) {
            $this->dashboardEndDate = $preferences->end_date;
        }
    }

    private function persistDashboardPreferences(): void
    {
        if (! Schema::hasTable('dashboard_preferences') || Auth::id() === null) {
            return;
        }

        DB::table('dashboard_preferences')->updateOrInsert(
            ['user_id' => Auth::id()],
            [
                'widget_order' => json_encode($this->dashboardWidgetOrder, JSON_THROW_ON_ERROR),
                'hidden_widgets' => json_encode($this->hiddenDashboardWidgets, JSON_THROW_ON_ERROR),
                'date_preset' => $this->dashboardPeriod,
                'start_date' => $this->dashboardStartDate,
                'end_date' => $this->dashboardEndDate,
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );
    }

    private function decodePreferenceArray(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        $decoded = json_decode((string) $value, true);

        return is_array($decoded) ? $decoded : [];
    }

    private function dashboardWidgetOptions(): array
    {
        return [
            'sales' => 'Sales',
            'purchases' => 'Purchases',
            'discounts' => 'Discounts',
            'receivables' => 'Receivables',
            'period_receivables' => 'Receivables in period',
            'profit' => 'Profit',
            'starting_cash' => 'Starting cash',
            'credit_collected' => 'Credit collected',
            'cash_onhand' => 'Cash on hand',
        ];
    }

    private function dashboardDateBounds(): array
    {
        $today = Carbon::today();
        $start = is_string($this->dashboardStartDate) && Carbon::hasFormat($this->dashboardStartDate, 'Y-m-d')
            ? Carbon::parse($this->dashboardStartDate)->startOfDay()
            : $today->copy()->startOfDay();
        $end = is_string($this->dashboardEndDate) && Carbon::hasFormat($this->dashboardEndDate, 'Y-m-d')
            ? Carbon::parse($this->dashboardEndDate)->endOfDay()
            : $today->copy()->endOfDay();

        if ($end->lt($start)) {
            [$start, $end] = [$end->copy()->startOfDay(), $start->copy()->endOfDay()];
        }

        return [$start, $end];
    }

    public function updatedTaskCustomerSearch(string $value): void
    {
        $this->taskCustomerId = DB::table('Customer')
            ->where('Name', trim($value))
            ->where('IsEnabled', 1)
            ->where('IsCustomer', 1)
            ->value('Id');

        $this->taskCustomerId = $this->taskCustomerId ? (int) $this->taskCustomerId : null;
    }

    public function updatedTaskDocumentSearch(string $value): void
    {
        $this->taskDocumentId = DB::table('Document')
            ->where('Number', trim($value))
            ->where('DocumentTypeId', 2)
            ->value('Id');

        $this->taskDocumentId = $this->taskDocumentId ? (int) $this->taskDocumentId : null;
    }

    public function createTask(): void
    {
        $this->taskMessage = '';
        $this->taskError = '';

        $validated = $this->validate([
            'taskTitle' => ['required', 'string', 'max:255'],
            'taskDescription' => ['nullable', 'string', 'max:5000'],
            'taskDueDate' => ['required', 'date'],
            'taskCustomerId' => ['nullable', 'integer', 'exists:Customer,Id'],
            'taskDocumentId' => ['nullable', 'integer', 'exists:Document,Id'],
        ]);

        DB::table('Task')->insert([
            'Title' => $validated['taskTitle'],
            'Description' => $this->sanitizeTaskDescription($validated['taskDescription']),
            'DueDate' => $validated['taskDueDate'],
            'IsCompleted' => false,
            'UserId' => Auth::id(),
            'CustomerId' => $validated['taskCustomerId'],
            'DocumentId' => $validated['taskDocumentId'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->reset([
            'taskTitle',
            'taskDescription',
            'taskCustomerId',
            'taskDocumentId',
            'taskCustomerSearch',
            'taskDocumentSearch',
        ]);
        $this->taskDueDate = Carbon::today()->toDateString();
        $this->taskMessage = 'Task created.';
        $this->showCalendarCreateModal = false;
    }

    public function completeTask(int $taskId): void
    {
        DB::table('Task')
            ->where('Id', $taskId)
            ->where('IsCompleted', false)
            ->update([
                'IsCompleted' => true,
                'CompletedByUserId' => Auth::id(),
                'CompletedAt' => now(),
                'updated_at' => now(),
            ]);

        $this->showTaskReminder = false;
        if ($this->viewingTaskId === $taskId) {
            $this->viewingTaskId = null;
        }
    }

    public function openCalendarTaskForm(string $date): void
    {
        $validated = validator(
            ['calendarTaskDate' => $date],
            ['calendarTaskDate' => ['required', 'date']],
        )->validate();

        $this->reset([
            'taskTitle',
            'taskDescription',
            'taskCustomerId',
            'taskDocumentId',
            'taskCustomerSearch',
            'taskDocumentSearch',
        ]);
        $this->resetValidation();
        $this->taskDueDate = Carbon::parse($validated['calendarTaskDate'])->toDateString();
        $this->showCalendarCreateModal = true;
    }

    public function changeCalendarMonth(int $direction): void
    {
        if (! in_array($direction, [-1, 0, 1], true)) {
            return;
        }

        $this->calendarMonth = $direction === 0
            ? Carbon::today()->format('Y-m')
            : Carbon::parse($this->calendarMonth.'-01')->addMonths($direction)->format('Y-m');
    }

    public function openCalendarHolidayForm(?int $holidayId = null, ?string $date = null): void
    {
        $this->resetValidation();
        $this->calendarHolidayId = null;
        $this->calendarHolidayName = '';
        $this->calendarHolidayDate = $date ?? Carbon::today()->toDateString();
        $this->calendarHolidayType = 'Regular';

        if ($holidayId !== null) {
            $holiday = DB::table('CalendarHoliday')->where('Id', $holidayId)->first();

            if (! $holiday) {
                return;
            }

            $this->calendarHolidayId = (int) $holiday->Id;
            $this->calendarHolidayName = (string) $holiday->HolidayName;
            $this->calendarHolidayDate = Carbon::parse($holiday->Date)->toDateString();
            $this->calendarHolidayType = (string) $holiday->Type;
        }

        $this->showCalendarHolidayModal = true;
    }

    public function saveCalendarHoliday(): void
    {
        $validated = $this->validate([
            'calendarHolidayName' => ['required', 'string', 'max:255'],
            'calendarHolidayDate' => ['required', 'date'],
            'calendarHolidayType' => ['required', 'in:Regular,Special Non Working,Special Working'],
        ]);

        $holiday = [
            'HolidayName' => $validated['calendarHolidayName'],
            'Date' => Carbon::parse($validated['calendarHolidayDate'])->toDateString(),
            'Type' => $validated['calendarHolidayType'],
        ];

        if ($this->calendarHolidayId === null) {
            DB::table('CalendarHoliday')->insert($holiday);
            $this->taskMessage = 'Holiday created.';
        } else {
            DB::table('CalendarHoliday')->where('Id', $this->calendarHolidayId)->update($holiday);
            $this->taskMessage = 'Holiday updated.';
        }

        $this->showCalendarHolidayModal = false;
        $this->calendarHolidayId = null;
    }

    public function deleteCalendarHoliday(): void
    {
        if ($this->calendarHolidayId === null) {
            return;
        }

        DB::table('CalendarHoliday')->where('Id', $this->calendarHolidayId)->delete();
        $this->showCalendarHolidayModal = false;
        $this->calendarHolidayId = null;
        $this->taskMessage = 'Holiday deleted.';
    }

    public function closeCalendarHolidayForm(): void
    {
        $this->showCalendarHolidayModal = false;
        $this->calendarHolidayId = null;
        $this->resetValidation();
    }

    public function viewTask(int $taskId): void
    {
        $exists = DB::table('Task')
            ->where('Id', $taskId)
            ->where('IsCompleted', false)
            ->exists();

        if ($exists) {
            $this->cancelEditingTask();
            $this->viewingTaskId = $taskId;
            $this->startEditingTask($taskId);
        }
    }

    public function viewPurchase(int $purchaseId): void
    {
        $exists = DB::table('Document')
            ->where('Id', $purchaseId)
            ->where('DocumentTypeId', 1)
            ->exists();

        $this->viewingPurchaseId = $exists ? $purchaseId : null;
    }

    public function closePurchaseDetails(): void
    {
        $this->viewingPurchaseId = null;
    }

    public function closeTaskDetails(): void
    {
        $this->cancelEditingTask();
        $this->viewingTaskId = null;
        $this->showCalendarCreateModal = false;
        $this->resetValidation();
    }

    public function startEditingTask(int $taskId): void
    {
        $task = DB::table('Task')
            ->from('Task as task')
            ->leftJoin('Customer as customer', 'customer.Id', '=', 'task.CustomerId')
            ->leftJoin('Document as document', 'document.Id', '=', 'task.DocumentId')
            ->where('task.Id', $taskId)
            ->where('task.UserId', Auth::id())
            ->where('task.IsCompleted', false)
            ->select([
                'task.Id',
                'task.Title',
                'task.Description',
                'task.DueDate',
                'task.CustomerId',
                'task.DocumentId',
                'customer.Name as customer_name',
                'document.Number as document_number',
            ])
            ->first();

        if (! $task) {
            return;
        }

        $this->editingTaskId = (int) $task->Id;
        $this->editTaskTitle = (string) $task->Title;
        $this->editTaskDescription = $this->sanitizeTaskDescription($task->Description) ?? '';
        $this->editTaskDueDate = (string) $task->DueDate;
        $this->taskCustomerId = $task->CustomerId ? (int) $task->CustomerId : null;
        $this->taskDocumentId = $task->DocumentId ? (int) $task->DocumentId : null;
        $this->taskCustomerSearch = (string) ($task->customer_name ?? '');
        $this->taskDocumentSearch = (string) ($task->document_number ?? '');
    }

    public function cancelEditingTask(): void
    {
        $this->reset(['editingTaskId', 'editTaskTitle', 'editTaskDescription', 'editTaskDueDate']);
        $this->reset(['taskCustomerId', 'taskDocumentId', 'taskCustomerSearch', 'taskDocumentSearch']);
    }

    public function updateTask(): void
    {
        if (! $this->editingTaskId) {
            return;
        }

        $validated = $this->validate([
            'editTaskTitle' => ['required', 'string', 'max:255'],
            'editTaskDescription' => ['nullable', 'string', 'max:5000'],
            'editTaskDueDate' => ['required', 'date'],
            'taskCustomerId' => ['nullable', 'integer', 'exists:Customer,Id'],
            'taskDocumentId' => ['nullable', 'integer', 'exists:Document,Id'],
        ]);

        $updated = DB::table('Task')
            ->where('Id', $this->editingTaskId)
            ->where('UserId', Auth::id())
            ->where('IsCompleted', false)
            ->update([
                'Title' => $validated['editTaskTitle'],
                'Description' => $this->sanitizeTaskDescription($validated['editTaskDescription']),
                'DueDate' => $validated['editTaskDueDate'],
                'CustomerId' => $validated['taskCustomerId'],
                'DocumentId' => $validated['taskDocumentId'],
                'updated_at' => now(),
            ]);

        if ($updated) {
            $this->taskMessage = 'Task updated.';
        }

        $this->cancelEditingTask();
    }

    public function dismissTaskReminder(): void
    {
        $this->showTaskReminder = false;
    }

    public function checkTaskReminder(): void
    {
        $hasDueTaskToday = DB::table('Task')
            ->where('IsCompleted', false)
            ->whereDate('DueDate', Carbon::today())
            ->exists();

        if ($hasDueTaskToday) {
            $this->showTaskReminder = true;
        }
    }

    public function render()
    {
        $user = Auth::user();
        $today = Carbon::today();
        [$rangeStart, $rangeEnd] = $this->dashboardDateBounds();
        $sales = DB::table('Document')
            ->where('DocumentTypeId', 2);

        $todaySales = (clone $sales)
            ->whereBetween('Date', [$rangeStart, $rangeEnd])
            ->where('IsClockedOut', 0)
            ->sum('Total');

        $todayPurchases = DB::table('Document as document')
            ->join('Payment as payment', 'payment.DocumentId', '=', 'document.Id')
            ->join('PaymentType as payment_type', 'payment_type.Id', '=', 'payment.PaymentTypeId')
            ->where('document.DocumentTypeId', 1)
            ->whereBetween('payment.Date', [$rangeStart, $rangeEnd])
            ->whereRaw('LOWER(payment_type.Name) = ?', ['cash'])
            ->sum('payment.Amount');

        $todayOrderDiscount = (clone $sales)
            ->whereBetween('Date', [$rangeStart, $rangeEnd])
            ->where('IsClockedOut', 0)
            ->sum('Discount');

        $todayItemDiscount = DB::table('DocumentItem as item')
            ->join('Document as document', 'document.Id', '=', 'item.DocumentId')
            ->where('document.DocumentTypeId', 2)
            ->where('document.IsClockedOut', 0)
            ->whereBetween('document.Date', [$rangeStart, $rangeEnd])
            ->sum('item.Discount');

        $todayDiscount = (float) $todayOrderDiscount + (float) $todayItemDiscount;

        $receivableDocuments = DB::table('Document as document')
            ->leftJoin('Payment as payment', 'payment.DocumentId', '=', 'document.Id')
            ->leftJoin('PaymentType as payment_type', 'payment_type.Id', '=', 'payment.PaymentTypeId')
            ->where('document.DocumentTypeId', 2)
            ->where('document.PaidStatus', 1)
            ->selectRaw('document.Id, document.Total, COALESCE(SUM(CASE WHEN payment_type.MarkAsPaid = 1 AND LOWER(payment_type.Name) <> "credit" THEN payment.Amount ELSE 0 END), 0) as paid_amount')
            ->groupBy('document.Id', 'document.Total')
            ->get();


        $receivableTotal = $receivableDocuments->sum(fn ($document) => max(0, (float) $document->Total - (float) $document->paid_amount));


        $todayReceivableDocuments = DB::table('Document as document')
            ->leftJoin('Payment as payment', 'payment.DocumentId', '=', 'document.Id')
            ->leftJoin('PaymentType as payment_type', 'payment_type.Id', '=', 'payment.PaymentTypeId')
            ->where('document.DocumentTypeId', 2)
            ->where('document.PaidStatus', 1)
            ->where('document.IsClockedOut', 0)
            ->whereBetween('document.Date', [$rangeStart, $rangeEnd])
            ->selectRaw('document.Id, document.Total, COALESCE(SUM(CASE WHEN payment_type.MarkAsPaid = 1 AND LOWER(payment_type.Name) <> "credit" THEN payment.Amount ELSE 0 END), 0) as paid_amount')
            ->groupBy('document.Id', 'document.Total')
            ->get();

        $todayReceivableTotal = $todayReceivableDocuments->sum(fn ($document) => max(0, (float) $document->Total - (float) $document->paid_amount));

        $todayProfit = (float) DB::table('DocumentItem as item')
            ->join('Document as document', 'document.Id', '=', 'item.DocumentId')
            ->where('document.DocumentTypeId', 2)
            ->whereBetween('document.Date', [$rangeStart, $rangeEnd])
            ->whereNotNull('item.ProductCost')
            ->where('document.IsClockedOut', 0)
            ->where('item.ProductCost', '>', 0)
            ->selectRaw('COALESCE(SUM((item.PriceAfterDiscount - item.ProductCost) * item.Quantity), 0) as profit')
            ->value('profit');

        $startingCashEntries = collect();
        $startingCashToday = 0.0;

        if (DB::getSchemaBuilder()->hasTable('StartingCash')) {
            $startingCashEntries = DB::table('StartingCash')
                ->whereBetween('DateCreated', [$rangeStart, $rangeEnd])
                ->whereNull('ZReportNumber')
                ->orderByDesc('DateCreated')
                ->get()
                ->map(function ($entry) {
                    $entry->type_label = match ((int) ($entry->StartingCashType ?? 0)) {
                        0 => 'Cash In',
                        1 => 'Cash Out',
                        default => 'Other',
                    };
                    $entry->description = trim((string) ($entry->Description ?? $entry->description ?? '')) ?: 'No description';
                    $entry->amount_value = (float) ($entry->Amount ?? 0);
                    return $entry;
                });

            $startingCashToday = (float) $startingCashEntries->sum(fn ($entry) => $entry->StartingCashType == 0 ? $entry->amount_value : -$entry->amount_value);
        }



        $creditCollected = DB::table('Document as d')
                        ->join('Payment as p', 'p.DocumentId', '=', 'd.Id')
                        ->where('d.IsClockedOut', 1)
                        ->where('d.DocumentTypeId', 2)
                        ->whereBetween('p.Date', [$rangeStart, $rangeEnd])
                        ->sum('p.amount');

        $cashOnhand = ((float) $creditCollected + (float) $todaySales + (float) $startingCashToday) - ((float) $todayDiscount + (float) $todayReceivableTotal + (float) $todayPurchases);
        $startingCashAfterPurchases = (float) $startingCashToday - (float) $todayPurchases;

        $rangeStartDate = $rangeStart->toDateString();
        $rangeEndDate = $rangeEnd->toDateString();
        $rangeLabel = $rangeStart->isSameDay($rangeEnd)
            ? $rangeStart->format('M j, Y')
            : $rangeStart->format('M j, Y').' to '.$rangeEnd->format('M j, Y');
        $rangeTrend = $rangeStart->isSameDay($rangeEnd)
            ? $rangeStart->format('M j')
            : $rangeStart->format('M j').' to '.$rangeEnd->format('M j');
        $periodDescription = match ($this->dashboardPeriod) {
            'yesterday' => 'Yesterday',
            'last_7_days' => 'Last 7 days',
            'this_month' => 'This month',
            'custom' => 'Selected dates',
            default => 'Today',
        };
        $reportDates = ['startDate' => $rangeStartDate, 'endDate' => $rangeEndDate];
        $statsByKey = [
            'sales' => ['label' => 'Sales '.$periodDescription, 'value' => '₱'.number_format($todaySales, 2), 'trend' => $rangeTrend, 'icon' => 'fa-chart-line', 'iconColor' => 'bg-emerald-50 text-emerald-700', 'url' => route('reports', [...$reportDates, 'documentType' => 2])],
            'purchases' => ['label' => 'Purchases '.$periodDescription, 'value' => '₱'.number_format($todayPurchases, 2), 'trend' => $rangeTrend, 'icon' => 'fa-cart-shopping', 'iconColor' => 'bg-amber-50 text-amber-700', 'url' => route('reports', [...$reportDates, 'documentType' => 1])],
            'discounts' => ['label' => 'Discounts '.$periodDescription, 'value' => '₱'.number_format($todayDiscount, 2), 'trend' => $rangeTrend, 'icon' => 'fa-tags', 'iconColor' => 'bg-rose-50 text-rose-700', 'url' => route('reports', [...$reportDates, 'documentType' => 2]).'#report-summary'],
            'receivables' => ['label' => 'Receivables', 'value' => '₱'.number_format($receivableTotal, 2), 'trend' => 'Total outstanding', 'icon' => 'fa-file-invoice-dollar', 'iconColor' => 'bg-indigo-50 text-indigo-700', 'url' => route('reports.state-of-account')],
            'period_receivables' => ['label' => 'Receivables '.$periodDescription, 'value' => '₱'.number_format($todayReceivableTotal, 2), 'trend' => $rangeTrend, 'icon' => 'fa-calendar-day', 'iconColor' => 'bg-sky-50 text-sky-700', 'url' => route('reports.state-of-account', $reportDates)],
            'profit' => ['label' => 'Profit '.$periodDescription, 'value' => '₱'.number_format($todayProfit, 2), 'trend' => $rangeTrend, 'icon' => 'fa-arrow-trend-up', 'iconColor' => 'bg-green-50 text-green-700', 'url' => route('reports', [...$reportDates, 'documentType' => 2]).'#report-summary'],
            'starting_cash' => ['label' => 'Starting Cash', 'value' => '₱'.number_format($startingCashAfterPurchases, 2), 'trend' => $rangeTrend, 'icon' => 'fa-money-bill-wave', 'iconColor' => 'bg-slate-100 text-slate-700', 'url' => '#starting-cash'],
            'credit_collected' => ['label' => 'Credit Collected', 'value' => '₱'.number_format($creditCollected, 2), 'trend' => $rangeTrend, 'icon' => 'fa-credit-card', 'iconColor' => 'bg-cyan-50 text-cyan-700', 'url' => route('reports', [...$reportDates, 'documentType' => 2]).'#report-summary'],
            'cash_onhand' => ['label' => 'Cash Onhand', 'value' => '₱'.number_format($cashOnhand, 2), 'trend' => $rangeTrend, 'icon' => 'fa-wallet', 'iconColor' => 'bg-blue-50 text-blue-700', 'url' => '#cash-on-hand'],
        ];
        $dashboardWidgetOrder = array_values(array_merge(
            array_values(array_intersect($this->dashboardWidgetOrder, self::DASHBOARD_WIDGET_KEYS)),
            array_diff(self::DASHBOARD_WIDGET_KEYS, $this->dashboardWidgetOrder),
        ));
        $stats = collect($dashboardWidgetOrder)
            ->reject(fn ($key) => in_array($key, $this->hiddenDashboardWidgets, true))
            ->map(fn ($key) => ['key' => $key] + $statsByKey[$key])
            ->values();

        $recentTransactions = DB::table('Document as document')
            ->leftJoin('Customer as customer', 'customer.Id', '=', 'document.CustomerId')
            ->leftJoin('Payment as payment', 'payment.DocumentId', '=', 'document.Id')
            ->leftJoin('PaymentType as payment_type', 'payment_type.Id', '=', 'payment.PaymentTypeId')
            ->where('document.DocumentTypeId', 2)
            ->select([
                'document.Id',
                'document.Number',
                'document.Date',
                'document.Total',
                'customer.Name as customer_name',
                'payment_type.Name as payment_type',
            ])
            ->orderByDesc('document.Id')
            ->limit(5)
            ->get();

        $recentTransactionItems = DB::table('DocumentItem as item')
            ->join('Product as product', 'product.Id', '=', 'item.ProductId')
            ->whereIn('item.DocumentId', $recentTransactions->pluck('Id'))
            ->select([
                'item.DocumentId',
                'product.Name as product_name',
                'item.Quantity',
                'item.Price',
                'item.Discount',
                'item.Total',
            ])
            ->orderBy('product.Name')
            ->get()
            ->groupBy('DocumentId');

        $recentTransactions->each(function ($transaction) use ($recentTransactionItems): void {
            $transaction->items = $recentTransactionItems->get($transaction->Id, collect());
        });

        $latestPurchases = DB::table('Document as document')
            ->leftJoin('Customer as supplier', 'supplier.Id', '=', 'document.CustomerId')
            ->where('document.DocumentTypeId', 1)
            ->whereBetween('document.Date', [$rangeStart, $rangeEnd])
            ->select([
                'document.Id',
                'document.Number',
                'document.Date',
                'document.Total',
                'supplier.Name as supplier_name',
            ])
            ->orderByDesc('document.Date')
            ->orderByDesc('document.Id')
            ->limit(5)
            ->get();

        $latestPurchaseItems = DB::table('DocumentItem as item')
            ->join('Product as product', 'product.Id', '=', 'item.ProductId')
            ->whereIn('item.DocumentId', $latestPurchases->pluck('Id'))
            ->select([
                'item.DocumentId',
                'product.Name as product_name',
                'item.Quantity',
                'item.Price',
                'item.Discount',
                'item.Total',
            ])
            ->orderBy('product.Name')
            ->get()
            ->groupBy('DocumentId');

        $latestPurchases->each(function ($purchase) use ($latestPurchaseItems): void {
            $purchase->items = $latestPurchaseItems->get($purchase->Id, collect());
        });

        $taskCustomers = DB::table('Customer')
            ->where('IsEnabled', 1)
            ->where('IsCustomer', 1)
            ->orderBy('Name')
            ->get(['Id', 'Name']);

        $taskDocuments = DB::table('Document as document')
            ->leftJoin('Customer as customer', 'customer.Id', '=', 'document.CustomerId')
            ->where('document.DocumentTypeId', 2)
            ->orderByDesc('document.Date')
            ->orderByDesc('document.Id')
            ->limit(100)
            ->get(['document.Id', 'document.Number', 'document.Date', 'customer.Name as customer_name']);

        $taskProducts = DB::table('Product')
            ->where('IsEnabled', 1)
            ->orderBy('Name')
            ->get(['Id', 'Name']);

        $tasks = DB::table('Task as task')
            ->leftJoin('Customer as customer', 'customer.Id', '=', 'task.CustomerId')
            ->leftJoin('Document as document', 'document.Id', '=', 'task.DocumentId')
            ->where('task.IsCompleted', false)
            ->orderBy('task.DueDate')
            ->orderByDesc('task.Id')
            ->get([
                'task.Id',
                'task.UserId as user_id',
                'task.Title',
                'task.Description',
                'task.DueDate',
                'customer.Name as customer_name',
                'document.Number as document_number',
            ]);

        $tasks->each(function ($task): void {
            $task->Description = $this->sanitizeTaskDescription(str_replace(
                ['\\r\\n', '\\n', '\\r', "\r\n", "\r"],
                "\n",
                (string) $task->Description,
            ));
        });

        $dueTasks = $tasks->filter(fn ($task) => Carbon::parse($task->DueDate)->isSameDay($today));
        $calendarMonthDate = Carbon::parse($this->calendarMonth.'-01')->startOfMonth();
        $calendarStart = $calendarMonthDate->copy()->startOfWeek(Carbon::SUNDAY);
        $calendarEnd = $calendarStart->copy()->addDays(41);
        $calendarTaskGroups = $tasks->groupBy(fn ($task) => Carbon::parse($task->DueDate)->toDateString());


        //add to the calendar the purchases due link this to the customer table
        $purchasePayments = DB::table('Payment as payment')
            ->leftJoin('PaymentType as payment_type', 'payment_type.Id', '=', 'payment.PaymentTypeId')
            ->select('payment.DocumentId')
            ->selectRaw("COALESCE(SUM(CASE WHEN payment_type.MarkAsPaid = 1 AND LOWER(payment_type.Name) <> 'credit' THEN payment.Amount ELSE 0 END), 0) as paid_amount")
            ->selectRaw("MAX(CASE WHEN LOWER(payment_type.Name) = 'credit' THEN 1 ELSE 0 END) as has_credit_payment")
            ->selectRaw('COUNT(payment.Id) as payment_count')
            ->groupBy('payment.DocumentId');

        $purchasesDue = DB::table('Document as document')
            ->leftJoin('Customer as customer', 'customer.Id', '=', 'document.CustomerId')
            ->leftJoinSub($purchasePayments, 'purchase_payments', 'purchase_payments.DocumentId', '=', 'document.Id')
            ->where('document.DocumentTypeId', 1)
            ->whereBetween('document.DueDate', [$calendarStart, $calendarEnd])
            ->orderBy('document.DueDate')
            ->get(['document.Id', 'document.Number',
             'document.DueDate',
             'customer.Name as supplier_name',
             'document.Total',
             'document.PaidStatus',
             'purchase_payments.paid_amount',
             'purchase_payments.has_credit_payment',
             'purchase_payments.payment_count'])
            ->groupBy(fn ($purchase) => Carbon::parse($purchase->DueDate)->toDateString());


        $calendarHolidayGroups = DB::table('CalendarHoliday')
            ->whereDate('Date', '>=', $calendarStart->toDateString())
            ->whereDate('Date', '<=', $calendarEnd->toDateString())
            ->orderBy('Date')
            ->get(['Id', 'HolidayName', 'Date', 'Type'])
            ->groupBy(fn ($holiday) => Carbon::parse($holiday->Date)->toDateString());
        $calendarWeeks = collect(range(0, 41))
            ->map(function (int $offset) use ($calendarStart, $calendarMonthDate, $calendarTaskGroups, $calendarHolidayGroups,$purchasesDue): array {
                $date = $calendarStart->copy()->addDays($offset);
                $dateKey = $date->toDateString();

                return [
                    'date' => $dateKey,
                    'day' => $date->day,
                    'inMonth' => $date->month === $calendarMonthDate->month,
                    'isToday' => $date->isSameDay(Carbon::today()),
                    'tasks' => $calendarTaskGroups->get($dateKey, collect()),
                    'holidays' => $calendarHolidayGroups->get($dateKey, collect()),
                    'purchases' => $purchasesDue->get($dateKey, collect()),
                ];
            })
            ->chunk(7);
        $selectedPurchase = null;
        if ($this->viewingPurchaseId !== null) {
            $selectedPurchase = DB::table('Document as document')
                ->leftJoin('Customer as supplier', 'supplier.Id', '=', 'document.CustomerId')
                ->where('document.Id', $this->viewingPurchaseId)
                ->where('document.DocumentTypeId', 1)
                ->first([
                    'document.Id',
                    'document.Number',
                    'document.Total',
                    'document.Note',
                    'document.InternalNote',
                    'supplier.Name as supplier_name',
                ]);

            if ($selectedPurchase) {
                $selectedPurchase->items = DB::table('DocumentItem as item')
                    ->join('Product as product', 'product.Id', '=', 'item.ProductId')
                    ->where('item.DocumentId', $selectedPurchase->Id)
                    ->select([
                        'product.Name as product_name',
                        'item.Price',
                        'item.Quantity',
                        'item.Total',
                    ])
                    ->orderBy('product.Name')
                    ->get();
            }
        }

        $selectedTask = $tasks->firstWhere('Id', $this->viewingTaskId);

        return view('livewire.dashboard', [
            'user' => $user,
            'stats' => $stats,
            'dashboardWidgetOrder' => $dashboardWidgetOrder,
            'dashboardWidgetOptions' => $this->dashboardWidgetOptions(),
            'dashboardPeriodLabel' => $periodDescription,
            'dashboardRangeLabel' => $rangeLabel,
            'dashboardRangeStart' => $rangeStartDate,
            'dashboardRangeEnd' => $rangeEndDate,
            'cashOnhandBreakdown' => [
                'Sales' => (float) $todaySales,
                'Credit collected' => (float) $creditCollected,
                'Starting cash' => (float) $startingCashToday,
                'Discounts' => -(float) $todayDiscount,
                'Receivables' => -(float) $todayReceivableTotal,
                'Purchases' => -(float) $todayPurchases,
            ],
            'startingCashEntries' => $startingCashEntries,
            'recentTransactions' => $recentTransactions,
            'latestPurchases' => $latestPurchases,
            'taskCustomers' => $taskCustomers,
            'taskDocuments' => $taskDocuments,
            'taskProducts' => $taskProducts,
            'tasks' => $tasks,
            'dueTasks' => $dueTasks,
            'calendarWeeks' => $calendarWeeks,
            'calendarMonthLabel' => $calendarMonthDate->format('F Y'),
            'calendarHolidayId' => $this->calendarHolidayId,
            'selectedPurchase' => $selectedPurchase,
            'selectedTask' => $selectedTask,
        ]);
    }

    private function sanitizeTaskDescription(?string $description): ?string
    {
        $description = trim((string) $description);
        $sanitized = '';

        if ($description !== '') {
            if ($description === strip_tags($description)) {
                $sanitized = nl2br(e($description), false);
            } else {
                $document = new \DOMDocument('1.0', 'UTF-8');
                $previousErrorSetting = libxml_use_internal_errors(true);
                $document->loadHTML(
                    '<?xml encoding="UTF-8"><div>'.$description.'</div>',
                    LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD,
                );
                libxml_clear_errors();
                libxml_use_internal_errors($previousErrorSetting);

                $root = $document->getElementsByTagName('div')->item(0);

                if ($root) {
                    $this->sanitizeTaskNodes($root);

                    foreach ($root->childNodes as $child) {
                        $sanitized .= $document->saveHTML($child);
                    }
                } else {
                    $sanitized = e($description);
                }
            }
        }

        return trim(strip_tags($sanitized)) === '' ? null : $sanitized;
    }

    private function sanitizeTaskNodes(\DOMNode $parent): void
    {
        $allowedTags = ['a', 'br', 'em', 'li', 'ol', 'p', 's', 'strong', 'u', 'ul'];

        foreach (iterator_to_array($parent->childNodes) as $child) {
            if (! $child instanceof \DOMElement) {
                continue;
            }

            if (! in_array(strtolower($child->tagName), $allowedTags, true)) {
                $this->unwrapTaskElement($child);
                $this->sanitizeTaskNodes($parent);
                continue;
            }

            $this->sanitizeTaskAttributes($child);
            $this->sanitizeTaskNodes($child);
        }
    }

    private function unwrapTaskElement(\DOMElement $element): void
    {
        $parent = $element->parentNode;

        while ($element->firstChild) {
            $parent->insertBefore($element->firstChild, $element);
        }

        $parent->removeChild($element);
    }

    private function sanitizeTaskAttributes(\DOMElement $element): void
    {
        foreach (iterator_to_array($element->attributes) as $attribute) {
            if (strtolower($element->tagName) === 'a' && $attribute->name === 'href') {
                if (! $this->isSafeTaskLink($attribute->value)) {
                    $element->removeAttribute($attribute->name);
                }

                continue;
            }

            $element->removeAttribute($attribute->name);
        }
    }

    private function isSafeTaskLink(string $href): bool
    {
        $scheme = parse_url(trim($href), PHP_URL_SCHEME);

        return ! $scheme || in_array(strtolower($scheme), ['http', 'https', 'mailto'], true);
    }

}

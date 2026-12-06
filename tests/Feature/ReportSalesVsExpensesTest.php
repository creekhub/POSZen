<?php

namespace Tests\Feature;

use App\Livewire\ReportSalesVsExpenses;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class ReportSalesVsExpensesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-02 12:00:00');

        Schema::create('Document', function (Blueprint $table): void {
            $table->increments('Id');
            $table->integer('DocumentTypeId');
            $table->dateTime('Date');
            $table->dateTime('DateCreated')->nullable();
            $table->decimal('Total', 12, 2);
        });
        DB::table('Document')->insert([
            ['Id' => 1, 'DocumentTypeId' => 2, 'Date' => '2026-12-01 10:00:00', 'DateCreated' => '2026-12-01 10:00:00', 'Total' => 1000],
            ['Id' => 2, 'DocumentTypeId' => 1, 'Date' => '2026-12-01 11:00:00', 'DateCreated' => '2026-12-01 11:00:00', 'Total' => 300],
            ['Id' => 3, 'DocumentTypeId' => 2, 'Date' => '2026-11-30 10:00:00', 'DateCreated' => '2026-11-30 10:00:00', 'Total' => 700],
            ['Id' => 4, 'DocumentTypeId' => 1, 'Date' => '2026-11-30 11:00:00', 'DateCreated' => '2026-11-30 11:00:00', 'Total' => 200],
            ['Id' => 5, 'DocumentTypeId' => 3, 'Date' => '2026-12-01 12:00:00', 'DateCreated' => '2026-12-01 12:00:00', 'Total' => 900],
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_daily_chart_compares_sales_and_purchase_expenses_by_day(): void
    {
        $component = Livewire::test(ReportSalesVsExpenses::class)
            ->set('startDate', '2026-11-30')
            ->set('endDate', '2026-12-01')
            ->set('period', 'Daily')
            ->call('applyFilters')
            ->assertHasNoErrors()
            ->assertSee('Sales vs Expenses')
            ->assertSee('Net after purchases');

        $chart = $this->readChartData($component->html());

        $this->assertSame(['Nov 30', 'Dec 1'], $chart['labels']);
        $this->assertEquals([700, 1000], $chart['sales']);
        $this->assertEquals([200, 300], $chart['expenses']);
    }

    public function test_monthly_chart_groups_both_series_and_sums_document_counts(): void
    {
        $component = Livewire::test(ReportSalesVsExpenses::class)
            ->set('startDate', '2026-11-01')
            ->set('endDate', '2026-12-02')
            ->set('period', 'Monthly')
            ->call('applyFilters')
            ->assertHasNoErrors()
            ->assertSee('₱1,700.00')
            ->assertSee('₱500.00');

        $chart = $this->readChartData($component->html());

        $this->assertSame(['Nov 2026', 'Dec 2026'], $chart['labels']);
        $this->assertEquals([700, 1000], $chart['sales']);
        $this->assertEquals([200, 300], $chart['expenses']);
    }

    private function readChartData(string $html): array
    {
        preg_match('/data-labels="([^"]*)"/', $html, $labelMatches);
        preg_match('/data-sales="([^"]*)"/', $html, $salesMatches);
        preg_match('/data-expenses="([^"]*)"/', $html, $expenseMatches);

        return [
            'labels' => json_decode(html_entity_decode($labelMatches[1] ?? '[]', ENT_QUOTES), true, flags: JSON_THROW_ON_ERROR),
            'sales' => json_decode(html_entity_decode($salesMatches[1] ?? '[]', ENT_QUOTES), true, flags: JSON_THROW_ON_ERROR),
            'expenses' => json_decode(html_entity_decode($expenseMatches[1] ?? '[]', ENT_QUOTES), true, flags: JSON_THROW_ON_ERROR),
        ];
    }
}

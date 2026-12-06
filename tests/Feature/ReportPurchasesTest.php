<?php

namespace Tests\Feature;

use App\Livewire\ReportPurchases;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class ReportPurchasesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-02 12:00:00');

        Schema::create('Customer', function (Blueprint $table): void {
            $table->increments('Id');
            $table->string('Name');
        });
        Schema::create('Product', function (Blueprint $table): void {
            $table->increments('Id');
            $table->string('Name');
        });
        Schema::create('Document', function (Blueprint $table): void {
            $table->increments('Id');
            $table->unsignedInteger('CustomerId')->nullable();
            $table->string('Number');
            $table->dateTime('Date');
            $table->integer('DocumentTypeId');
            $table->decimal('Total', 12, 2);
        });
        Schema::create('DocumentItem', function (Blueprint $table): void {
            $table->increments('Id');
            $table->unsignedInteger('DocumentId');
            $table->unsignedInteger('ProductId');
            $table->decimal('Quantity', 12, 2);
            $table->decimal('Price', 12, 2);
            $table->decimal('Discount', 12, 2)->default(0);
            $table->decimal('Total', 12, 2)->nullable();
        });

        DB::table('Customer')->insert([
            ['Id' => 1, 'Name' => 'Northwind Supply'],
            ['Id' => 2, 'Name' => 'City Wholesale'],
        ]);
        DB::table('Product')->insert([
            ['Id' => 1, 'Name' => 'Coffee'],
            ['Id' => 2, 'Name' => 'Paper cups'],
        ]);
        DB::table('Document')->insert([
            ['Id' => 1, 'CustomerId' => 1, 'Number' => 'P-100', 'Date' => '2026-12-01 09:00:00', 'DocumentTypeId' => 1, 'Total' => 125],
            ['Id' => 2, 'CustomerId' => 2, 'Number' => 'P-101', 'Date' => '2026-11-20 09:00:00', 'DocumentTypeId' => 1, 'Total' => 75],
            ['Id' => 3, 'CustomerId' => 1, 'Number' => 'S-100', 'Date' => '2026-12-01 10:00:00', 'DocumentTypeId' => 2, 'Total' => 500],
        ]);
        DB::table('DocumentItem')->insert([
            ['DocumentId' => 1, 'ProductId' => 1, 'Quantity' => 5, 'Price' => 25, 'Discount' => 5, 'Total' => 120],
            ['DocumentId' => 2, 'ProductId' => 2, 'Quantity' => 3, 'Price' => 25, 'Discount' => 0, 'Total' => 75],
            ['DocumentId' => 3, 'ProductId' => 1, 'Quantity' => 20, 'Price' => 25, 'Discount' => 0, 'Total' => 500],
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_report_summarizes_filtered_purchase_documents_and_item_details(): void
    {
        $component = Livewire::test(ReportPurchases::class)
            ->set('startDate', '2026-12-01')
            ->set('endDate', '2026-12-02')
            ->call('applyFilters')
            ->assertHasNoErrors()
            ->assertSee('Northwind Supply')
            ->assertSee('P-100')
            ->assertSee('Coffee');

        $component
            ->assertSee('Purchase documents')
            ->assertSee('1 suppliers')
            ->assertSee('₱125.00')
            ->assertSee('₱5.00');
    }

    public function test_supplier_filter_limits_financial_summary_and_documents(): void
    {
        Livewire::test(ReportPurchases::class)
            ->set('supplierId', '2')
            ->set('startDate', '2026-11-01')
            ->set('endDate', '2026-12-02')
            ->call('applyFilters')
            ->assertHasNoErrors()
            ->assertSee('City Wholesale')
            ->assertSee('P-101')
            ->assertDontSee('P-100')
            ->assertDontSee('S-100');
    }
}

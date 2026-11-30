<?php

use App\Analytics\DashboardFilters;
use App\Analytics\MoneyTotals;
use App\Analytics\SpendingReport;
use App\Enums\InvoiceStatus;
use App\Models\Business;
use App\Models\Category;
use App\Models\Document;
use App\Models\Invoice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-11-30 09:00'));
    $this->business = Business::factory()->create();
    $this->actingAs($this->business->owner);
});

function spendInvoice(Business $business, string $issued, int $cents, array $attributes = [], ?Category $category = null): Invoice
{
    $document = Document::factory()->for($business)->create(['category_id' => $category?->id]);

    return Invoice::factory()->for($business)->for($document)->create(array_merge([
        'issue_date' => $issued,
        'due_date' => $issued,
        'currency' => 'KES',
        'total_cents' => $cents,
        'tax_cents' => null,
    ], $attributes));
}

function reportFor(Business $business, array $input = []): SpendingReport
{
    return new SpendingReport(
        DashboardFilters::fromInput($input, CarbonImmutable::parse('2026-11-30')),
        $business->currency,
    );
}

test('spending is totalled per currency for invoices issued in the period', function () {
    spendInvoice($this->business, '2026-11-05', 100000);
    spendInvoice($this->business, '2026-11-20', 50000);
    spendInvoice($this->business, '2026-10-31', 999900); // last month
    spendInvoice($this->business, '2026-11-10', 5000, ['currency' => 'USD']);

    $report = reportFor($this->business);

    expect($report->spendTotals()->all())->toBe(['KES' => 150000, 'USD' => 5000])
        ->and($report->invoiceCount())->toBe(3)
        ->and($report->averageCents())->toBe(75000)
        ->and(MoneyTotals::format($report->otherCurrencyTotals(), 'KES'))->toBe('USD 50.00');
});

test('the category and status filters narrow it down', function () {
    $rent = Category::factory()->for($this->business)->create(['name' => 'Rent', 'color' => 'rose']);

    spendInvoice($this->business, '2026-11-05', 100000, ['status' => InvoiceStatus::Paid], $rent);
    spendInvoice($this->business, '2026-11-06', 20000);
    Invoice::factory()->for($this->business)->create([
        'issue_date' => '2026-11-07', 'currency' => 'KES', 'total_cents' => 7000, 'document_id' => null,
    ]);

    expect(reportFor($this->business, ['category' => (string) $rent->id])->spendTotals()->all())->toBe(['KES' => 100000])
        ->and(reportFor($this->business, ['category' => 'none'])->spendTotals()->all())->toBe(['KES' => 27000])
        ->and(reportFor($this->business, ['status' => 'paid'])->invoiceCount())->toBe(1)
        ->and(reportFor($this->business, ['status' => 'pending'])->invoiceCount())->toBe(2);
});

test('the daily trend has every day, with gaps as zero', function () {
    spendInvoice($this->business, '2026-11-05', 100000);
    spendInvoice($this->business, '2026-11-05', 20000);

    $trend = reportFor($this->business)->trend();

    expect($trend)->toHaveCount(30)
        ->and($trend[0])->toBe(['label' => '1 Nov', 'start' => '2026-11-01', 'cents' => 0])
        ->and(collect($trend)->firstWhere('start', '2026-11-05')['cents'])->toBe(120000)
        ->and(collect($trend)->sum('cents'))->toBe(120000);
});

test('longer ranges are grouped by week or month', function () {
    spendInvoice($this->business, '2026-10-15', 40000);
    spendInvoice($this->business, '2026-11-05', 100000); // the week starting Monday 2 Nov

    $weekly = reportFor($this->business, ['range' => '90d'])->trend();
    $monthly = reportFor($this->business, ['range' => 'year'])->trend();

    expect($weekly)->toHaveCount(14)
        ->and($weekly[0]['start'])->toBe('2026-08-31')
        ->and(collect($weekly)->firstWhere('start', '2026-11-02')['cents'])->toBe(100000)
        ->and($monthly)->toHaveCount(11)
        ->and(collect($monthly)->firstWhere('start', '2026-10-01'))->toMatchArray(['label' => 'Oct 2026', 'cents' => 40000]);
});

test('spending is broken down by category, largest first', function () {
    $rent = Category::factory()->for($this->business)->create(['name' => 'Rent', 'color' => 'rose']);
    $supplies = Category::factory()->for($this->business)->create(['name' => 'Supplies', 'color' => 'amber']);

    spendInvoice($this->business, '2026-11-05', 100000, [], $rent);
    spendInvoice($this->business, '2026-11-06', 30000, [], $supplies);
    spendInvoice($this->business, '2026-11-07', 20000, [], $supplies);
    spendInvoice($this->business, '2026-11-08', 5000);

    expect(reportFor($this->business)->byCategory())->toBe([
        ['name' => 'Rent', 'color' => 'rose', 'cents' => 100000],
        ['name' => 'Supplies', 'color' => 'amber', 'cents' => 50000],
        ['name' => 'Uncategorised', 'color' => 'zinc', 'cents' => 5000],
    ]);
});

test('top suppliers count different spellings as one supplier', function () {
    spendInvoice($this->business, '2026-11-05', 100000, ['supplier_name' => 'Savannah Office Supplies Ltd']);
    spendInvoice($this->business, '2026-11-06', 50000, ['supplier_name' => 'SAVANNAH OFFICE SUPPLIES LIMITED']);
    spendInvoice($this->business, '2026-11-07', 120000, ['supplier_name' => 'Nyali Packaging Ltd']);

    $top = reportFor($this->business)->topSuppliers();

    expect($top)->toHaveCount(2)
        ->and($top[0])->toMatchArray(['cents' => 150000, 'meta' => '2 invoices'])
        ->and($top[1])->toMatchArray(['name' => 'Nyali Packaging Ltd', 'cents' => 120000, 'meta' => '1 invoice']);
});

test('spending is compared with the previous period', function () {
    spendInvoice($this->business, '2026-10-10', 100000); // inside 2–31 Oct
    spendInvoice($this->business, '2026-11-10', 150000);

    expect(reportFor($this->business)->changePercent())->toBe(50);
});

test('with nothing before, there is no comparison', function () {
    spendInvoice($this->business, '2026-11-10', 150000);

    expect(reportFor($this->business)->changePercent())->toBeNull();
});

test('documents processed are counted by Nairobi day', function () {
    Document::factory()->count(2)->for($this->business)->create(['processed_at' => '2026-11-10 08:00:00']);
    Document::factory()->for($this->business)->create(['processed_at' => '2026-10-31 20:59:00']); // 23:59 on 31 Oct in Nairobi
    Document::factory()->for($this->business)->create(['processed_at' => '2026-10-31 21:30:00']); // 00:30 on 1 Nov in Nairobi
    Document::factory()->for($this->business)->pending()->create();

    expect(reportFor($this->business)->documentsProcessed())->toBe(3);
});

test('other businesses are never included', function () {
    spendInvoice(Business::factory()->create(), '2026-11-05', 100000);

    $report = reportFor($this->business);

    expect($report->spendTotals()->all())->toBe([])
        ->and($report->topSuppliers())->toBe([])
        ->and($report->byCategory())->toBe([]);
});

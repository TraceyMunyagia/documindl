<?php

use App\Analytics\DashboardFilters;
use App\Analytics\SpendingReport;
use App\Enums\BusinessRole;
use App\Models\AuditLog;
use App\Models\Business;
use App\Models\Category;
use App\Models\Contract;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-11-30 09:00'));
    $this->business = Business::factory()->create(['name' => 'Kilimani Bakery Ltd']);
    $this->actingAs($this->business->owner);
});

/** @return list<array<string, string>> rows keyed by header */
function readCsv(string $content): array
{
    $lines = explode("\n", trim(preg_replace('/^\xEF\xBB\xBF/', '', $content)));
    $rows = array_map(fn (string $line): array => str_getcsv($line, ',', '"', ''), $lines);
    $header = array_shift($rows);

    return array_map(fn (array $row): array => array_combine($header, $row), $rows);
}

test('the invoice CSV matches the dashboard spending', function () {
    insightInvoice($this->business, '2026-11-05', 100000);
    insightInvoice($this->business, '2026-11-20', 50050);
    insightInvoice($this->business, '2026-10-15', 999900);  // outside the period
    insightInvoice(Business::factory()->create(), '2026-11-06', 777700); // another business

    $response = $this->get(route('reports.invoices'))->assertOk();
    $rows = readCsv($response->streamedContent());

    $report = new SpendingReport(DashboardFilters::fromInput([], CarbonImmutable::parse('2026-11-30')), 'KES');
    $csvCents = (int) round(collect($rows)->where('Currency', 'KES')->sum(fn (array $row): float => (float) $row['Amount']) * 100);

    expect($response->headers->get('content-type'))->toContain('text/csv')
        ->and($response->headers->get('content-disposition'))->toContain('kilimani-bakery-ltd-invoices-2026-11-01-to-2026-11-30.csv')
        ->and($rows)->toHaveCount(2)
        ->and($csvCents)->toBe($report->spendTotals()['KES'])
        ->and($rows[0]['Category'])->toBe('Uncategorised')
        ->and(AuditLog::where('action', 'report.downloaded')->count())->toBe(1);
});

test('the CSV follows the category filter', function () {
    $rent = Category::factory()->for($this->business)->create(['name' => 'Rent']);
    insightInvoice($this->business, '2026-11-05', 100000, [], $rent);
    insightInvoice($this->business, '2026-11-06', 20000);

    $rows = readCsv($this->get(route('reports.invoices', ['category' => $rent->id]))->streamedContent());

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['Category'])->toBe('Rent')
        ->and($rows[0]['Amount'])->toBe('1000.00');
});

test('spreadsheet formulas in the data are defused', function () {
    insightInvoice($this->business, '2026-11-05', 100000, ['supplier_name' => '=HYPERLINK("http://evil.test","Click")']);

    $rows = readCsv($this->get(route('reports.invoices'))->streamedContent());

    expect($rows[0]['Supplier'])->toStartWith("'=HYPERLINK");
});

test('the contract register lists every contract with its status', function () {
    Contract::factory()->for($this->business)->renewing(noticeDays: 90)->create(['title' => 'Shop lease', 'start_date' => '2026-03-11', 'end_date' => '2027-03-10']);
    Contract::factory()->for($this->business)->cancelled()->create(['title' => 'Security']);

    $rows = collect(readCsv($this->get(route('reports.contracts'))->streamedContent()))->keyBy('Title');

    expect($rows)->toHaveCount(2)
        ->and($rows['Shop lease']['Status'])->toBe('Notice due')
        ->and($rows['Shop lease']['Give notice by'])->toBe('2026-12-10')
        ->and($rows['Shop lease']['Auto-renews'])->toBe('Yes')
        ->and($rows['Security']['Status'])->toBe('Cancelled');
});

test('the spending summary downloads as a PDF', function () {
    insightInvoice($this->business, '2026-11-05', 100000);

    $response = $this->get(route('reports.summary', ['range' => 'year']))->assertOk();

    expect($response->headers->get('content-type'))->toBe('application/pdf')
        ->and($response->headers->get('content-disposition'))->toContain('spending-summary-2026-01-01-to-2026-11-30.pdf')
        ->and(substr($response->getContent(), 0, 4))->toBe('%PDF');
});

test('the summary uses the dashboard numbers', function () {
    insightInvoice($this->business, '2026-11-05', 100000);
    insightInvoice($this->business, '2026-11-06', 50000);

    $page = Livewire::test('pages::reports.index');
    $dashboard = collect(Livewire::test('pages::dashboard')->instance()->periodCards)->pluck('value', 'label');
    $summary = collect($page->instance()->summary['cards'])->pluck('value', 'label');

    expect($summary['Spending'])->toBe($dashboard['Spending'])
        ->and($summary['Invoices and receipts'])->toBe($dashboard['Invoices and receipts']);

    $page->assertSee('Download PDF');
});

test('employees cannot download reports', function () {
    $this->actingAs(memberOf($this->business, BusinessRole::Employee));

    $this->get(route('reports.invoices'))->assertForbidden();
    $this->get(route('reports.contracts'))->assertForbidden();
    $this->get(route('reports.summary'))->assertForbidden();

    Livewire::test('pages::reports.index')
        ->assertSee('Only owners and managers can download reports')
        ->assertDontSee('Download PDF');
});

<?php

use App\Enums\InvoiceStatus;
use App\Insights\Answer;
use App\Insights\InsightAnswerer;
use App\Insights\Interpretation;
use App\Models\Business;
use App\Models\Category;
use App\Models\Invoice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-11-30 09:00'));
    $this->business = Business::factory()->create();
    $this->actingAs($this->business->owner);
});

function answerFor(Business $business, array $raw): Answer
{
    $today = CarbonImmutable::parse('2026-11-30');

    return app(InsightAnswerer::class)->answer(Interpretation::fromModel($raw, $today, Category::query()->get()), $business, $today);
}

function invoicesPageCard(string $label): string
{
    return collect(Livewire::test('pages::invoices.index')->instance()->summary)->firstWhere('label', $label)['value'];
}

test('spending totals match the dashboard', function () {
    insightInvoice($this->business, '2026-11-05', 100000);
    insightInvoice($this->business, '2026-11-20', 50000);
    insightInvoice($this->business, '2026-10-15', 999900); // the previous period

    $answer = answerFor($this->business, ['intent' => 'spending_total']);
    $dashboard = collect(Livewire::test('pages::dashboard')->instance()->periodCards)->firstWhere('label', 'Spending')['value'];

    expect($answer->sentence)->toBe('You spent KES 1,500.00 in 1 Nov – 30 Nov 2026, across 2 invoices and receipts.')
        ->and($answer->sentence)->toContain($dashboard)
        ->and($answer->notes)->toBe(["That's 85% less than the previous 30 days."])
        ->and($answer->link['url'])->toBe('/dashboard?range=custom&from=2026-11-01&to=2026-11-30');
});

test('a category narrows spending, and an unknown one is explained', function () {
    $rent = Category::factory()->for($this->business)->create(['name' => 'Rent']);
    insightInvoice($this->business, '2026-11-05', 100000, [], $rent);
    insightInvoice($this->business, '2026-11-06', 20000);

    expect(answerFor($this->business, ['intent' => 'spending_total', 'category' => 'rent'])->sentence)
        ->toBe('You spent KES 1,000.00 on Rent in 1 Nov – 30 Nov 2026, across 1 invoice or receipt.');

    $unknown = answerFor($this->business, ['intent' => 'spending_total', 'category' => 'Fuel']);

    expect($unknown->sentence)->toContain('KES 1,200.00')
        ->and($unknown->notes[0])->toContain('“Fuel”');
});

test('top suppliers merge different spellings', function () {
    insightInvoice($this->business, '2026-11-05', 100000, ['supplier_name' => 'Savannah Office Supplies Ltd']);
    insightInvoice($this->business, '2026-11-06', 50000, ['supplier_name' => 'SAVANNAH OFFICE SUPPLIES LIMITED']);
    insightInvoice($this->business, '2026-11-07', 120000, ['supplier_name' => 'Nyali Packaging Ltd']);

    $answer = answerFor($this->business, ['intent' => 'top_suppliers', 'limit' => 3]);

    expect($answer->rows)->toHaveCount(2)
        ->and($answer->rows[0]['cells'][1])->toBe('2 invoices')
        ->and($answer->rows[0]['cells'][2])->toBe('KES 1,500.00');
});

test('the trend includes a chart for every month', function () {
    insightInvoice($this->business, '2026-10-15', 40000);
    insightInvoice($this->business, '2026-11-05', 100000);

    $answer = answerFor($this->business, ['intent' => 'spending_trend', 'from' => '2026-01-01']);

    expect($answer->chart)->toHaveCount(11)
        ->and($answer->sentence)->toContain('The highest month was Nov 2026, at KES 1,000.00.')
        ->and($answer->rows)->toHaveCount(2)
        ->and($answer->chartCaption)->toBe('Spending by month, 1 Jan – 30 Nov 2026');
});

test('supplier spending finds spellings and links to each invoice', function () {
    $first = insightInvoice($this->business, '2026-11-05', 100000, ['supplier_name' => 'Savannah Office Supplies Ltd']);
    insightInvoice($this->business, '2026-11-06', 50000, ['supplier_name' => 'SAVANNAH OFFICE SUPPLIES LIMITED']);
    insightInvoice($this->business, '2026-11-07', 120000, ['supplier_name' => 'Nyali Packaging Ltd']);

    $answer = answerFor($this->business, ['intent' => 'supplier_spending', 'supplier' => 'savannah']);

    expect($answer->sentence)->toBe('You spent KES 1,500.00 with suppliers matching “savannah” in 1 Nov – 30 Nov 2026, across 2 invoices.')
        ->and(collect($answer->rows)->pluck('url'))->toContain(route('invoices.show', $first, false));
});

test('supplier spending without a supplier asks which one', function () {
    $answer = answerFor($this->business, ['intent' => 'supplier_spending']);

    expect($answer->answered)->toBeFalse()
        ->and($answer->notes[0])->toContain('Which supplier?');
});

test('right now answers match the Invoices page', function () {
    $overdue = Invoice::factory()->for($this->business)->overdue()->create(['currency' => 'KES', 'total_cents' => 250000]);
    Invoice::factory()->for($this->business)->create([
        'status' => InvoiceStatus::Pending, 'issue_date' => '2026-11-25', 'due_date' => '2026-12-03', 'currency' => 'KES', 'total_cents' => 70000,
    ]);
    Invoice::factory()->for($this->business)->create([
        'status' => InvoiceStatus::Pending, 'issue_date' => '2026-11-25', 'due_date' => '2026-12-25', 'currency' => 'KES', 'total_cents' => 30000,
    ]);

    $overdueAnswer = answerFor($this->business, ['intent' => 'overdue_invoices']);
    $upcomingAnswer = answerFor($this->business, ['intent' => 'upcoming_invoices', 'days' => 7]);
    $owedAnswer = answerFor($this->business, ['intent' => 'outstanding_total']);

    expect($overdueAnswer->sentence)->toBe('1 invoice is overdue, totalling KES 2,500.00.')
        ->and($overdueAnswer->sentence)->toContain(invoicesPageCard('Overdue'))
        ->and($overdueAnswer->rows[0]['url'])->toBe(route('invoices.show', $overdue, false))
        ->and($upcomingAnswer->sentence)->toBe('1 invoice is due in the next 7 days, totalling KES 700.00.')
        ->and($upcomingAnswer->sentence)->toContain(invoicesPageCard('Due in the next 7 days'))
        ->and($owedAnswer->sentence)->toContain(invoicesPageCard('Outstanding'))
        ->and($owedAnswer->sentence)->toContain('KES 2,500.00 of that is overdue.');
});

test('waiting for approval uses the same definition as the Invoices page', function () {
    Invoice::factory()->count(3)->for($this->business)->create();

    $count = Invoice::query()->awaitingApproval()->count();
    $answer = answerFor($this->business, ['intent' => 'awaiting_approval']);

    expect($answer->rows)->toHaveCount(min($count, 10))
        ->and($answer->sentence)->toStartWith($count === 0 ? 'Nothing is waiting' : (string) $count);
});

test('other businesses never appear in an answer', function () {
    insightInvoice(Business::factory()->create(), '2026-11-05', 100000, ['supplier_name' => 'Savannah Office Supplies Ltd']);

    expect(answerFor($this->business, ['intent' => 'spending_total'])->sentence)->toStartWith('There was no spending')
        ->and(answerFor($this->business, ['intent' => 'supplier_spending', 'supplier' => 'Savannah'])->sentence)->toStartWith("I couldn't find")
        ->and(answerFor($this->business, ['intent' => 'outstanding_total'])->sentence)->toStartWith("You don't owe anything");
});

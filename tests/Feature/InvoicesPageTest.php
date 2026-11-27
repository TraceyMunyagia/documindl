<?php

use App\Enums\InvoiceStatus;
use App\Models\Business;
use App\Models\Invoice;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-11-15 09:00'));
    $this->business = Business::factory()->create();
    $this->actingAs($this->business->owner);
});

function makeInvoice(Business $business, array $attributes = []): Invoice
{
    return Invoice::factory()->for($business)->create(array_merge([
        'issue_date' => '2026-11-01',
        'due_date' => '2026-12-01',
    ], $attributes));
}

test('filters by status, kind, search and due window', function () {
    makeInvoice($this->business, [
        'supplier_name' => 'Nyali Packaging Ltd',
        'status' => InvoiceStatus::Approved,
        'approved_at' => now(),
        'due_date' => '2026-11-18',
    ]);
    makeInvoice($this->business, ['supplier_name' => 'Mlimani Electricals', 'due_date' => '2026-12-30']);
    makeInvoice($this->business, ['supplier_name' => 'Rift Valley Flour Mills', 'issue_date' => '2026-10-01', 'due_date' => '2026-11-01']);
    Invoice::factory()->for($this->business)->receipt()->create(['supplier_name' => 'Java House Kilimani']);

    Livewire::withQueryParams(['status' => 'approved'])->test('pages::invoices.index')
        ->assertSee('Nyali Packaging')->assertDontSee('Mlimani');

    Livewire::withQueryParams(['search' => 'mlimani'])->test('pages::invoices.index')
        ->assertSee('Mlimani')->assertDontSee('Nyali Packaging');

    Livewire::withQueryParams(['kind' => 'receipt'])->test('pages::invoices.index')
        ->assertSee('Java House')->assertDontSee('Nyali Packaging');

    Livewire::withQueryParams(['show' => 'overdue'])->test('pages::invoices.index')
        ->assertSee('Rift Valley')->assertDontSee('Mlimani');

    Livewire::withQueryParams(['show' => 'week'])->test('pages::invoices.index')
        ->assertSee('Nyali Packaging')->assertDontSee('Mlimani');

    Livewire::withQueryParams(['show' => 'awaiting'])->test('pages::invoices.index')
        ->assertSee('Mlimani')
        ->assertSee('Rift Valley')
        ->assertDontSee('Nyali Packaging')
        ->assertDontSee('Java House');
});

test('sorting by due date keeps receipts last in both directions', function () {
    makeInvoice($this->business, ['supplier_name' => 'Later Supplier', 'due_date' => '2026-12-20']);
    makeInvoice($this->business, ['supplier_name' => 'Sooner Supplier', 'due_date' => '2026-11-20']);
    Invoice::factory()->for($this->business)->receipt()->create(['supplier_name' => 'Receipt Supplier']);

    Livewire::test('pages::invoices.index')
        ->assertSeeInOrder(['Sooner Supplier', 'Later Supplier', 'Receipt Supplier'])
        ->call('sortBy', 'due_date')
        ->assertSeeInOrder(['Later Supplier', 'Sooner Supplier', 'Receipt Supplier']);
});

test('the summary totals unpaid invoices per currency', function () {
    makeInvoice($this->business, ['currency' => 'KES', 'total_cents' => 100000]);
    makeInvoice($this->business, ['currency' => 'KES', 'total_cents' => 50000]);
    makeInvoice($this->business, ['currency' => 'USD', 'total_cents' => 5000]);
    Invoice::factory()->for($this->business)->paid()->create(['currency' => 'KES', 'total_cents' => 999900]);

    Livewire::test('pages::invoices.index')->assertSee('KES 1,500.00 · USD 50.00');
});

test('another business\'s invoices never appear', function () {
    makeInvoice(Business::factory()->create(), ['supplier_name' => 'Their Supplier Ltd']);

    Livewire::test('pages::invoices.index')->assertDontSee('Their Supplier');
});

test('invalid url values are ignored', function () {
    makeInvoice($this->business, ['supplier_name' => 'Nyali Packaging Ltd']);

    Livewire::withQueryParams(['status' => 'hacked', 'show' => 'everything', 'sort' => 'password', 'direction' => 'sideways'])
        ->test('pages::invoices.index')
        ->assertOk()
        ->assertSee('Nyali Packaging');
});

test('the list does not run more queries for more invoices', function () {
    Invoice::factory()->count(3)->for($this->business)->create();
    $few = countQueries(fn () => $this->get(route('invoices.index'))->assertOk());

    Invoice::factory()->count(15)->for($this->business)->create();
    $many = countQueries(fn () => $this->get(route('invoices.index'))->assertOk());

    expect($many)->toBe($few);
});

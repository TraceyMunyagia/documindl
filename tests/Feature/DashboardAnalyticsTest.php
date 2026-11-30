<?php

use App\Actions\Invoices\ApproveInvoice;
use App\Enums\BusinessRole;
use App\Models\AuditLog;
use App\Models\Business;
use App\Models\Category;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\User;
use App\ValueObjects\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->business = Business::factory()->create();
    $this->owner = $this->business->owner;
    $this->actingAs($this->owner);
});

test('right now figures match the Invoices page exactly', function () {
    Invoice::factory()->count(3)->for($this->business)->create();
    Invoice::factory()->for($this->business)->overdue()->create();
    Invoice::factory()->for($this->business)->create(['currency' => 'USD', 'total_cents' => 5000]);

    $dashboard = collect(Livewire::test('pages::dashboard')->instance()->snapshot)->pluck('value', 'label');
    $invoices = collect(Livewire::test('pages::invoices.index')->instance()->summary)->pluck('value', 'label');

    foreach (['Outstanding', 'Overdue', 'Due in the next 7 days'] as $label) {
        expect($dashboard[$label])->toBe($invoices[$label]);
    }
});

test('the right now figures ignore the filters', function () {
    Invoice::factory()->count(2)->for($this->business)->create();

    $unfiltered = Livewire::test('pages::dashboard')->instance()->snapshot;
    $filtered = Livewire::withQueryParams(['range' => 'year', 'category' => 'none', 'status' => 'paid'])
        ->test('pages::dashboard')
        ->instance()
        ->snapshot;

    expect($filtered)->toBe($unfiltered);
});

test('filters live in the url and change the period', function () {
    $this->travelTo(Carbon::parse('2026-11-30 09:00'));

    Livewire::withQueryParams(['range' => 'year'])
        ->test('pages::dashboard')
        ->assertSet('range', 'year')
        ->assertSee('1 Jan – 30 Nov 2026')
        ->assertSee('Spending by month')
        ->set('range', 'custom')
        ->set('from', '2026-11-10')
        ->set('to', '2026-11-20')
        ->assertSee('10 Nov – 20 Nov 2026')
        ->assertSee('Spending by day')
        ->call('clearFilters')
        ->assertSet('range', 'month');
});

test('an empty business shows zeros and friendly messages, not errors', function () {
    Livewire::test('pages::dashboard')
        ->assertOk()
        ->assertSee('KES 0.00')
        ->assertSee('No spending in this period')
        ->assertSee('Nothing due in the next two weeks')
        ->assertSee('All clear');
});

test('the chart lists every period for screen readers', function () {
    $this->travelTo(Carbon::parse('2026-11-30 09:00'));
    Invoice::factory()->for($this->business)->create(['issue_date' => '2026-11-05', 'currency' => 'KES', 'total_cents' => 1250000]);

    Livewire::test('pages::dashboard')
        ->assertSee('Spending by day, 1 Nov – 30 Nov 2026')
        ->assertSeeInOrder(['5 Nov', 'KES 12,500.00']);
});

test('upcoming deadlines show only the next two weeks', function () {
    $this->travelTo(Carbon::parse('2026-11-30 09:00'));

    Invoice::factory()->for($this->business)->create(['supplier_name' => 'Due Soon Supplier', 'due_date' => '2026-12-03']);
    Invoice::factory()->for($this->business)->create([
        'supplier_name' => 'Much Later Supplier',
        'issue_date' => '2025-12-01',
        'due_date' => '2026-12-20',
    ]);

    Livewire::test('pages::dashboard')
        ->assertSee('Due Soon Supplier')
        ->assertDontSee('Much Later Supplier');
});

test('recent activity reads like sentences', function () {
    $manager = memberOf($this->business, BusinessRole::Manager);
    $invoice = Invoice::factory()->for($this->business)->create();

    $this->actingAs($manager);
    app(ApproveInvoice::class)->handle($invoice, $manager);

    Livewire::actingAs($manager)
        ->test('pages::dashboard')
        ->assertSeeInOrder([$manager->name, "approved {$invoice->supplier_name} {$invoice->invoice_number}"]);
});

test('the dashboard does not run more queries for more data', function () {
    $make = function (int $count): void {
        $category = Category::factory()->for($this->business)->create();

        foreach (range(1, $count) as $ignored) {
            $document = Document::factory()->for($this->business)->create(['category_id' => $category->id]);
            $invoice = Invoice::factory()->for($this->business)->for($document)->create();

            AuditLog::record('document.uploaded', $document);
            AuditLog::record('invoice.approved', $invoice);
        }
    };

    $make(2);
    $few = countQueries(fn () => $this->get(route('dashboard'))->assertOk());

    $make(15);
    $many = countQueries(fn () => $this->get(route('dashboard'))->assertOk());

    expect($many)->toBe($few);
});

test('done when: the dashboard matches the seeded data', function () {
    Storage::fake('documents');
    auth()->logout(); // The seeder runs unauthenticated, like it does from the CLI; BusinessScope would otherwise filter its queries.
    $this->seed();

    $owner = User::where('email', 'owner@documind.test')->first();
    $this->actingAs($owner);
    $bakery = $owner->currentBusiness;

    $today = now(config('documind.display_timezone'));
    $invoices = fn () => DB::table('invoices')->where('business_id', $bakery->id);
    $thisMonth = fn () => $invoices()->whereBetween('issue_date', [$today->copy()->startOfMonth()->toDateString(), $today->toDateString()]);

    $outstanding = (int) $invoices()->where('status', '!=', 'paid')->sum('total_cents');
    $spend = (int) $thisMonth()->where('currency', 'KES')->sum('total_cents');
    $count = $thisMonth()->count();
    $topSupplier = $thisMonth()
        ->where('currency', 'KES')
        ->selectRaw('supplier_key, sum(total_cents) as cents')
        ->groupBy('supplier_key')
        ->orderByDesc('cents')
        ->first();

    $page = Livewire::test('pages::dashboard')
        ->assertSee((new Money($outstanding, 'KES'))->format())
        ->assertSee((new Money($spend, 'KES'))->format());

    $dashboard = $page->instance();

    expect(collect($dashboard->periodCards)->firstWhere('label', 'Invoices and receipts')['value'])->toBe((string) $count)
        ->and(collect($dashboard->trend)->sum('cents'))->toBe($spend)
        ->and(collect($dashboard->byCategory)->sum('cents'))->toBe($spend);

    if ($topSupplier !== null) {
        expect($dashboard->topSuppliers[0]['cents'])->toBe((int) $topSupplier->cents);
    }

    Livewire::test('pages::invoices.index')->assertSee((new Money($outstanding, 'KES'))->format());
});

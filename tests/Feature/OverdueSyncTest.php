<?php

use App\Actions\Invoices\SyncOverdueInvoices;
use App\Enums\InvoiceStatus;
use App\Models\Business;
use App\Models\Invoice;
use Illuminate\Support\Carbon;

beforeEach(function () {
    // 22:30 UTC on 15 Nov is already 01:30 on 16 Nov in Nairobi.
    $this->travelTo(Carbon::parse('2026-11-15 22:30:00', 'UTC'));
    $this->business = Business::factory()->create(); // Africa/Nairobi
});

function invoiceDue(Business $business, string $due, array $attributes = []): Invoice
{
    return Invoice::factory()->for($business)->create(array_merge([
        'issue_date' => '2026-10-01',
        'due_date' => $due,
        'status' => InvoiceStatus::Pending,
    ], $attributes));
}

test('unpaid invoices past their due date become overdue, using the business timezone', function () {
    $dueYesterdayInNairobi = invoiceDue($this->business, '2026-11-15');
    $approvedAndLate = invoiceDue($this->business, '2026-11-10', ['status' => InvoiceStatus::Approved, 'approved_at' => now()]);
    $dueToday = invoiceDue($this->business, '2026-11-16');
    $paid = Invoice::factory()->for($this->business)->paid()->create();
    $receipt = Invoice::factory()->for($this->business)->receipt()->create();

    $result = app(SyncOverdueInvoices::class)->handle($this->business);

    expect($result)->toBe(['overdue' => 2, 'restored' => 0])
        ->and($dueYesterdayInNairobi->fresh()->status)->toBe(InvoiceStatus::Overdue)
        ->and($approvedAndLate->fresh()->status)->toBe(InvoiceStatus::Overdue)
        ->and($approvedAndLate->fresh()->approved_at)->not->toBeNull()
        ->and($dueToday->fresh()->status)->toBe(InvoiceStatus::Pending)
        ->and($paid->fresh()->status)->toBe(InvoiceStatus::Paid)
        ->and($receipt->fresh()->status)->toBe(InvoiceStatus::Paid);
});

test('overdue invoices with a later due date go back to their previous status', function () {
    $wasApproved = invoiceDue($this->business, '2026-12-01', ['status' => InvoiceStatus::Overdue, 'approved_at' => now()]);
    $wasPending = invoiceDue($this->business, '2026-12-01', ['status' => InvoiceStatus::Overdue]);

    $result = app(SyncOverdueInvoices::class)->handle($this->business);

    expect($result['restored'])->toBe(2)
        ->and($wasApproved->fresh()->status)->toBe(InvoiceStatus::Approved)
        ->and($wasPending->fresh()->status)->toBe(InvoiceStatus::Pending);
});

test('running it twice changes nothing the second time', function () {
    invoiceDue($this->business, '2026-11-01');

    app(SyncOverdueInvoices::class)->handle($this->business);

    expect(app(SyncOverdueInvoices::class)->handle($this->business))->toBe(['overdue' => 0, 'restored' => 0]);
});

test('only the given business is changed', function () {
    $other = invoiceDue(Business::factory()->create(), '2026-11-01');

    app(SyncOverdueInvoices::class)->handle($this->business);

    expect($other->fresh()->status)->toBe(InvoiceStatus::Pending);
});

test('the command syncs every business', function () {
    $mine = invoiceDue($this->business, '2026-11-01');
    $theirs = invoiceDue(Business::factory()->create(), '2026-11-01');

    $this->artisan('documind:sync-overdue')->assertSuccessful();

    expect($mine->fresh()->status)->toBe(InvoiceStatus::Overdue)
        ->and($theirs->fresh()->status)->toBe(InvoiceStatus::Overdue);
});

test('the scheduler runs the overdue sync, reminders and stuck-document check', function () {
    $this->artisan('schedule:list')
        ->expectsOutputToContain('documind:sync-overdue')
        ->expectsOutputToContain('documind:send-reminders')
        ->expectsOutputToContain('documind:process-pending --stuck')
        ->assertSuccessful();
});

<?php

use App\Actions\Invoices\ApproveInvoice;
use App\Enums\BusinessRole;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Models\AuditLog;
use App\Models\Business;
use App\Models\Invoice;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-11-15 09:00'));

    $this->business = Business::factory()->create();
    $this->owner = $this->business->owner;
    $this->manager = memberOf($this->business, BusinessRole::Manager);
    $this->employee = memberOf($this->business, BusinessRole::Employee);
    $this->actingAs($this->owner);

    $this->invoice = Invoice::factory()->for($this->business)->create([
        'issue_date' => '2026-11-01',
        'due_date' => '2026-11-30',
        'status' => InvoiceStatus::Pending,
    ]);
});

function invoicePage(Invoice $invoice)
{
    return Livewire::test('pages::invoices.show', ['invoice' => $invoice]);
}

test('managers can approve invoices', function () {
    Livewire::actingAs($this->manager)
        ->test('pages::invoices.show', ['invoice' => $this->invoice])
        ->call('approve')
        ->assertSee('Invoice approved.');

    $fresh = $this->invoice->fresh();

    expect($fresh->status)->toBe(InvoiceStatus::Approved)
        ->and($fresh->approved_by)->toBe($this->manager->id)
        ->and(AuditLog::where('action', 'invoice.approved')->exists())->toBeTrue();
});

test('employees cannot approve or record payments', function () {
    Livewire::actingAs($this->employee)
        ->test('pages::invoices.show', ['invoice' => $this->invoice])
        ->assertSee('Waiting for a manager or the owner')
        ->call('approve')
        ->assertForbidden();

    Livewire::actingAs($this->employee)
        ->test('pages::invoices.show', ['invoice' => $this->invoice])
        ->call('startPayment')
        ->assertForbidden();
});

test('approving an overdue invoice keeps it overdue but records the approval', function () {
    $this->invoice->forceFill(['status' => InvoiceStatus::Overdue])->save();

    invoicePage($this->invoice)->call('approve');

    expect($this->invoice->fresh()->status)->toBe(InvoiceStatus::Overdue)
        ->and($this->invoice->fresh()->approved_at)->not->toBeNull();
});

test('a payment cannot be recorded before approval', function () {
    invoicePage($this->invoice)
        ->set('paidOn', '2026-11-14')
        ->set('paymentMethod', 'mpesa')
        ->call('recordPayment')
        ->assertSee('only be recorded for an approved invoice');

    expect($this->invoice->fresh()->status)->toBe(InvoiceStatus::Pending);
});

test('recording a payment saves the date, method and reference', function () {
    app(ApproveInvoice::class)->handle($this->invoice, $this->owner);

    invoicePage($this->invoice->fresh())
        ->call('startPayment')
        ->set('paidOn', '2026-11-14')
        ->set('paymentMethod', 'mpesa')
        ->set('paymentReference', ' SKL4XYZ12 ')
        ->call('recordPayment')
        ->assertHasNoErrors()
        ->assertSee('Payment recorded.');

    $fresh = $this->invoice->fresh();

    expect($fresh->status)->toBe(InvoiceStatus::Paid)
        ->and($fresh->paid_at->toDateString())->toBe('2026-11-14')
        ->and($fresh->payment_method)->toBe(PaymentMethod::Mpesa)
        ->and($fresh->payment_reference)->toBe('SKL4XYZ12')
        ->and($fresh->paid_by)->toBe($this->owner->id);
});

test('payment dates must make sense', function (string $date) {
    app(ApproveInvoice::class)->handle($this->invoice, $this->owner);

    invoicePage($this->invoice->fresh())
        ->set('paidOn', $date)
        ->call('recordPayment')
        ->assertHasErrors('paidOn');

    expect($this->invoice->fresh()->status)->toBe(InvoiceStatus::Approved);
})->with([
    'in the future' => ['2026-11-20'],
    'before the invoice was issued' => ['2026-10-20'],
    'not a date' => ['14/11/2026'],
]);

test('only the owner can undo a payment', function () {
    $paid = Invoice::factory()->for($this->business)->create([
        'issue_date' => '2026-11-01',
        'due_date' => '2026-12-01',
        'status' => InvoiceStatus::Paid,
        'approved_at' => now(),
        'paid_at' => now(),
        'payment_method' => PaymentMethod::Cash,
    ]);

    Livewire::actingAs($this->manager)
        ->test('pages::invoices.show', ['invoice' => $paid])
        ->call('undoPayment')
        ->assertForbidden();

    $this->actingAs($this->owner);

    invoicePage($paid)->call('undoPayment')->assertSee('Payment removed');

    expect($paid->fresh()->status)->toBe(InvoiceStatus::Approved)
        ->and($paid->fresh()->paid_at)->toBeNull()
        ->and($paid->fresh()->payment_method)->toBeNull();
});

test('undoing a payment on a past-due invoice makes it overdue', function () {
    $paid = Invoice::factory()->for($this->business)->paid()->create();

    invoicePage($paid)->call('undoPayment');

    expect($paid->fresh()->status)->toBe(InvoiceStatus::Overdue);
});

test('receipts cannot be approved, paid or reopened', function () {
    $receipt = Invoice::factory()->for($this->business)->receipt()->create();

    invoicePage($receipt)
        ->assertSee('proof of a payment already made')
        ->call('approve')
        ->assertSee('can no longer be approved')
        ->call('undoPayment')
        ->assertSee('Only paid invoices can be reopened');

    expect($receipt->fresh()->status)->toBe(InvoiceStatus::Paid);
});

test('the history lists what happened', function () {
    app(ApproveInvoice::class)->handle($this->invoice, $this->owner);

    invoicePage($this->invoice->fresh())
        ->assertSee('Approved for payment')
        ->assertSee($this->owner->name);
});

test('another business gets a 404', function () {
    $this->actingAs(Business::factory()->create()->owner)
        ->get(route('invoices.show', $this->invoice))
        ->assertNotFound();
});

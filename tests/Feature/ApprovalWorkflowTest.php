<?php

use App\Actions\Documents\UploadDocument;
use App\Actions\Invoices\ApproveInvoice;
use App\Actions\Invoices\RecordPayment;
use App\Actions\Invoices\RejectInvoice;
use App\Actions\Invoices\SubmitInvoiceForApproval;
use App\Actions\Invoices\UndoPayment;
use App\Enums\ApprovalDecision;
use App\Enums\ApprovalStatus;
use App\Enums\BusinessRole;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\TaskStatus;
use App\Models\AuditLog;
use App\Models\Business;
use App\Models\Invoice;
use App\Models\InvoiceApproval;
use App\Models\Task;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-11-15 09:00'));

    $this->business = Business::factory()->create();
    $this->owner = $this->business->owner;
    $this->manager = memberOf($this->business, BusinessRole::Manager);
    $this->employee = memberOf($this->business, BusinessRole::Employee);
    $this->actingAs($this->owner);

    $this->invoice = Invoice::factory()->for($this->business)->create([
        'supplier_name' => 'Nyali Packaging Ltd',
        'issue_date' => '2026-11-01',
        'due_date' => '2026-11-30',
        'status' => InvoiceStatus::Pending,
    ]);
});

function approvalPage($user, Invoice $invoice)
{
    return Livewire::actingAs($user)->test('pages::invoices.show', ['invoice' => $invoice->fresh()]);
}

test('submitting creates an approval request and a task for an approver', function () {
    app(SubmitInvoiceForApproval::class)->handle($this->invoice, $this->employee, 'Checked against the delivery note');

    $fresh = $this->invoice->fresh();
    $task = Task::where('kind', 'approve')->sole();

    expect($fresh->approval_status)->toBe(ApprovalStatus::Submitted)
        ->and($fresh->submitted_by)->toBe($this->employee->id)
        ->and($task->assigned_to)->toBe($this->manager->id)
        ->and($task->taskable->is($this->invoice))->toBeTrue()
        ->and($task->due_date->toDateString())->toBe('2026-11-18')
        ->and(InvoiceApproval::sole()->note)->toBe('Checked against the delivery note');
});

test('the submitter cannot approve their own invoice when someone else can', function () {
    app(SubmitInvoiceForApproval::class)->handle($this->invoice, $this->manager);

    approvalPage($this->manager, $this->invoice)
        ->assertSee('someone else needs to approve it')
        ->call('approve')
        ->assertForbidden();

    expect(Task::where('kind', 'approve')->sole()->assigned_to)->toBe($this->owner->id);
});

test('an owner with nobody else to ask can approve their own submission', function () {
    $solo = Business::factory()->create();
    $invoice = Invoice::factory()->for($solo)->create();
    $this->actingAs($solo->owner);

    app(SubmitInvoiceForApproval::class)->handle($invoice, $solo->owner);
    app(ApproveInvoice::class)->handle($invoice->fresh(), $solo->owner);

    expect($invoice->fresh()->approval_status)->toBe(ApprovalStatus::Approved);
});

test('approving records the decision, closes the approval task and opens a payment task', function () {
    app(SubmitInvoiceForApproval::class)->handle($this->invoice, $this->employee);

    approvalPage($this->manager, $this->invoice)
        ->set('comment', 'Looks right')
        ->call('approve')
        ->assertSee('Invoice approved.');

    $fresh = $this->invoice->fresh();
    $approval = InvoiceApproval::sole();
    $approveTask = Task::where('kind', 'approve')->sole();
    $payTask = Task::where('kind', 'pay')->sole();

    expect($fresh->status)->toBe(InvoiceStatus::Approved)
        ->and($fresh->approval_status)->toBe(ApprovalStatus::Approved)
        ->and($fresh->approved_by)->toBe($this->manager->id)
        ->and($approval->decision)->toBe(ApprovalDecision::Approved)
        ->and($approval->comment)->toBe('Looks right')
        ->and($approval->decided_by)->toBe($this->manager->id)
        ->and($approveTask->status)->toBe(TaskStatus::Done)
        ->and($approveTask->completed_by)->toBe($this->manager->id)
        ->and($payTask->assigned_to)->toBe($this->manager->id)
        ->and($payTask->due_date->toDateString())->toBe('2026-11-30')
        ->and($payTask->status)->toBe(TaskStatus::Open);
});

test('sending back needs a reason', function () {
    app(SubmitInvoiceForApproval::class)->handle($this->invoice, $this->employee);

    approvalPage($this->manager, $this->invoice)
        ->call('startRejecting')
        ->set('comment', '')
        ->call('reject')
        ->assertHasErrors('comment');

    expect($this->invoice->fresh()->approval_status)->toBe(ApprovalStatus::Submitted);
});

test('sending back returns it to the submitter with the reason', function () {
    app(SubmitInvoiceForApproval::class)->handle($this->invoice, $this->employee);

    approvalPage($this->manager, $this->invoice)
        ->call('startRejecting')
        ->set('comment', 'The due date should be 30 Nov.')
        ->call('reject')
        ->assertHasNoErrors()
        ->assertSee('Sent back');

    $fix = Task::where('kind', 'resubmit')->sole();

    expect($this->invoice->fresh()->approval_status)->toBe(ApprovalStatus::Rejected)
        ->and($this->invoice->fresh()->status)->toBe(InvoiceStatus::Pending)
        ->and(Task::where('kind', 'approve')->sole()->status)->toBe(TaskStatus::Done)
        ->and($fix->assigned_to)->toBe($this->employee->id)
        ->and($fix->description)->toContain('The due date should be 30 Nov.')
        ->and(AuditLog::where('action', 'invoice.rejected')->exists())->toBeTrue();
});

test('the submitter corrects the details and resubmits', function () {
    app(SubmitInvoiceForApproval::class)->handle($this->invoice, $this->employee);
    app(RejectInvoice::class)->handle($this->invoice->fresh(), $this->manager, 'Wrong due date');

    approvalPage($this->employee, $this->invoice)
        ->call('startEditing')
        ->set('details.dueDate', '2026-12-05')
        ->call('saveDetails')
        ->assertHasNoErrors()
        ->set('comment', 'Fixed the due date')
        ->call('submit')
        ->assertSee('Sent for approval.');

    $fresh = $this->invoice->fresh();

    expect($fresh->due_date->toDateString())->toBe('2026-12-05')
        ->and($fresh->approval_status)->toBe(ApprovalStatus::Submitted)
        ->and(Task::where('kind', 'resubmit')->sole()->status)->toBe(TaskStatus::Done)
        ->and(Task::where('kind', 'approve')->where('status', '!=', 'done')->count())->toBe(1)
        ->and(InvoiceApproval::count())->toBe(2)
        ->and(AuditLog::where('action', 'invoice.resubmitted')->exists())->toBeTrue();
});

test('a sent-back invoice cannot be approved until it is resubmitted', function () {
    app(SubmitInvoiceForApproval::class)->handle($this->invoice, $this->employee);
    app(RejectInvoice::class)->handle($this->invoice->fresh(), $this->manager, 'Wrong due date');

    approvalPage($this->manager, $this->invoice)
        ->call('approve')
        ->assertSee('can no longer be approved');

    expect($this->invoice->fresh()->approval_status)->toBe(ApprovalStatus::Rejected);
});

test('employees cannot submit or edit invoices that are not theirs', function () {
    approvalPage($this->employee, $this->invoice)
        ->assertSee('Waiting for a manager or the owner')
        ->call('submit')
        ->assertForbidden();

    approvalPage($this->employee, $this->invoice)
        ->call('startEditing')
        ->assertForbidden();
});

test('details cannot be changed once approved', function () {
    app(ApproveInvoice::class)->handle($this->invoice, $this->owner);

    approvalPage($this->owner, $this->invoice)
        ->call('startEditing')
        ->assertSee('can only be changed before approval');
});

test('paying closes the payment task, and undoing the payment opens a new one', function () {
    app(ApproveInvoice::class)->handle($this->invoice, $this->manager);
    app(RecordPayment::class)->handle($this->invoice->fresh(), $this->manager, now(), PaymentMethod::Mpesa, 'SKL4XYZ12');

    expect(Task::where('kind', 'pay')->sole()->status)->toBe(TaskStatus::Done);

    app(UndoPayment::class)->handle($this->invoice->fresh(), $this->owner);

    $reopened = Task::where('kind', 'pay')->where('status', 'open')->sole();

    expect($reopened->assigned_to)->toBe($this->manager->id);
});

test('upload to approved by a second user, end to end', function () {
    Storage::fake('documents');
    Process::fake(['*pdftotext*' => Process::result(sampleInvoiceText().str_repeat("Line item\n", 5))]);

    $this->actingAs($this->employee);
    $document = app(UploadDocument::class)->handle(fakePdf(), $this->employee, $this->business);
    processNow($document);

    Livewire::actingAs($this->employee)
        ->test('pages::review.show', ['document' => $document->fresh()])
        ->call('save')
        ->assertHasNoErrors();

    $invoice = Invoice::where('document_id', $document->id)->sole();

    expect($invoice->approval_status)->toBe(ApprovalStatus::Submitted)
        ->and($invoice->submitted_by)->toBe($this->employee->id);

    Livewire::actingAs($this->manager)
        ->test('pages::tasks.index')
        ->assertSee("Approve {$invoice->supplier_name}");

    approvalPage($this->manager, $invoice)
        ->call('approve')
        ->assertSee('Invoice approved.');

    expect($invoice->fresh()->approved_by)->toBe($this->manager->id)
        ->and($invoice->fresh()->approved_by)->not->toBe($invoice->submitted_by);
});

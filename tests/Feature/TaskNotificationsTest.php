<?php

use App\Actions\Invoices\RejectInvoice;
use App\Actions\Invoices\SubmitInvoiceForApproval;
use App\Actions\Tasks\CreateTask;
use App\Actions\Tasks\ReassignTask;
use App\Enums\BusinessRole;
use App\Models\Business;
use App\Models\Invoice;
use App\Models\Task;
use App\Notifications\TaskAssignedNotification;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();

    $this->business = Business::factory()->create();
    $this->owner = $this->business->owner;
    $this->manager = memberOf($this->business, BusinessRole::Manager);
    $this->employee = memberOf($this->business, BusinessRole::Employee);
    $this->actingAs($this->employee);
});

test('sending an invoice for approval tells the approver', function () {
    $invoice = Invoice::factory()->for($this->business)->create();

    app(SubmitInvoiceForApproval::class)->handle($invoice, $this->employee);

    Notification::assertSentTo($this->manager, TaskAssignedNotification::class, fn ($notification) => $notification->payload['title'] === 'Invoice to approve'
        && $notification->payload['url'] === "/invoices/{$invoice->id}"
        && $notification->payload['business_id'] === $this->business->id
        && str_contains($notification->payload['body'], $this->employee->name));

    Notification::assertNotSentTo($this->employee, TaskAssignedNotification::class);
});

test('sending an invoice back tells the submitter why', function () {
    $invoice = Invoice::factory()->for($this->business)->create();
    app(SubmitInvoiceForApproval::class)->handle($invoice, $this->employee);

    app(RejectInvoice::class)->handle($invoice->fresh(), $this->manager, 'Wrong due date on this one');

    Notification::assertSentTo($this->employee, TaskAssignedNotification::class, fn ($notification) => $notification->payload['title'] === 'Invoice sent back to you'
        && str_contains($notification->payload['body'], 'Wrong due date on this one'));
});

test('nobody is told about a task they gave themselves', function () {
    app(CreateTask::class)->handle($this->business, $this->employee, 'Call the landlord');

    Notification::assertNothingSent();
});

test('reassigning a task tells the new assignee', function () {
    $task = Task::factory()->for($this->business)->create([
        'assigned_to' => $this->manager->id,
        'created_by' => $this->manager->id,
    ]);

    $this->actingAs($this->manager);
    app(ReassignTask::class)->handle($task, $this->manager, $this->owner);

    Notification::assertSentTo($this->owner, TaskAssignedNotification::class);
    Notification::assertNotSentTo($this->manager, TaskAssignedNotification::class);
});

test('email can be switched off while in-app stays on', function () {
    $this->employee->forceFill(['notification_preferences' => ['email_tasks' => false]])->save();

    $notification = TaskAssignedNotification::for(
        Task::factory()->for($this->business)->create(['assigned_to' => $this->employee->id]),
        $this->manager,
    );

    expect($notification->via($this->employee->fresh()))->toBe(['database'])
        ->and($notification->via($this->manager))->toBe(['database', 'mail']);
});

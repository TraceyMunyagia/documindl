<?php

use App\Actions\Invoices\ApproveInvoice;
use App\Attention\AttentionFlags;
use App\Enums\BusinessRole;
use App\Enums\InvoiceStatus;
use App\Models\Business;
use App\Models\Invoice;
use App\Models\Task;
use App\Notifications\InvoiceReminderNotification;
use App\Notifications\TaskReminderNotification;
use App\Reminders\DueDateReminders;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-11-15 09:00'));
    Notification::fake();

    $this->business = Business::factory()->create();
    $this->owner = $this->business->owner;
    $this->manager = memberOf($this->business, BusinessRole::Manager);
    $this->employee = memberOf($this->business, BusinessRole::Employee);
    $this->actingAs($this->owner);
});

function remind(Business $business): array
{
    return app(DueDateReminders::class)->run($business);
}

function dueInvoice(Business $business, string $due, array $attributes = []): Invoice
{
    return Invoice::factory()->for($business)->create(array_merge([
        'issue_date' => '2026-10-01',
        'due_date' => $due,
    ], $attributes));
}

test('reminders are grouped so a missed run is caught up, not skipped', function (int $days, string $key) {
    expect(DueDateReminders::reminderFor($days))->toBe($key);
})->with([
    'three days left' => [3, 'due_soon'],
    'one day left' => [1, 'due_soon'],
    'due today' => [0, 'due_today'],
    'one day late' => [-1, 'overdue_week_0'],
    'seven days late' => [-7, 'overdue_week_0'],
    'eight days late' => [-8, 'overdue_week_1'],
    'fifteen days late' => [-15, 'overdue_week_2'],
]);

test('an unapproved invoice due soon reminds the owners and managers, once', function () {
    dueInvoice($this->business, '2026-11-17');

    expect(remind($this->business)['invoices'])->toBe(2);

    Notification::assertSentTo([$this->owner, $this->manager], InvoiceReminderNotification::class, fn ($notification) => $notification->payload['title'] === 'Invoice due in 2 days'
        && str_contains($notification->payload['body'], "hasn't been approved yet"));
    Notification::assertNotSentTo($this->employee, InvoiceReminderNotification::class);

    expect(remind($this->business)['invoices'])->toBe(0);
});

test('the person holding the next step is reminded', function () {
    $invoice = dueInvoice($this->business, '2026-11-15');
    app(ApproveInvoice::class)->handle($invoice, $this->manager); // payment task → manager

    expect(remind($this->business)['invoices'])->toBe(1);

    Notification::assertSentTo($this->manager, InvoiceReminderNotification::class, fn ($notification) => $notification->payload['title'] === 'Invoice due today'
        && str_contains($notification->payload['body'], 'ready to pay'));
    Notification::assertNotSentTo($this->owner, InvoiceReminderNotification::class);
});

test('overdue reminders repeat weekly, not daily', function () {
    dueInvoice($this->business, '2026-11-14');

    expect(remind($this->business)['invoices'])->toBe(2);

    $this->travelTo(Carbon::parse('2026-11-17 09:00'));
    expect(remind($this->business)['invoices'])->toBe(0);

    $this->travelTo(Carbon::parse('2026-11-22 09:00')); // 8 days late: a new week
    expect(remind($this->business)['invoices'])->toBe(2);
});

test('paid invoices, receipts and far-off due dates are left alone', function () {
    Invoice::factory()->for($this->business)->paid()->create();
    Invoice::factory()->for($this->business)->receipt()->create();
    dueInvoice($this->business, '2026-11-25');

    expect(remind($this->business)['invoices'])->toBe(0);
    Notification::assertNothingSent();
});

test('a new due date brings fresh reminders', function () {
    $invoice = dueInvoice($this->business, '2026-11-17');
    remind($this->business);

    $invoice->update(['due_date' => '2026-11-16']);

    expect(remind($this->business)['invoices'])->toBe(2);

    Notification::assertSentTo($this->owner, InvoiceReminderNotification::class, fn ($notification) => $notification->payload['title'] === 'Invoice due tomorrow');
});

test('manual tasks that are due remind their assignee; workflow tasks do not', function () {
    Task::factory()->for($this->business)->create([
        'title' => 'Call the landlord',
        'assigned_to' => $this->employee->id,
        'due_date' => '2026-11-15',
    ]);
    Task::factory()->for($this->business)->create([
        'kind' => 'approve',
        'assigned_to' => $this->manager->id,
        'due_date' => '2026-11-15',
    ]);

    expect(remind($this->business)['tasks'])->toBe(1);

    Notification::assertSentTo($this->employee, TaskReminderNotification::class, fn ($notification) => $notification->payload['title'] === 'Task due today'
        && $notification->payload['body'] === 'Call the landlord.');
});

test('other businesses are not reminded about', function () {
    dueInvoice(Business::factory()->create(), '2026-11-16');

    expect(remind($this->business)['invoices'])->toBe(0);
});

test('reminder emails link through the notification', function () {
    $notification = InvoiceReminderNotification::for(dueInvoice($this->business, '2026-11-17'), $this->business, 2);
    $notification->id = '9a0b1c2d-0000-4000-8000-000000000001';

    $mail = $notification->toMail($this->owner);

    expect($mail->subject)->toBe("Invoice due in 2 days · {$this->business->name}")
        ->and($mail->actionUrl)->toBe(route('notifications.open', $notification->id));
});

test('done when: moving a due date to yesterday flags it and reminds on the next run', function () {
    $invoice = dueInvoice($this->business, '2026-11-30');

    Livewire::test('pages::invoices.show', ['invoice' => $invoice])
        ->call('startEditing')
        ->set('details.dueDate', '2026-11-14')
        ->call('saveDetails')
        ->assertHasNoErrors();

    expect($invoice->fresh()->status)->toBe(InvoiceStatus::Overdue)
        ->and(collect(app(AttentionFlags::class)->for($this->business))->firstWhere('key', 'overdue_invoices')?->count)->toBe(1);

    $this->artisan('documind:send-reminders')->assertSuccessful();

    Notification::assertSentTo([$this->owner, $this->manager], InvoiceReminderNotification::class, fn ($notification) => $notification->payload['title'] === 'Invoice overdue by 1 day');
});

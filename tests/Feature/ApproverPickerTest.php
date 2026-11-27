<?php

use App\Enums\ApprovalStatus;
use App\Enums\BusinessRole;
use App\Models\Business;
use App\Models\Invoice;
use App\Models\Task;
use App\Models\User;
use App\Tasks\ApproverPicker;

beforeEach(function () {
    $this->business = Business::factory()->create();
    $this->owner = $this->business->owner;
    $this->managerA = memberOf($this->business, BusinessRole::Manager);
    $this->managerB = memberOf($this->business, BusinessRole::Manager);
    $this->employee = memberOf($this->business, BusinessRole::Employee);
    $this->picker = app(ApproverPicker::class);
});

function giveTasks(Business $business, User $user, int $count, bool $done = false): void
{
    $factory = Task::factory()->count($count)->for($business);

    ($done ? $factory->done() : $factory)->create(['assigned_to' => $user->id]);
}

test('the manager with the fewest open tasks is picked', function () {
    giveTasks($this->business, $this->managerA, 2);

    expect($this->picker->pick($this->business, $this->employee)->is($this->managerB))->toBeTrue();
});

test('on a tie, managers come before the owner', function () {
    expect($this->picker->pick($this->business, $this->employee)->is($this->managerA))->toBeTrue();
});

test('the owner is picked when the managers are busier', function () {
    giveTasks($this->business, $this->managerA, 1);
    giveTasks($this->business, $this->managerB, 1);

    expect($this->picker->pick($this->business, $this->employee)->is($this->owner))->toBeTrue();
});

test('finished tasks do not count', function () {
    giveTasks($this->business, $this->managerA, 3, done: true);
    giveTasks($this->business, $this->managerB, 1);

    expect($this->picker->pick($this->business, $this->employee)->is($this->managerA))->toBeTrue();
});

test('the submitter is never picked when someone else can approve', function () {
    giveTasks($this->business, $this->managerB, 5);

    expect($this->picker->pick($this->business, $this->managerA)->is($this->owner))->toBeTrue();
});

test('the submitter is picked when nobody else can approve', function () {
    $solo = Business::factory()->create();

    expect($this->picker->pick($solo, $solo->owner)->is($solo->owner))->toBeTrue();
});

test('four eyes: nobody decides on their own submission unless they are the only approver', function () {
    $invoice = Invoice::factory()->for($this->business)->create([
        'approval_status' => ApprovalStatus::Submitted,
        'submitted_by' => $this->managerA->id,
    ]);

    expect($this->picker->mayDecide($this->managerA, $invoice))->toBeFalse()
        ->and($this->picker->mayDecide($this->managerB, $invoice))->toBeTrue()
        ->and($this->picker->mayDecide($this->owner, $invoice))->toBeTrue()
        ->and($this->picker->mayDecide($this->employee, $invoice))->toBeFalse();

    $solo = Business::factory()->create();
    $own = Invoice::factory()->for($solo)->create([
        'approval_status' => ApprovalStatus::Submitted,
        'submitted_by' => $solo->owner_id,
    ]);

    expect($this->picker->mayDecide($solo->owner, $own))->toBeTrue();
});

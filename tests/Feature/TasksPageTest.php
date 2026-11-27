<?php

use App\Enums\BusinessRole;
use App\Enums\TaskKind;
use App\Enums\TaskStatus;
use App\Models\Business;
use App\Models\Invoice;
use App\Models\Task;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-11-15 09:00'));

    $this->business = Business::factory()->create();
    $this->owner = $this->business->owner;
    $this->manager = memberOf($this->business, BusinessRole::Manager);
    $this->employee = memberOf($this->business, BusinessRole::Employee);
    $this->actingAs($this->employee);
});

function makeTask(Business $business, array $attributes = []): Task
{
    return Task::factory()->for($business)->create($attributes);
}

test('my tasks shows only my open tasks, soonest first', function () {
    makeTask($this->business, ['title' => 'Mine later', 'assigned_to' => $this->employee->id, 'due_date' => '2026-11-25']);
    makeTask($this->business, ['title' => 'Mine sooner', 'assigned_to' => $this->employee->id, 'due_date' => '2026-11-16']);
    makeTask($this->business, ['title' => 'Someone else', 'assigned_to' => $this->manager->id]);
    Task::factory()->for($this->business)->done()->create(['title' => 'Mine finished', 'assigned_to' => $this->employee->id]);

    Livewire::test('pages::tasks.index')
        ->assertSeeInOrder(['Mine sooner', 'Mine later'])
        ->assertDontSee('Someone else')
        ->assertDontSee('Mine finished')
        ->set('view', 'team')
        ->assertSee('Someone else')
        ->set('view', 'done')
        ->assertSee('Mine finished')
        ->assertDontSee('Mine sooner');
});

test('overdue tasks say so', function () {
    makeTask($this->business, ['assigned_to' => $this->employee->id, 'due_date' => '2026-11-12']);

    Livewire::test('pages::tasks.index')->assertSee('3 days overdue');
});

test('employees create tasks for themselves only', function () {
    Livewire::test('pages::tasks.index')
        ->call('startCreating')
        ->set('title', 'Call the landlord')
        ->set('dueDate', '2026-11-20')
        ->call('create')
        ->assertHasNoErrors()
        ->assertSee('Task created.');

    expect(Task::where('title', 'Call the landlord')->sole()->assigned_to)->toBe($this->employee->id);

    Livewire::test('pages::tasks.index')
        ->call('startCreating')
        ->set('title', 'Sneaky')
        ->set('assignTo', (string) $this->manager->id)
        ->call('create')
        ->assertHasErrors('assignTo');
});

test('managers can give tasks to anyone in the business, and nobody outside it', function () {
    Livewire::actingAs($this->manager)
        ->test('pages::tasks.index')
        ->call('startCreating')
        ->set('title', 'File the KRA return')
        ->set('assignTo', (string) $this->employee->id)
        ->call('create')
        ->assertHasNoErrors();

    expect(Task::where('title', 'File the KRA return')->sole()->assigned_to)->toBe($this->employee->id);

    Livewire::actingAs($this->manager)
        ->test('pages::tasks.index')
        ->call('startCreating')
        ->set('title', 'Outsider')
        ->set('assignTo', (string) Business::factory()->create()->owner_id)
        ->call('create')
        ->assertHasErrors('assignTo');
});

test('due dates cannot be in the past', function () {
    Livewire::test('pages::tasks.index')
        ->call('startCreating')
        ->set('title', 'Too late')
        ->set('dueDate', '2026-11-10')
        ->call('create')
        ->assertHasErrors('dueDate');
});

test('the assignee can start, finish and reopen a manual task', function () {
    $task = makeTask($this->business, ['assigned_to' => $this->employee->id]);

    $page = Livewire::test('pages::tasks.index')->call('start', $task->id);
    expect($task->fresh()->status)->toBe(TaskStatus::InProgress);

    $page->call('complete', $task->id);
    expect($task->fresh()->status)->toBe(TaskStatus::Done)
        ->and($task->fresh()->completed_by)->toBe($this->employee->id);

    $page->set('view', 'done')->call('reopen', $task->id);
    expect($task->fresh()->status)->toBe(TaskStatus::Open)
        ->and($task->fresh()->completed_at)->toBeNull();
});

test('employees cannot change other people\'s tasks', function () {
    $task = makeTask($this->business, ['assigned_to' => $this->manager->id, 'created_by' => $this->manager->id]);

    Livewire::test('pages::tasks.index')->call('complete', $task->id)->assertForbidden();
});

test('workflow tasks cannot be ticked off by hand', function () {
    $invoice = Invoice::factory()->for($this->business)->create();
    $task = Task::factory()->for($this->business)->for($invoice, 'taskable')->create([
        'kind' => TaskKind::Approve,
        'assigned_to' => $this->manager->id,
    ]);

    Livewire::actingAs($this->manager)
        ->test('pages::tasks.index')
        ->assertSee('Open invoice')
        ->call('complete', $task->id)
        ->assertForbidden();

    expect($task->fresh()->status)->toBe(TaskStatus::Open);
});

test('only managers reassign, and approval tasks only to people who can approve', function () {
    $general = makeTask($this->business, ['assigned_to' => $this->employee->id]);

    Livewire::test('pages::tasks.index')->call('reassign', $general->id, (string) $this->manager->id)->assertForbidden();

    $invoice = Invoice::factory()->for($this->business)->create();
    $approval = Task::factory()->for($this->business)->for($invoice, 'taskable')->create([
        'kind' => TaskKind::Approve,
        'assigned_to' => $this->manager->id,
    ]);

    Livewire::actingAs($this->manager)
        ->test('pages::tasks.index')
        ->call('reassign', $approval->id, (string) $this->employee->id)
        ->assertSee("can't approve or pay this invoice");

    expect($approval->fresh()->assigned_to)->toBe($this->manager->id);

    Livewire::actingAs($this->manager)
        ->test('pages::tasks.index')
        ->call('reassign', $approval->id, (string) $this->owner->id)
        ->assertSee('Task given to');

    expect($approval->fresh()->assigned_to)->toBe($this->owner->id);
});

test('the dashboard lists my open tasks', function () {
    makeTask($this->business, ['title' => 'Chase the Nyali invoice', 'assigned_to' => $this->employee->id]);

    $this->get(route('dashboard'))->assertOk()->assertSee('Your tasks')->assertSee('Chase the Nyali invoice');
});

test('other businesses\' tasks never appear', function () {
    makeTask(Business::factory()->create(), ['title' => 'Their task']);

    Livewire::test('pages::tasks.index')->set('view', 'team')->assertDontSee('Their task');
});

test('the list does not run more queries for more tasks', function () {
    $create = function (int $count): void {
        foreach (range(1, $count) as $ignored) {
            $invoice = Invoice::factory()->for($this->business)->create();
            Task::factory()->for($this->business)->for($invoice, 'taskable')->create([
                'kind' => TaskKind::Approve,
                'assigned_to' => $this->employee->id,
            ]);
        }
    };

    $create(2);
    $few = countQueries(fn () => $this->get(route('tasks.index'))->assertOk());

    $create(10);
    $many = countQueries(fn () => $this->get(route('tasks.index'))->assertOk());

    expect($many)->toBe($few);
});

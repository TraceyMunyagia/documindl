<?php

use App\Enums\BusinessRole;
use App\Models\Business;
use App\Models\User;
use App\Notifications\InvoiceReminderNotification;
use App\Notifications\TaskAssignedNotification;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->business = Business::factory()->create(['name' => 'Kilimani Bakery Ltd']);
    $this->owner = $this->business->owner;
    $this->actingAs($this->owner);
});

function notifyInApp(User $user, array $data = []): DatabaseNotification
{
    return $user->notifications()->create([
        'id' => (string) Str::uuid(),
        'type' => TaskAssignedNotification::class,
        'data' => array_merge([
            'kind' => 'task.assigned',
            'business_id' => $user->current_business_id,
            'business_name' => 'Kilimani Bakery Ltd',
            'title' => 'New task for you',
            'body' => 'Call the landlord.',
            'url' => '/tasks',
            'action' => 'Open your tasks',
        ], $data),
    ]);
}

test('the bell shows the unread count and latest notifications', function () {
    notifyInApp($this->owner, ['title' => 'Invoice to approve']);
    notifyInApp($this->owner, ['title' => 'Invoice due tomorrow']);

    Livewire::test('notification-bell')
        ->assertSee('2 unread')
        ->assertSee('Invoice to approve')
        ->assertSee('Invoice due tomorrow')
        ->call('markAllRead')
        ->assertDontSee('2 unread');

    expect($this->owner->unreadNotifications()->count())->toBe(0);
});

test('opening a notification marks it read and goes to its page', function () {
    $notification = notifyInApp($this->owner);

    $this->get(route('notifications.open', $notification->id))->assertRedirect('/tasks');

    expect($notification->fresh()->read_at)->not->toBeNull();
});

test('opening a notification from another of your businesses switches to it', function () {
    $other = Business::factory()->create();
    $other->members()->attach($this->owner->id, ['role' => BusinessRole::Employee->value]);

    $notification = notifyInApp($this->owner, ['business_id' => $other->id, 'url' => '/tasks']);

    $this->get(route('notifications.open', $notification->id))->assertRedirect('/tasks');

    expect($this->owner->fresh()->current_business_id)->toBe($other->id);
});

test('a business you have left is not opened', function () {
    $other = Business::factory()->create();
    $notification = notifyInApp($this->owner, ['business_id' => $other->id]);

    $this->get(route('notifications.open', $notification->id))->assertRedirect(route('dashboard'));

    expect($this->owner->fresh()->current_business_id)->toBe($this->business->id);
});

test('links never lead outside DocuMind', function (string $url) {
    $notification = notifyInApp($this->owner, ['url' => $url]);

    $this->get(route('notifications.open', $notification->id))->assertRedirect(route('dashboard'));
})->with(['https://evil.example/login', '//evil.example', 'javascript:alert(1)']);

test('other people\'s notifications cannot be opened', function () {
    $someoneElse = Business::factory()->create()->owner;
    $notification = notifyInApp($someoneElse);

    $this->get(route('notifications.open', $notification->id))->assertRedirect(route('dashboard'));

    expect($notification->fresh()->read_at)->toBeNull();
});

test('email settings are saved and respected', function () {
    Livewire::test('pages::notifications.index')
        ->assertSet('emailReminders', true)
        ->set('emailReminders', false)
        ->call('savePreferences')
        ->assertSee('Email settings saved.');

    $owner = $this->owner->fresh();

    expect($owner->wantsEmail('reminders'))->toBeFalse()
        ->and($owner->wantsEmail('tasks'))->toBeTrue()
        ->and((new InvoiceReminderNotification([]))->via($owner))->toBe(['database'])
        ->and((new TaskAssignedNotification([]))->via($owner))->toBe(['database', 'mail']);
});

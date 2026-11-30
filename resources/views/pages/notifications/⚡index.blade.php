<?php

use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts.documind')] #[Title('Notifications')] class extends Component
{
    use WithPagination;

    public bool $emailTasks = true;

    public bool $emailReminders = true;

    public ?string $notice = null;

    public function mount(): void
    {
        $user = auth()->user();

        $this->emailTasks = $user->wantsEmail('tasks');
        $this->emailReminders = $user->wantsEmail('reminders');
    }

    #[Computed]
    public function notifications()
    {
        return auth()->user()->notifications()->paginate(20);
    }

    #[Computed]
    public function unreadCount(): int
    {
        return auth()->user()->unreadNotifications()->count();
    }

    public function markAllRead(): void
    {
        auth()->user()->unreadNotifications()->update(['read_at' => now()]);

        $this->notice = 'All notifications marked as read.';
        unset($this->notifications, $this->unreadCount);
    }

    public function savePreferences(): void
    {
        auth()->user()->forceFill([
            'notification_preferences' => [
                'email_tasks' => $this->emailTasks,
                'email_reminders' => $this->emailReminders,
            ],
        ])->save();

        $this->notice = 'Email settings saved.';
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h2 class="text-xl font-semibold tracking-tight text-zinc-900">Notifications</h2>
            <p class="mt-1 text-sm text-zinc-500">Tasks given to you and due-date reminders, across all your businesses.</p>
        </div>

        @if ($this->unreadCount > 0)
            <button type="button" wire:click="markAllRead" class="rounded-lg border border-zinc-300 bg-white px-4 py-2 text-sm font-semibold text-zinc-700 hover:bg-zinc-50">
                Mark all as read
            </button>
        @endif
    </div>

    @if ($notice)
        <x-ui.notice>{{ $notice }}</x-ui.notice>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2">
            @if ($this->notifications->isEmpty())
                <x-ui.empty-state title="Nothing yet" description="You'll be notified here when someone gives you a task, or an invoice you're responsible for is nearly due.">
                    <x-slot:icon>
                        <flux:icon.bell class="size-6" />
                    </x-slot:icon>
                </x-ui.empty-state>
            @else
                <ul class="divide-y divide-zinc-100 rounded-xl border border-zinc-200 bg-white shadow-sm">
                    @foreach ($this->notifications as $notification)
                        <li wire:key="notification-{{ $notification->id }}">
                            <a
                                href="{{ route('notifications.open', $notification->id) }}"
                                @class(['flex gap-4 px-5 py-4 hover:bg-zinc-50', 'bg-indigo-50/40' => $notification->read_at === null])
                            >
                                <span @class([
                                    'mt-1.5 size-2.5 shrink-0 rounded-full',
                                    'bg-indigo-500' => $notification->read_at === null,
                                    'bg-zinc-200' => $notification->read_at !== null,
                                ])>
                                    <span class="sr-only">{{ $notification->read_at === null ? 'Unread' : 'Read' }}</span>
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span class="block text-sm font-medium text-zinc-900">{{ $notification->data['title'] ?? 'Notification' }}</span>
                                    <span class="mt-0.5 block text-sm text-zinc-600">{{ $notification->data['body'] ?? '' }}</span>
                                    <span class="mt-1 block text-xs text-zinc-400">
                                        {{ $notification->data['business_name'] ?? '' }} ·
                                        <x-ui.datetime :value="$notification->created_at" />
                                    </span>
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>

                <div class="mt-4">{{ $this->notifications->links() }}</div>
            @endif
        </div>

        <form wire:submit="savePreferences" class="h-fit space-y-4 rounded-xl border border-zinc-200 bg-white p-5 shadow-sm">
            <div>
                <h3 class="text-sm font-semibold text-zinc-900">Email me about</h3>
                <p class="mt-1 text-xs text-zinc-500">You'll always see notifications here and in the bell.</p>
            </div>

            <label class="flex items-start gap-3 text-sm">
                <input type="checkbox" wire:model="emailTasks" class="mt-0.5 rounded border-zinc-300">
                <span>
                    <span class="block font-medium text-zinc-900">Tasks given to me</span>
                    <span class="block text-xs text-zinc-500">Invoices to approve or pay, invoices sent back, and tasks from teammates</span>
                </span>
            </label>

            <label class="flex items-start gap-3 text-sm">
                <input type="checkbox" wire:model="emailReminders" class="mt-0.5 rounded border-zinc-300">
                <span>
                    <span class="block font-medium text-zinc-900">Due-date reminders</span>
                    <span class="block text-xs text-zinc-500">Invoices due soon or overdue, and my tasks that are due</span>
                </span>
            </label>

            <button type="submit" class="w-full rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500">Save</button>
        </form>
    </div>
</div>

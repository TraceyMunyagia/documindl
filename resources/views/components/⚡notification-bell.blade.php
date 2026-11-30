<?php

use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    #[Computed]
    public function unreadCount(): int
    {
        return auth()->user()->unreadNotifications()->count();
    }

    #[Computed]
    public function latest()
    {
        return auth()->user()->notifications()->limit(6)->get();
    }

    public function markAllRead(): void
    {
        auth()->user()->unreadNotifications()->update(['read_at' => now()]);

        unset($this->unreadCount, $this->latest);
    }
};
?>

<div
    class="relative"
    x-data="{ open: false }"
    @click.outside="open = false"
    @keydown.escape.window="open = false"
    wire:poll.60s.visible
>
    <button
        type="button"
        @click="open = ! open"
        :aria-expanded="open.toString()"
        aria-label="Notifications{{ $this->unreadCount > 0 ? ' (' . $this->unreadCount . ' unread)' : '' }}"
        class="relative rounded-full p-2 text-zinc-600 hover:bg-zinc-100"
    >
        <flux:icon.bell class="size-5" />
        @if ($this->unreadCount > 0)
            <span class="absolute -right-0.5 -top-0.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-rose-600 px-1 text-[11px] font-semibold text-white" aria-hidden="true">
                {{ $this->unreadCount > 9 ? '9+' : $this->unreadCount }}
            </span>
        @endif
    </button>

    <div
        x-show="open"
        x-cloak
        x-transition.origin.top.right
        class="absolute right-0 z-50 mt-2 w-80 rounded-xl border border-zinc-200 bg-white shadow-lg"
    >
        <div class="flex items-center justify-between border-b border-zinc-100 px-4 py-3">
            <p class="text-sm font-semibold text-zinc-900">Notifications</p>
            @if ($this->unreadCount > 0)
                <button type="button" wire:click="markAllRead" class="text-xs font-medium text-indigo-600 hover:text-indigo-500">Mark all read</button>
            @endif
        </div>

        <ul class="max-h-96 divide-y divide-zinc-100 overflow-y-auto">
            @forelse ($this->latest as $notification)
                <li wire:key="bell-{{ $notification->id }}">
                    <a href="{{ route('notifications.open', $notification->id) }}" class="flex gap-3 px-4 py-3 hover:bg-zinc-50">
                        <span @class([
                            'mt-1.5 size-2 shrink-0 rounded-full',
                            'bg-indigo-500' => $notification->read_at === null,
                            'bg-transparent' => $notification->read_at !== null,
                        ]) aria-hidden="true"></span>
                        <span class="min-w-0">
                            <span class="block text-sm font-medium text-zinc-900">{{ $notification->data['title'] ?? 'Notification' }}</span>
                            <span class="mt-0.5 line-clamp-2 block text-xs text-zinc-600">{{ $notification->data['body'] ?? '' }}</span>
                            <span class="mt-1 block text-[11px] text-zinc-400">
                                {{ $notification->data['business_name'] ?? '' }} · {{ $notification->created_at->diffForHumans() }}
                            </span>
                        </span>
                    </a>
                </li>
            @empty
                <li class="px-4 py-6 text-center text-sm text-zinc-500">You're all caught up.</li>
            @endforelse
        </ul>

        <a href="{{ route('notifications.index') }}" wire:navigate class="block border-t border-zinc-100 px-4 py-2.5 text-center text-sm font-medium text-indigo-600 hover:bg-zinc-50">
            See all notifications
        </a>
    </div>
</div>

<?php

use App\Attention\AttentionFlags;
use App\Enums\DocumentStatus;
use App\Enums\InvoiceStatus;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Task;
use App\ValueObjects\Money;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.documind')] #[Title('Dashboard')] class extends Component
{
    #[Computed]
    public function greeting(): string
    {
        $hour = now(config('documind.display_timezone'))->hour;

        return match (true) {
            $hour < 12 => 'Good morning',
            $hour < 17 => 'Good afternoon',
            default => 'Good evening',
        };
    }

    /** @return list<array{label: string, value: string, hint: string}> */
    #[Computed]
    public function stats(): array
    {
        $business = auth()->user()->currentBusiness;

        // No business_id filters needed: the global scope adds them.
        $outstanding = new Money((int) Invoice::query()->outstanding()->sum('total_cents'), $business->currency);

        return [
            [
                'label' => 'Documents processed',
                'value' => (string) Document::query()->where('status', DocumentStatus::Completed->value)->count(),
                'hint' => 'Marked complete after processing (Week 6)',
            ],
            [
                'label' => 'Awaiting approval',
                'value' => (string) Invoice::query()->awaitingApproval()->count(),
                'hint' => 'Approve them on the Invoices page',
            ],
            [
                'label' => 'Overdue invoices',
                'value' => (string) Invoice::query()->overdue()->count(),
                'hint' => 'Reminders go out every morning',
            ],
            [
                'label' => 'Outstanding',
                'value' => $outstanding->format(),
                'hint' => 'Unpaid invoice total',
            ],
        ];
    }

       #[Computed]
    public function recentDocuments()
    {
        return Document::query()->latest()->limit(5)->get();
    }

    #[Computed]
    public function myTasks()
    {
        return Task::query()
            ->open()
            ->where('assigned_to', auth()->id())
            ->with('taskable')
            ->orderByRaw('due_date asc nulls last')
            ->limit(5)
            ->get();
    }
        /** @return list<\App\Attention\Flag> */
    #[Computed]
    public function flags(): array
    {
        return app(AttentionFlags::class)->for(auth()->user()->currentBusiness);
    }

    /** @return list<array{label: string, done: bool, week: int|null}> */
    #[Computed]
    public function milestones(): array
    {
        return [
            ['label' => 'Create your account and verify your email', 'done' => true, 'week' => null],
            ['label' => 'Set up your business workspace', 'done' => true, 'week' => null],
            ['label' => 'Upload your first invoice or receipt', 'done' => Document::query()->whereNotNull('path')->exists(), 'week' => 4],
            ['label' => 'Review AI-extracted fields and save', 'done' => \App\Models\DocumentExtraction::query()->whereNotNull('verified_at')->exists(), 'week' => 8],
        ];
    }
};
?>

<div class="space-y-8">
    <div>
        <h2 class="text-2xl font-semibold tracking-tight text-zinc-900">
            {{ $this->greeting }}, {{ str(auth()->user()->name)->before(' ') }}
        </h2>
        <p class="mt-1 text-sm text-zinc-500">Here's an overview of your business documents.</p>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ($this->stats as $stat)
            <x-ui.stat-card :label="$stat['label']" :value="$stat['value']" :hint="$stat['hint']" />
        @endforeach
    </div>

            <div class="rounded-xl border border-zinc-200 bg-white shadow-sm">
        <div class="border-b border-zinc-100 px-5 py-4">
            <h3 class="text-sm font-semibold text-zinc-900">Needs attention</h3>
        </div>

        @if ($this->flags === [])
            <p class="flex items-center gap-2 px-5 py-4 text-sm text-emerald-700">
                <flux:icon.check-circle class="size-5" />
                All clear. Nothing needs attention right now.
            </p>
        @else
            <ul class="divide-y divide-zinc-100">
                @foreach ($this->flags as $flag)
                    <li wire:key="flag-{{ $flag->key }}">
                        <a href="{{ $flag->url }}" wire:navigate class="flex items-center gap-4 px-5 py-3 hover:bg-zinc-50">
                            <span @class([
                                'flex size-9 shrink-0 items-center justify-center rounded-full text-sm font-semibold',
                                'bg-rose-50 text-rose-700' => $flag->tone === 'danger',
                                'bg-amber-50 text-amber-800' => $flag->tone === 'warning',
                                'bg-sky-50 text-sky-700' => $flag->tone === 'info',
                            ])>{{ $flag->count }}</span>
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm font-medium text-zinc-900">{{ $flag->label }}</span>
                                <span class="block text-xs text-zinc-500">{{ $flag->hint }}</span>
                            </span>
                            <flux:icon.chevron-right class="size-4 shrink-0 text-zinc-400" />
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>

    @if ($this->myTasks->isNotEmpty())
        <div class="rounded-xl border border-zinc-200 bg-white shadow-sm">
            <div class="flex items-center justify-between border-b border-zinc-100 px-5 py-4">
                <h3 class="text-sm font-semibold text-zinc-900">Your tasks</h3>
                <a href="{{ route('tasks.index') }}" wire:navigate class="text-xs font-medium text-indigo-600 hover:text-indigo-500">View all</a>
            </div>
            <ul class="divide-y divide-zinc-100">
                @foreach ($this->myTasks as $task)
                    <li class="flex items-center justify-between gap-4 px-5 py-3 text-sm" wire:key="my-task-{{ $task->id }}">
                        @if ($task->taskable instanceof \App\Models\Invoice)
                            <a href="{{ route('invoices.show', $task->taskable) }}" wire:navigate class="min-w-0 truncate font-medium text-zinc-900 hover:text-indigo-600">{{ $task->title }}</a>
                        @else
                            <a href="{{ route('tasks.index') }}" wire:navigate class="min-w-0 truncate font-medium text-zinc-900 hover:text-indigo-600">{{ $task->title }}</a>
                        @endif
                        <x-task.due :task="$task" />
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
                @if ($this->recentDocuments->isEmpty())
            <x-ui.empty-state
                class="lg:col-span-2"
                title="No documents yet"
                description="Upload invoices and receipts, and DocuMind will extract the supplier, amounts and due dates for you to review."
            >
                <x-slot:icon>
                    <flux:icon.document-text class="size-6" />
                </x-slot:icon>

                <x-slot:action>
                    <a href="{{ route('documents.upload') }}" wire:navigate class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500">
                        Upload a document
                    </a>
                </x-slot:action>
            </x-ui.empty-state>
        @else
            <div class="rounded-xl border border-zinc-200 bg-white shadow-sm lg:col-span-2">
                <div class="flex items-center justify-between border-b border-zinc-100 px-5 py-4">
                    <h3 class="text-sm font-semibold text-zinc-900">Recent documents</h3>
                    <a href="{{ route('documents.index') }}" wire:navigate class="text-xs font-medium text-indigo-600 hover:text-indigo-500">View all</a>
                </div>
                <ul class="divide-y divide-zinc-100">
                    @foreach ($this->recentDocuments as $document)
                        <li class="flex items-center gap-4 px-5 py-3 text-sm" wire:key="doc-{{ $document->id }}">
                            <flux:icon.document-text class="size-5 shrink-0 text-zinc-400" />
                            <div class="min-w-0 flex-1">
                                <p class="truncate font-medium text-zinc-900">{{ $document->original_name }}</p>
                                <p class="text-xs text-zinc-500">
                                    {{ $document->type->label() }} ·
                                    {{ $document->created_at->timezone(config('documind.display_timezone'))->format('j M Y') }}
                                </p>
                            </div>
                            <x-ui.badge :color="$document->status->color()">{{ $document->status->label() }}</x-ui.badge>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="rounded-xl border border-zinc-200 bg-white p-5 shadow-sm">
            <h3 class="text-sm font-semibold text-zinc-900">Getting started</h3>
            <ul class="mt-4 space-y-3">
                @foreach ($this->milestones as $milestone)
                    <li class="flex items-start gap-3 text-sm">
                        @if ($milestone['done'])
                            <flux:icon.check-circle class="mt-0.5 size-5 shrink-0 text-emerald-600" />
                            <span class="text-zinc-500 line-through">{{ $milestone['label'] }}</span>
                        @else
                            <span class="mt-0.5 size-5 shrink-0 rounded-full border-2 border-zinc-300"></span>
                            <span class="text-zinc-700">
                                {{ $milestone['label'] }}
                                <span class="ml-1 text-xs text-zinc-400">Week {{ $milestone['week'] }}</span>
                            </span>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
</div>

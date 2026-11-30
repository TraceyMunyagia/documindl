<?php

use App\Analytics\ActivityFeed;
use App\Analytics\DashboardFilters;
use App\Analytics\InvoiceSnapshot;
use App\Analytics\MoneyTotals;
use App\Analytics\SpendingReport;
use App\Attention\AttentionFlags;
use App\Models\Category;
use App\Models\Invoice;
use App\Models\Task;
use App\ValueObjects\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Layout('layouts.documind')] #[Title('Dashboard')] class extends Component
{
    private const array FILTERS = ['range', 'from', 'to', 'category', 'status'];

    #[Url(except: 'month')]
    public string $range = 'month';

    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $to = '';

    #[Url(except: '')]
    public string $category = '';

    #[Url(except: '')]
    public string $status = '';

    public function clearFilters(): void
    {
        $this->reset(self::FILTERS);
    }

    #[Computed]
    public function business()
    {
        return auth()->user()->currentBusiness;
    }

    #[Computed]
    public function filters(): DashboardFilters
    {
        $today = CarbonImmutable::parse(now(config('documind.display_timezone'))->toDateString());

        return DashboardFilters::fromInput($this->only(self::FILTERS), $today);
    }

    #[Computed]
    public function report(): SpendingReport
    {
        return new SpendingReport($this->filters, $this->business->currency);
    }

    #[Computed]
    public function hasFilters(): bool
    {
        return $this->range !== 'month' || $this->category !== '' || $this->status !== '';
    }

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

    // ---- Right now (not filtered) ----

    /** The same definitions as the Invoices page, so the numbers always match. */
    #[Computed]
    public function snapshot(): array
    {
        $queries = InvoiceSnapshot::queries(now(config('documind.display_timezone')));
        $currency = $this->business->currency;
        $total = fn (string $key): string => MoneyTotals::format(MoneyTotals::rows($queries[$key]), $currency);
        $count = fn (string $key): string => ($n = $queries[$key]->count()) . ' ' . Str::plural('invoice', $n);

        return [
            ['label' => 'Outstanding', 'value' => $total('outstanding'), 'hint' => $count('outstanding') . ' not yet paid', 'url' => route('invoices.index')],
            ['label' => 'Overdue', 'value' => $total('overdue'), 'hint' => $count('overdue') . ' past the due date', 'url' => route('invoices.index', ['show' => 'overdue'])],
            ['label' => 'Due in the next 7 days', 'value' => $total('due_week'), 'hint' => $count('due_week') . ' to plan for', 'url' => route('invoices.index', ['show' => 'week'])],
            ['label' => 'Awaiting approval', 'value' => (string) Invoice::query()->awaitingApproval()->count(), 'hint' => 'Not yet approved for payment', 'url' => route('invoices.index', ['show' => 'awaiting'])],
        ];
    }

    /** @return list<\App\Attention\Flag> */
    #[Computed]
    public function flags(): array
    {
        return app(AttentionFlags::class)->for($this->business);
    }

    #[Computed]
    public function upcoming()
    {
        $today = now(config('documind.display_timezone'));

        return Invoice::query()
            ->outstanding()
            ->where('kind', 'invoice')
            ->whereBetween('due_date', [$today->toDateString(), $today->copy()->addDays(14)->toDateString()])
            ->orderBy('due_date')
            ->limit(6)
            ->get();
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

    #[Computed]
    public function activity()
    {
        return app(ActivityFeed::class)->recent(10);
    }

    // ---- In this period (filtered) ----

    /** @return list<array{label: string, value: string, hint: string}> */
    #[Computed]
    public function periodCards(): array
    {
        $report = $this->report;
        $currency = $this->business->currency;
        $change = $report->changePercent();
        $average = $report->averageCents();

        return [
            [
                'label' => 'Spending',
                'value' => MoneyTotals::format($report->spendTotals(), $currency),
                'hint' => match (true) {
                    $change === null => 'Nothing in the previous period to compare with',
                    $change > 0 => "▲ {$change}% on the previous period",
                    $change < 0 => '▼ ' . abs($change) . '% on the previous period',
                    default => 'The same as the previous period',
                },
            ],
            ['label' => 'Invoices and receipts', 'value' => (string) $report->invoiceCount(), 'hint' => 'Issued in this period'],
            ['label' => 'Average invoice', 'value' => $average === null ? '—' : (new Money($average, $currency))->format(), 'hint' => "In {$currency}"],
            ['label' => 'Documents processed', 'value' => (string) $report->documentsProcessed(), 'hint' => 'Read by DocuMind in this period'],
        ];
    }

    #[Computed]
    public function trend(): array
    {
        return $this->report->trend();
    }

    #[Computed]
    public function byCategory(): array
    {
        return $this->report->byCategory();
    }

    #[Computed]
    public function topSuppliers(): array
    {
        return $this->report->topSuppliers();
    }

    #[Computed]
    public function otherCurrencies(): string
    {
        $others = $this->report->otherCurrencyTotals();

        return $others->isEmpty() ? '' : MoneyTotals::format($others, $this->business->currency);
    }

    #[Computed]
    public function categories()
    {
        return Category::query()->orderBy('name')->get(['id', 'name']);
    }
};
?>

@php
    $select = 'mt-1 rounded-lg border border-zinc-300 px-3 py-2 text-sm shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20';
@endphp

<div class="space-y-10">
    <div>
        <h2 class="text-2xl font-semibold tracking-tight text-zinc-900">
            {{ $this->greeting }}, {{ str(auth()->user()->name)->before(' ') }}
        </h2>
        <p class="mt-1 text-sm text-zinc-500">How {{ $this->business->name }} is doing.</p>
    </div>

    {{-- Right now --}}
    <section aria-labelledby="now-heading" class="space-y-4">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <h3 id="now-heading" class="text-sm font-semibold uppercase tracking-wide text-zinc-500">Right now</h3>
            <p class="text-xs text-zinc-400">Not affected by the filters below</p>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ($this->snapshot as $card)
                <a href="{{ $card['url'] }}" wire:navigate class="block rounded-xl transition hover:ring-2 hover:ring-indigo-200">
                    <x-ui.stat-card :label="$card['label']" :value="$card['value']" :hint="$card['hint']" />
                </a>
            @endforeach
        </div>

        <div class="grid gap-6 lg:grid-cols-3">
            {{-- Needs attention (Week 12) --}}
            <div class="rounded-xl border border-zinc-200 bg-white shadow-sm">
                <div class="border-b border-zinc-100 px-5 py-4">
                    <h4 class="text-sm font-semibold text-zinc-900">Needs attention</h4>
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

            {{-- Upcoming deadlines --}}
            <div class="rounded-xl border border-zinc-200 bg-white shadow-sm">
                <div class="flex items-center justify-between border-b border-zinc-100 px-5 py-4">
                    <h4 class="text-sm font-semibold text-zinc-900">Due in the next 14 days</h4>
                    <a href="{{ route('invoices.index', ['show' => 'month']) }}" wire:navigate class="text-xs font-medium text-indigo-600 hover:text-indigo-500">View all</a>
                </div>

                @if ($this->upcoming->isEmpty())
                    <p class="px-5 py-4 text-sm text-zinc-500">Nothing due in the next two weeks.</p>
                @else
                    <ul class="divide-y divide-zinc-100">
                        @foreach ($this->upcoming as $invoice)
                            <li wire:key="upcoming-{{ $invoice->id }}">
                                <a href="{{ route('invoices.show', $invoice) }}" wire:navigate class="flex items-center justify-between gap-3 px-5 py-3 hover:bg-zinc-50">
                                    <span class="min-w-0">
                                        <span class="block truncate text-sm font-medium text-zinc-900">{{ $invoice->supplier_name }}</span>
                                        <span class="block text-xs text-zinc-500">{{ $invoice->total->format() }}</span>
                                    </span>
                                    <span class="shrink-0 text-right text-sm"><x-invoice.due :invoice="$invoice" /></span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>

            {{-- Your tasks (Week 11) --}}
            <div class="rounded-xl border border-zinc-200 bg-white shadow-sm">
                <div class="flex items-center justify-between border-b border-zinc-100 px-5 py-4">
                    <h4 class="text-sm font-semibold text-zinc-900">Your tasks</h4>
                    <a href="{{ route('tasks.index') }}" wire:navigate class="text-xs font-medium text-indigo-600 hover:text-indigo-500">View all</a>
                </div>

                @if ($this->myTasks->isEmpty())
                    <p class="px-5 py-4 text-sm text-zinc-500">Nothing assigned to you.</p>
                @else
                    <ul class="divide-y divide-zinc-100">
                        @foreach ($this->myTasks as $task)
                            <li class="flex items-center justify-between gap-4 px-5 py-3 text-sm" wire:key="my-task-{{ $task->id }}">
                                <a
                                    href="{{ $task->taskable instanceof \App\Models\Invoice ? route('invoices.show', $task->taskable) : route('tasks.index') }}"
                                    wire:navigate
                                    class="min-w-0 truncate font-medium text-zinc-900 hover:text-indigo-600"
                                >{{ $task->title }}</a>
                                <x-task.due :task="$task" />
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    </section>

    {{-- In this period --}}
    <section aria-labelledby="period-heading" class="space-y-4">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h3 id="period-heading" class="text-sm font-semibold uppercase tracking-wide text-zinc-500">In this period</h3>
                <p class="mt-1 text-sm font-medium text-zinc-800">{{ $this->filters->label() }}</p>
            </div>

            <div class="flex flex-wrap items-end gap-3">
                <div>
                    <label for="range" class="block text-xs font-medium text-zinc-500">Period</label>
                    <select id="range" wire:model.live="range" class="{{ $select }}">
                        @foreach (\App\Analytics\DashboardFilters::RANGES as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                @if ($range === 'custom')
                    <div>
                        <label for="from" class="block text-xs font-medium text-zinc-500">From</label>
                        <input id="from" type="date" wire:model.live="from" max="{{ $to }}" class="{{ $select }}">
                    </div>
                    <div>
                        <label for="to" class="block text-xs font-medium text-zinc-500">To</label>
                        <input id="to" type="date" wire:model.live="to" min="{{ $from }}" class="{{ $select }}">
                    </div>
                @endif

                <div>
                    <label for="category" class="block text-xs font-medium text-zinc-500">Category</label>
                    <select id="category" wire:model.live="category" class="{{ $select }}">
                        <option value="">All categories</option>
                        <option value="none">Uncategorised</option>
                        @foreach ($this->categories as $option)
                            <option value="{{ $option->id }}">{{ $option->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="status" class="block text-xs font-medium text-zinc-500">Status</label>
                    <select id="status" wire:model.live="status" class="{{ $select }}">
                        <option value="">All statuses</option>
                        @foreach (\App\Enums\InvoiceStatus::cases() as $option)
                            <option value="{{ $option->value }}">{{ $option->label() }}</option>
                        @endforeach
                    </select>
                </div>

                @if ($this->hasFilters)
                    <button type="button" wire:click="clearFilters" class="pb-2 text-xs font-medium text-zinc-500 hover:text-zinc-900">Reset</button>
                @endif

                <span wire:loading.delay class="pb-2 text-xs text-zinc-400">Updating…</span>
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4" wire:loading.class="opacity-60">
            @foreach ($this->periodCards as $card)
                <x-ui.stat-card :label="$card['label']" :value="$card['value']" :hint="$card['hint']" />
            @endforeach
        </div>

        <div class="grid gap-6 lg:grid-cols-3" wire:loading.class="opacity-60">
            <div class="rounded-xl border border-zinc-200 bg-white p-5 shadow-sm lg:col-span-2">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <h4 class="text-sm font-semibold text-zinc-900">Spending by {{ $this->filters->bucket() }}</h4>
                    <p class="text-xs text-zinc-400">{{ $this->business->currency }}, by issue date</p>
                </div>

                @if (collect($this->trend)->sum('cents') === 0)
                    <p class="py-16 text-center text-sm text-zinc-500">No spending in this period.</p>
                @else
                    <x-chart.bars
                        class="mt-4"
                        :points="$this->trend"
                        :currency="$this->business->currency"
                        :caption="'Spending by ' . $this->filters->bucket() . ', ' . $this->filters->label()"
                    />
                @endif

                @if ($this->otherCurrencies !== '')
                    <p class="mt-3 text-xs text-zinc-500">Also in this period, in other currencies (not in the chart): {{ $this->otherCurrencies }}</p>
                @endif
            </div>

            <div class="rounded-xl border border-zinc-200 bg-white p-5 shadow-sm">
                <h4 class="text-sm font-semibold text-zinc-900">By category</h4>
                <x-chart.breakdown class="mt-4" :rows="$this->byCategory" :currency="$this->business->currency" empty="No spending in this period." />
            </div>
        </div>

        <div class="grid gap-6 lg:grid-cols-3" wire:loading.class="opacity-60">
            <div class="rounded-xl border border-zinc-200 bg-white p-5 shadow-sm">
                <h4 class="text-sm font-semibold text-zinc-900">Top suppliers</h4>
                <x-chart.breakdown class="mt-4" :rows="$this->topSuppliers" :currency="$this->business->currency" empty="No suppliers in this period." />
            </div>

            {{-- Recent activity (not filtered) --}}
            <div class="rounded-xl border border-zinc-200 bg-white shadow-sm lg:col-span-2">
                <div class="flex items-baseline justify-between gap-2 border-b border-zinc-100 px-5 py-4">
                    <h4 class="text-sm font-semibold text-zinc-900">Recent activity</h4>
                    <p class="text-xs text-zinc-400">Latest across the business</p>
                </div>

                @if ($this->activity->isEmpty())
                    <p class="px-5 py-4 text-sm text-zinc-500">Nothing has happened yet.</p>
                @else
                    <ul class="divide-y divide-zinc-100">
                        @foreach ($this->activity as $entry)
                            <li class="flex items-start gap-3 px-5 py-3 text-sm" wire:key="activity-{{ $loop->index }}">
                                <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-zinc-100 text-xs font-semibold text-zinc-600" aria-hidden="true">
                                    {{ mb_strtoupper(mb_substr($entry['who'], 0, 1)) }}
                                </span>
                                <div class="min-w-0 flex-1">
                                    <p class="text-zinc-700">
                                        <span class="font-medium text-zinc-900">{{ $entry['who'] }}</span>
                                        {{ $entry['text'] }}
                                    </p>
                                    <p class="text-xs text-zinc-400"><x-ui.datetime :value="$entry['at']" format="j M, H:i" /></p>
                                </div>
                                @if ($entry['url'])
                                    <a href="{{ $entry['url'] }}" wire:navigate class="shrink-0 text-xs font-medium text-indigo-600 hover:text-indigo-500">View</a>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    </section>
</div>

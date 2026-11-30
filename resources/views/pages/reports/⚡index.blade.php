<?php

use App\Analytics\DashboardFilters;
use App\Models\Category;
use App\Reports\SpendingSummary;
use Carbon\CarbonImmutable;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Layout('layouts.documind')] #[Title('Reports')] class extends Component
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

    #[Computed]
    public function today(): CarbonImmutable
    {
        return CarbonImmutable::parse(now(config('documind.display_timezone'))->toDateString());
    }

    #[Computed]
    public function filters(): DashboardFilters
    {
        return DashboardFilters::fromInput($this->only(self::FILTERS), $this->today);
    }

    #[Computed]
    public function summary(): array
    {
        return (new SpendingSummary($this->filters, auth()->user()->currentBusiness))->data($this->today);
    }

    /** The current filters, for the download links. */
    #[Computed]
    public function query(): array
    {
        return array_filter($this->only(self::FILTERS), fn (string $value, string $key): bool => $value !== '' && ! ($key === 'range' && $value === 'month'), ARRAY_FILTER_USE_BOTH);
    }

    #[Computed]
    public function canManage(): bool
    {
        $user = auth()->user();

        return $user->roleIn($user->currentBusiness)?->canManage() ?? false;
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
    $downloads = [
        ['title' => 'Invoice list', 'format' => 'CSV', 'route' => 'reports.invoices', 'filtered' => true,
         'text' => 'Every invoice and receipt issued in this period, one row each, for your accountant or a spreadsheet.'],
        ['title' => 'Spending summary', 'format' => 'PDF', 'route' => 'reports.summary', 'filtered' => true,
         'text' => 'A one-to-two page summary to print or share: totals, categories, suppliers, trend and contracts due.'],
        ['title' => 'Contract register', 'format' => 'CSV', 'route' => 'reports.contracts', 'filtered' => false,
         'text' => 'All contracts with their status, dates and notice deadlines as of today. Not affected by the filters.'],
    ];
@endphp

<div class="space-y-8">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h2 class="text-2xl font-semibold tracking-tight text-zinc-900">Reports</h2>
            <p class="mt-1 text-sm text-zinc-500">Download what you see on the dashboard, with the same filters and the same numbers.</p>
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
                    <input id="from" type="date" wire:model.live="from" class="{{ $select }}">
                </div>
                <div>
                    <label for="to" class="block text-xs font-medium text-zinc-500">To</label>
                    <input id="to" type="date" wire:model.live="to" class="{{ $select }}">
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
        </div>
    </div>

    <section aria-labelledby="preview-heading" class="space-y-4" wire:loading.class="opacity-60">
        <div>
            <h3 id="preview-heading" class="text-sm font-semibold uppercase tracking-wide text-zinc-500">{{ $this->summary['period'] }}</h3>
            <p class="text-xs text-zinc-400">{{ $this->summary['filterLine'] }}</p>
        </div>
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ($this->summary['cards'] as $card)
                <x-ui.stat-card :label="$card['label']" :value="$card['value']" hint="" />
            @endforeach
        </div>
    </section>

    @unless ($this->canManage)
        <x-ui.notice tone="info">Only owners and managers can download reports. Ask one of them if you need a copy.</x-ui.notice>
    @endunless

    <section aria-labelledby="downloads-heading" class="space-y-4">
        <h3 id="downloads-heading" class="text-sm font-semibold uppercase tracking-wide text-zinc-500">Downloads</h3>
        <div class="grid gap-4 lg:grid-cols-3">
            @foreach ($downloads as $download)
                <div class="flex flex-col rounded-xl border border-zinc-200 bg-white p-5 shadow-sm">
                    <div class="flex items-center justify-between gap-3">
                        <h4 class="text-sm font-semibold text-zinc-900">{{ $download['title'] }}</h4>
                        <x-ui.badge color="zinc">{{ $download['format'] }}</x-ui.badge>
                    </div>
                    <p class="mt-2 flex-1 text-sm text-zinc-600">{{ $download['text'] }}</p>
                    @if ($this->canManage)
                        <a
                            href="{{ route($download['route'], $download['filtered'] ? $this->query : []) }}"
                            class="mt-4 inline-flex items-center justify-center gap-2 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500"
                        >
                            <flux:icon.arrow-down-tray class="size-4" />
                            Download {{ $download['format'] }}
                        </a>
                    @endif
                </div>
            @endforeach
        </div>
    </section>
</div>

<?php

use App\Actions\Invoices\SyncOverdueInvoices;
use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Queries\InvoiceIndexQuery;
use App\ValueObjects\Money;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts.documind')] #[Title('Invoices')] class extends Component
{
    use WithPagination;

    private const array FILTERS = ['search', 'status', 'kind', 'show'];

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: '')]
    public string $kind = '';

    #[Url(except: '')]
    public string $show = '';

    #[Url(except: 'due_date')]
    public string $sort = 'due_date';

    #[Url(except: 'asc')]
    public string $direction = 'asc';

    public function mount(SyncOverdueInvoices $syncOverdue): void
    {
        $this->authorize('viewAny', Invoice::class);

        // Until the daily scheduled sync arrives in Week 12, bring statuses up to date on each visit.
        $syncOverdue->handle(auth()->user()->currentBusiness);
    }

    public function updated(string $property): void
    {
        if (in_array($property, self::FILTERS, true)) {
            $this->resetPage();
        }
    }

    public function sortBy(string $column): void
    {
        if (! in_array($column, InvoiceIndexQuery::SORTABLE, true)) {
            return;
        }

        if ($this->sort === $column) {
            $this->direction = $this->direction === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sort = $column;
            $this->direction = $column === 'total_cents' ? 'desc' : 'asc';
        }

        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset(self::FILTERS);
        $this->resetPage();
    }

    #[Computed]
    public function invoices()
    {
        return app(InvoiceIndexQuery::class)
            ->build($this->only([...self::FILTERS, 'sort', 'direction']))
            ->paginate(20);
    }

    #[Computed]
    public function hasFilters(): bool
    {
        return array_filter($this->only(self::FILTERS)) !== [];
    }

    /** @return list<array{label: string, value: string, hint: string}> */
    #[Computed]
    public function summary(): array
    {
        $today = now(config('documind.display_timezone'));

        return [
            [
                'label' => 'Outstanding',
                'value' => $this->totals(Invoice::query()->outstanding()),
                'hint' => 'Every unpaid invoice',
            ],
            [
                'label' => 'Overdue',
                'value' => $this->totals(Invoice::query()->overdue($today)),
                'hint' => 'Past the due date and unpaid',
            ],
            [
                'label' => 'Due in the next 7 days',
                'value' => $this->totals(Invoice::query()->outstanding()->whereBetween('due_date', [
                    $today->toDateString(),
                    $today->copy()->addDays(7)->toDateString(),
                ])),
                'hint' => 'Plan these payments now',
            ],
            [
                'label' => 'Paid this month',
                'value' => $this->totals(Invoice::query()
                    ->where('status', InvoiceStatus::Paid->value)
                    ->where('paid_at', '>=', $today->copy()->startOfMonth()->utc())),
                'hint' => 'Invoices and receipts',
            ],
        ];
    }

    /** Totals per currency, e.g. "KES 48,000.00 · USD 120.00". */
    private function totals($query): string
    {
        $rows = $query->toBase()
            ->selectRaw('currency, sum(total_cents) as cents')
            ->groupBy('currency')
            ->orderBy('currency')
            ->get();

        if ($rows->isEmpty()) {
            return (new Money(0, auth()->user()->currentBusiness->currency))->format();
        }

        return $rows->map(fn ($row): string => (new Money((int) $row->cents, $row->currency))->format())->implode(' · ');
    }
};
?>

<div class="space-y-6">
    <div>
        <h2 class="text-xl font-semibold tracking-tight text-zinc-900">Invoices</h2>
        <p class="mt-1 text-sm text-zinc-500">
            Verified invoices and receipts for {{ auth()->user()->currentBusiness->name }}. New ones arrive here from the
            <a href="{{ route('review.index') }}" wire:navigate class="font-medium text-indigo-600 hover:text-indigo-500">Review queue</a>.
        </p>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ($this->summary as $card)
            <x-ui.stat-card :label="$card['label']" :value="$card['value']" :hint="$card['hint']" />
        @endforeach
    </div>

    <div class="rounded-xl border border-zinc-200 bg-white p-4 shadow-sm">
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
            <div class="relative sm:col-span-2">
                <flux:icon.magnifying-glass class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-zinc-400" />
                <input
                    type="search"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Search supplier or invoice no."
                    aria-label="Search invoices"
                    class="block w-full rounded-lg border border-zinc-300 py-2 pl-9 pr-3 text-sm shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20"
                >
            </div>

            <select wire:model.live="show" aria-label="Show" class="rounded-lg border border-zinc-300 px-3 py-2 text-sm shadow-sm">
                <option value="">Everything</option>
                <option value="awaiting">Awaiting approval</option>
                <option value="overdue">Overdue</option>
                <option value="week">Due in the next 7 days</option>
                <option value="month">Due in the next 30 days</option>
            </select>

            <select wire:model.live="status" aria-label="Status" class="rounded-lg border border-zinc-300 px-3 py-2 text-sm shadow-sm">
                <option value="">All statuses</option>
                @foreach (\App\Enums\InvoiceStatus::cases() as $option)
                    <option value="{{ $option->value }}">{{ $option->label() }}</option>
                @endforeach
            </select>

            <select wire:model.live="kind" aria-label="Kind" class="rounded-lg border border-zinc-300 px-3 py-2 text-sm shadow-sm">
                <option value="">Invoices and receipts</option>
                <option value="invoice">Invoices only</option>
                <option value="receipt">Receipts only</option>
            </select>
        </div>

        <div class="mt-3 flex items-center gap-4">
            @if ($this->hasFilters)
                <button type="button" wire:click="clearFilters" class="text-xs font-medium text-zinc-500 hover:text-zinc-900">Clear filters</button>
            @endif
            <span wire:loading.delay class="text-xs text-zinc-400">Updating…</span>
        </div>
    </div>

    @if ($this->invoices->isEmpty() && ! $this->hasFilters)
        <x-ui.empty-state title="No invoices yet" description="Invoices and receipts appear here once they've been checked on the Review screen.">
            <x-slot:icon>
                <flux:icon.receipt-percent class="size-6" />
            </x-slot:icon>
        </x-ui.empty-state>
    @elseif ($this->invoices->isEmpty())
        <x-ui.empty-state title="No invoices match" description="Try a different search, or clear the filters.">
            <x-slot:icon>
                <flux:icon.magnifying-glass class="size-6" />
            </x-slot:icon>
            <x-slot:action>
                <button type="button" wire:click="clearFilters" class="rounded-lg border border-zinc-300 bg-white px-4 py-2 text-sm font-semibold text-zinc-700 hover:bg-zinc-50">
                    Clear filters
                </button>
            </x-slot:action>
        </x-ui.empty-state>
    @else
        <div class="overflow-x-auto rounded-xl border border-zinc-200 bg-white shadow-sm" wire:loading.class="opacity-60">
            <table class="min-w-full divide-y divide-zinc-200 text-sm">
                <thead class="bg-zinc-50 text-left text-zinc-500">
                    <tr>
                        <th scope="col" class="px-4 py-3">
                            <x-ui.sort-button column="supplier_name" :sort="$sort" :direction="$direction">Supplier</x-ui.sort-button>
                        </th>
                        <th scope="col" class="hidden px-4 py-3 md:table-cell">
                            <x-ui.sort-button column="issue_date" :sort="$sort" :direction="$direction">Issued</x-ui.sort-button>
                        </th>
                        <th scope="col" class="px-4 py-3">
                            <x-ui.sort-button column="due_date" :sort="$sort" :direction="$direction">Due</x-ui.sort-button>
                        </th>
                        <th scope="col" class="px-4 py-3 text-right">
                            <x-ui.sort-button column="total_cents" :sort="$sort" :direction="$direction">Total</x-ui.sort-button>
                        </th>
                        <th scope="col" class="px-4 py-3 text-xs font-medium uppercase tracking-wide">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-100">
                    @foreach ($this->invoices as $invoice)
                        <tr wire:key="invoice-{{ $invoice->id }}" class="hover:bg-zinc-50">
                            <td class="max-w-xs px-4 py-3">
                                <a href="{{ route('invoices.show', $invoice) }}" wire:navigate class="block truncate font-medium text-zinc-900 hover:text-indigo-600">
                                    {{ $invoice->supplier_name }}
                                </a>
                                <p class="flex items-center gap-2 text-xs text-zinc-500">
                                    {{ $invoice->invoice_number }}
                                    @if ($invoice->isReceipt())
                                        <x-ui.badge>Receipt</x-ui.badge>
                                    @endif
                                </p>
                            </td>
                            <td class="hidden px-4 py-3 text-zinc-600 md:table-cell">{{ $invoice->issue_date->format('j M Y') }}</td>
                            <td class="px-4 py-3"><x-invoice.due :invoice="$invoice" /></td>
                            <td class="px-4 py-3 text-right font-medium text-zinc-900">{{ $invoice->total->format() }}</td>
                            <td class="px-4 py-3">
                                <x-ui.badge :color="$invoice->status->color()">{{ $invoice->status->label() }}</x-ui.badge>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{ $this->invoices->links() }}
    @endif
</div>

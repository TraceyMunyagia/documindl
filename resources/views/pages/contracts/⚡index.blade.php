<?php

use App\Models\Contract;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts.documind')] #[Title('Contracts')] class extends Component
{
    use WithPagination;

    private const array TABS = [
        'current' => 'Current',
        'notice' => 'Notice due',
        'ending' => 'Ending soon',
        'expired' => 'Expired',
        'cancelled' => 'Cancelled',
        'all' => 'All',
    ];

    #[Url(except: 'current')]
    public string $show = 'current';

    #[Url(except: '')]
    public string $q = '';

    public function updatedShow(): void
    {
        $this->resetPage();
    }

    public function updatedQ(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function tabs(): array
    {
        return self::TABS;
    }

    #[Computed]
    public function today(): CarbonImmutable
    {
        return CarbonImmutable::parse(now(config('documind.display_timezone'))->toDateString());
    }

    #[Computed]
    public function canManage(): bool
    {
        $user = auth()->user();

        return $user->roleIn($user->currentBusiness)?->canManage() ?? false;
    }

    #[Computed]
    public function counts(): array
    {
        return collect(array_keys(self::TABS))
            ->reject(fn (string $tab): bool => $tab === 'all')
            ->mapWithKeys(fn (string $tab): array => [$tab => $this->tab($tab)->count()])
            ->all();
    }

    #[Computed]
    public function contracts()
    {
        $term = '%' . addcslashes(trim($this->q), '%_\\') . '%';

        return $this->tab(array_key_exists($this->show, self::TABS) ? $this->show : 'current')
            ->when(trim($this->q) !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('title', 'ilike', $term)
                ->orWhere('counterparty', 'ilike', $term)
                ->orWhere('reference', 'ilike', $term)))
            ->with('owner:id,name')
            ->orderByRaw('end_date asc nulls last')
            ->orderBy('id')
            ->paginate(20);
    }

    private function tab(string $tab): Builder
    {
        return match ($tab) {
            'notice' => Contract::query()->noticeDueWithin($this->today),
            'ending' => Contract::query()->endingWithin($this->today),
            'expired' => Contract::query()->expired($this->today),
            'cancelled' => Contract::query()->cancelled(),
            'all' => Contract::query(),
            default => Contract::query()->current($this->today),
        };
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h2 class="text-2xl font-semibold tracking-tight text-zinc-900">Contracts</h2>
            <p class="mt-1 text-sm text-zinc-500">Leases, services and agreements, with reminders before every notice deadline.</p>
        </div>
        @if ($this->canManage)
            <a href="{{ route('contracts.create') }}" wire:navigate class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500">New contract</a>
        @endif
    </div>

    <div class="flex flex-wrap items-center justify-between gap-3">
        <nav class="flex flex-wrap gap-1" aria-label="Contract status">
            @foreach ($this->tabs as $key => $label)
                <button
                    type="button"
                    wire:click="$set('show', '{{ $key }}')"
                    @if ($show === $key) aria-current="page" @endif
                    @class([
                        'rounded-lg px-3 py-1.5 text-sm font-medium',
                        'bg-zinc-900 text-white' => $show === $key,
                        'text-zinc-600 hover:bg-zinc-100' => $show !== $key,
                    ])
                >
                    {{ $label }}
                    @isset($this->counts[$key])
                        <span class="ml-1 text-xs opacity-70">{{ $this->counts[$key] }}</span>
                    @endisset
                </button>
            @endforeach
        </nav>

        <div>
            <label for="contract-search" class="sr-only">Search contracts</label>
            <input id="contract-search" type="search" wire:model.live.debounce.300ms="q" placeholder="Search title, party or reference" class="w-64 rounded-lg border border-zinc-300 px-3 py-2 text-sm shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20">
        </div>
    </div>

    @if ($this->contracts->isEmpty())
        <x-ui.empty-state title="No contracts here" description="Record a contract from any uploaded document, or add one by hand.">
            <x-slot:icon><flux:icon.document-text class="size-8" /></x-slot:icon>
        </x-ui.empty-state>
    @else
        <div class="overflow-x-auto rounded-xl border border-zinc-200 bg-white shadow-sm">
            <table class="min-w-full divide-y divide-zinc-200 text-sm">
                <thead class="bg-zinc-50">
                    <tr>
                        <th scope="col" class="px-4 py-3 text-left font-medium text-zinc-500">Contract</th>
                        <th scope="col" class="px-4 py-3 text-left font-medium text-zinc-500">Status</th>
                        <th scope="col" class="px-4 py-3 text-left font-medium text-zinc-500">Ends</th>
                        <th scope="col" class="px-4 py-3 text-left font-medium text-zinc-500">Notice by</th>
                        <th scope="col" class="px-4 py-3 text-left font-medium text-zinc-500">Responsible</th>
                        <th scope="col" class="px-4 py-3 text-right font-medium text-zinc-500">Value</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-100">
                    @foreach ($this->contracts as $contract)
                        @php($status = $contract->status($this->today))
                        <tr wire:key="contract-{{ $contract->id }}" class="hover:bg-zinc-50">
                            <td class="px-4 py-3">
                                <a href="{{ route('contracts.show', $contract) }}" wire:navigate class="font-medium text-zinc-900 hover:text-indigo-600">{{ $contract->title }}</a>
                                <span class="block text-xs text-zinc-500">{{ $contract->counterparty }}</span>
                            </td>
                            <td class="px-4 py-3"><x-ui.badge :color="$status->color()">{{ $contract->statusLabel($this->today) }}</x-ui.badge></td>
                            <td class="px-4 py-3 text-zinc-700">{{ $contract->end_date?->format('j M Y') ?? 'Open-ended' }}</td>
                            <td @class(['px-4 py-3', 'font-medium text-rose-700' => $status === \App\Enums\ContractStatus::NoticeDue, 'text-zinc-700' => $status !== \App\Enums\ContractStatus::NoticeDue])>
                                {{ $contract->auto_renews ? ($contract->noticeDeadline()?->format('j M Y') ?? '—') : '—' }}
                            </td>
                            <td class="px-4 py-3 text-zinc-700">{{ $contract->owner?->name ?? 'Managers' }}</td>
                            <td class="px-4 py-3 text-right font-medium text-zinc-900">
                                {{ $contract->amount()?->format() ?? '—' }}
                                @if ($contract->billing_period) <span class="block text-xs font-normal text-zinc-500">{{ $contract->billing_period->label() }}</span> @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{ $this->contracts->links() }}
    @endif
</div>

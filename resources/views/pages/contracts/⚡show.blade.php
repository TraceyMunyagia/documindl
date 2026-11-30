<?php

use App\Actions\Contracts\CancelContract;
use App\Actions\Contracts\SaveContract;
use App\Livewire\Forms\ContractForm;
use App\Models\Contract;
use Carbon\CarbonImmutable;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

new #[Layout('layouts.documind')] class extends Component
{
    public Contract $contract;

    public ContractForm $form;

    public bool $editing = false;

    public function rendering($view): void
    {
        $view->title($this->contract->title);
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
    public function members()
    {
        return ContractForm::memberOptions();
    }

    public function edit(): void
    {
        abort_unless($this->canManage, 403);

        $this->form->fillFrom($this->contract);
        $this->editing = true;
    }

    public function cancelEdit(): void
    {
        $this->editing = false;
        $this->form->resetValidation();
    }

    public function save(SaveContract $save): void
    {
        abort_unless($this->canManage, 403);

        $this->form->validate();
        $this->contract = $save->handle($this->contract, $this->form->toModelAttributes(), auth()->user());
        $this->editing = false;
    }

    public function cancelContract(CancelContract $cancel): void
    {
        abort_unless($this->canManage, 403);

        $this->contract = $cancel->handle($this->contract, auth()->user());
    }
};
?>

@php
    $status = $contract->status($this->today);
    $deadline = $contract->noticeDeadline();
    $relative = function (?\Carbon\CarbonImmutable $date): string {
        $days = \App\Models\Contract::daysUntil($date, $this->today);

        return match (true) {
            $days === null => '',
            $days === 0 => '(today)',
            $days > 0 => '(in ' . $days . ' ' . str('day')->plural($days) . ')',
            default => '(' . abs($days) . ' ' . str('day')->plural(abs($days)) . ' ago)',
        };
    };
@endphp

<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <a href="{{ route('contracts.index') }}" wire:navigate class="text-sm text-zinc-500 hover:text-zinc-900">← Contracts</a>
            <h2 class="mt-2 text-2xl font-semibold tracking-tight text-zinc-900">{{ $contract->title }}</h2>
            <p class="mt-1 text-sm text-zinc-500">
                With {{ $contract->counterparty }}@if ($contract->reference) · {{ $contract->reference }}@endif
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <x-ui.badge :color="$status->color()">{{ $contract->statusLabel($this->today) }}</x-ui.badge>
            @if ($this->canManage && ! $editing)
                <button type="button" wire:click="edit" class="rounded-lg border border-zinc-300 bg-white px-3 py-1.5 text-sm font-medium text-zinc-700 shadow-sm hover:bg-zinc-50">Edit</button>
                @unless ($contract->isCancelled())
                    <button type="button" wire:click="cancelContract" wire:confirm="Mark this contract as cancelled? Reminders will stop." class="rounded-lg px-3 py-1.5 text-sm font-medium text-rose-600 hover:bg-rose-50">Mark cancelled</button>
                @endunless
            @endif
        </div>
    </div>

    @if (session('status'))
        <x-ui.notice tone="success">{{ session('status') }}</x-ui.notice>
    @endif

    @if ($editing)
        <form wire:submit="save" class="space-y-6 rounded-xl border border-zinc-200 bg-white p-6 shadow-sm">
            <x-contract.fields :members="$this->members" />
            <div class="flex justify-end gap-3 border-t border-zinc-100 pt-5">
                <button type="button" wire:click="cancelEdit" class="rounded-lg px-4 py-2 text-sm font-medium text-zinc-600 hover:text-zinc-900">Cancel</button>
                <button type="submit" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500">Save changes</button>
            </div>
        </form>
    @else
        <div class="grid gap-6 lg:grid-cols-3">
            <section class="rounded-xl border border-zinc-200 bg-white p-5 shadow-sm lg:col-span-2" aria-labelledby="dates-heading">
                <h3 id="dates-heading" class="text-sm font-semibold text-zinc-900">Key dates</h3>
                <dl class="mt-4 grid gap-4 sm:grid-cols-3">
                    <div>
                        <dt class="text-xs text-zinc-500">Started</dt>
                        <dd class="mt-1 text-sm font-medium text-zinc-900">{{ $contract->start_date?->format('j M Y') ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-zinc-500">{{ $contract->auto_renews ? 'Current term ends' : 'Ends' }}</dt>
                        <dd class="mt-1 text-sm font-medium text-zinc-900">
                            {{ $contract->end_date?->format('j M Y') ?? 'Open-ended' }}
                            <span class="block text-xs font-normal text-zinc-500">{{ $relative($contract->end_date) }}</span>
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-zinc-500">Give notice by</dt>
                        <dd @class(['mt-1 text-sm font-medium', 'text-rose-700' => $status === \App\Enums\ContractStatus::NoticeDue, 'text-zinc-900' => $status !== \App\Enums\ContractStatus::NoticeDue])>
                            {{ $deadline?->format('j M Y') ?? '—' }}
                            <span class="block text-xs font-normal text-zinc-500">{{ $relative($deadline) }}</span>
                        </dd>
                    </div>
                </dl>

                @if ($contract->auto_renews && ! $contract->isCancelled())
                    <p class="mt-5 rounded-lg bg-zinc-50 px-4 py-3 text-sm text-zinc-700">
                        Renews automatically for {{ $contract->renewal_months }} {{ str('month')->plural($contract->renewal_months ?? 0) }} at a time.
                        @if ($deadline)
                            To stop it, tell {{ $contract->counterparty }} by <strong>{{ $deadline->format('j M Y') }}</strong>.
                        @endif
                    </p>
                @endif
            </section>

            <section class="rounded-xl border border-zinc-200 bg-white p-5 shadow-sm" aria-labelledby="details-heading">
                <h3 id="details-heading" class="text-sm font-semibold text-zinc-900">Details</h3>
                <dl class="mt-4 space-y-3 text-sm">
                    <div class="flex justify-between gap-3">
                        <dt class="text-zinc-500">Value</dt>
                        <dd class="text-right font-medium text-zinc-900">
                            {{ $contract->amount()?->format() ?? '—' }}
                            @if ($contract->billing_period) <span class="block text-xs font-normal text-zinc-500">{{ $contract->billing_period->label() }}</span> @endif
                        </dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-zinc-500">Responsible</dt>
                        <dd class="text-right font-medium text-zinc-900">{{ $contract->owner?->name ?? 'Owners and managers' }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-zinc-500">Document</dt>
                        <dd class="text-right">
                            @if ($contract->document_id)
                                <a href="{{ route('documents.show', $contract->document_id) }}" wire:navigate class="font-medium text-indigo-600 hover:text-indigo-500">Open</a>
                            @else
                                <span class="text-zinc-400">None</span>
                            @endif
                        </dd>
                    </div>
                    @if ($contract->isCancelled())
                        <div class="flex justify-between gap-3">
                            <dt class="text-zinc-500">Cancelled</dt>
                            <dd class="text-right text-zinc-900"><x-ui.datetime :value="$contract->cancelled_at" format="j M Y" /></dd>
                        </div>
                    @endif
                </dl>

                @if ($contract->notes)
                    <div class="mt-5 border-t border-zinc-100 pt-4">
                        <h4 class="text-xs font-medium text-zinc-500">Notes</h4>
                        <p class="mt-1 whitespace-pre-line text-sm text-zinc-700">{{ $contract->notes }}</p>
                    </div>
                @endif
            </section>
        </div>
    @endif
</div>

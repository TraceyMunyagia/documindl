@props(['members'])

@php
    $input = 'mt-1 block w-full rounded-lg border border-zinc-300 px-3 py-2 text-sm shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20';
    $label = 'block text-sm font-medium text-zinc-700';
    $hint = 'mt-1 text-xs text-zinc-500';
    $error = 'mt-1 text-sm text-rose-600';
@endphp

<div class="grid gap-5 sm:grid-cols-2">
    <div>
        <label for="title" class="{{ $label }}">Title</label>
        <input id="title" type="text" wire:model="form.title" placeholder="e.g. Shop lease" class="{{ $input }}">
        @error('form.title') <p class="{{ $error }}">{{ $message }}</p> @enderror
    </div>

    <div>
        <label for="counterparty" class="{{ $label }}">With</label>
        <input id="counterparty" type="text" wire:model="form.counterparty" placeholder="e.g. Kilimani Properties Ltd" class="{{ $input }}">
        @error('form.counterparty') <p class="{{ $error }}">{{ $message }}</p> @enderror
    </div>

    <div>
        <label for="reference" class="{{ $label }}">Reference <span class="font-normal text-zinc-400">(optional)</span></label>
        <input id="reference" type="text" wire:model="form.reference" class="{{ $input }}">
        @error('form.reference') <p class="{{ $error }}">{{ $message }}</p> @enderror
    </div>

    <div>
        <label for="owner" class="{{ $label }}">Responsible</label>
        <select id="owner" wire:model="form.owner_id" class="{{ $input }}">
            <option value="">Owners and managers</option>
            @foreach ($members as $member)
                <option value="{{ $member->id }}">{{ $member->name }}</option>
            @endforeach
        </select>
        <p class="{{ $hint }}">Who gets the reminders.</p>
        @error('form.owner_id') <p class="{{ $error }}">{{ $message }}</p> @enderror
    </div>

    <div>
        <label for="start_date" class="{{ $label }}">Starts</label>
        <input id="start_date" type="date" wire:model="form.start_date" class="{{ $input }}">
        @error('form.start_date') <p class="{{ $error }}">{{ $message }}</p> @enderror
    </div>

    <div>
        <label for="end_date" class="{{ $label }}">Ends <span class="font-normal text-zinc-400">(blank if open-ended)</span></label>
        <input id="end_date" type="date" wire:model="form.end_date" class="{{ $input }}">
        @error('form.end_date') <p class="{{ $error }}">{{ $message }}</p> @enderror
    </div>

    <div class="sm:col-span-2 rounded-lg border border-zinc-200 p-4">
        <label class="flex items-center gap-3 text-sm font-medium text-zinc-700">
            <input type="checkbox" wire:model.live="form.auto_renews" class="size-4 rounded border-zinc-300 text-indigo-600">
            Renews automatically unless someone gives notice
        </label>
        @error('form.auto_renews') <p class="{{ $error }}">{{ $message }}</p> @enderror

        <div class="mt-4 grid gap-5 sm:grid-cols-2">
            @if ($this->form->auto_renews)
                <div>
                    <label for="renewal_months" class="{{ $label }}">Each renewal lasts (months)</label>
                    <input id="renewal_months" type="number" min="1" max="120" wire:model="form.renewal_months" class="{{ $input }}">
                    @error('form.renewal_months') <p class="{{ $error }}">{{ $message }}</p> @enderror
                </div>
            @endif
            <div>
                <label for="notice_days" class="{{ $label }}">Notice period (days)</label>
                <input id="notice_days" type="number" min="0" max="730" wire:model="form.notice_days" class="{{ $input }}">
                <p class="{{ $hint }}">3 months ≈ 90 days.</p>
                @error('form.notice_days') <p class="{{ $error }}">{{ $message }}</p> @enderror
            </div>
        </div>
    </div>

    <div class="grid grid-cols-3 gap-3 sm:col-span-2">
        <div class="col-span-3 sm:col-span-1">
            <label for="value" class="{{ $label }}">Value <span class="font-normal text-zinc-400">(optional)</span></label>
            <input id="value" type="text" inputmode="decimal" wire:model="form.value" placeholder="85,000.00" class="{{ $input }}">
            @error('form.value') <p class="{{ $error }}">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="currency" class="{{ $label }}">Currency</label>
            <input id="currency" type="text" maxlength="3" wire:model="form.currency" class="{{ $input }} uppercase">
            @error('form.currency') <p class="{{ $error }}">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="billing_period" class="{{ $label }}">Paid</label>
            <select id="billing_period" wire:model="form.billing_period" class="{{ $input }}">
                <option value="">—</option>
                @foreach (\App\Enums\ContractBilling::cases() as $period)
                    <option value="{{ $period->value }}">{{ $period->label() }}</option>
                @endforeach
            </select>
        </div>
    </div>

    <div class="sm:col-span-2">
        <label for="notes" class="{{ $label }}">Notes <span class="font-normal text-zinc-400">(optional)</span></label>
        <textarea id="notes" rows="3" wire:model="form.notes" class="{{ $input }}"></textarea>
        @error('form.notes') <p class="{{ $error }}">{{ $message }}</p> @enderror
    </div>
</div>

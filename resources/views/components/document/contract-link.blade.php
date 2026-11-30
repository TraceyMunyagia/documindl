@props(['document'])

@php
    $contract = \App\Models\Contract::query()->where('document_id', $document->id)->first(['id', 'title']);
    $user = auth()->user();
    $canManage = $user->roleIn($user->currentBusiness)?->canManage() ?? false;
@endphp

@if ($contract)
    <div class="flex items-center justify-between gap-3 rounded-xl border border-zinc-200 bg-white px-5 py-4 shadow-sm">
        <p class="text-sm text-zinc-700">Recorded as the contract <strong>{{ $contract->title }}</strong>.</p>
        <a href="{{ route('contracts.show', $contract) }}" wire:navigate class="text-sm font-medium text-indigo-600 hover:text-indigo-500">Open contract</a>
    </div>
@elseif ($canManage)
    <div class="flex items-center justify-between gap-3 rounded-xl border border-dashed border-zinc-300 px-5 py-4">
        <p class="text-sm text-zinc-600">Is this a lease, service agreement or other contract?</p>
        <a href="{{ route('contracts.create', ['document' => $document->id]) }}" wire:navigate class="text-sm font-medium text-indigo-600 hover:text-indigo-500">Record as a contract</a>
    </div>
@endif

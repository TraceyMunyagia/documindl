@props([
    'label',
    'model',               // e.g. "form.supplier"
    'current' => '',
    'aiValue' => null,
    'level' => null,       // "high" | "medium" | "low" | null
    'missing' => false,
    'error' => null,
    'type' => 'text',
    'inputmode' => null,
    'prefix' => null,
])

@php
    $id = str_replace('.', '-', $model);
    $normalise = fn ($value) => mb_strtolower(preg_replace('/[\s,]+/u', '', (string) $value) ?? '');
    $edited = $aiValue !== null && $normalise($current) !== $normalise($aiValue);

    $status = match (true) {
        $edited => ['Edited', 'text-indigo-600'],
        (bool) $missing => ['Not found – please enter', 'text-rose-600'],
        $level === 'low' => ['Low confidence – check', 'text-rose-600'],
        $level === 'medium' => ['Check this', 'text-amber-700'],
        default => null,
    };

    $border = match (true) {
        (bool) $error => 'border-rose-400 ring-2 ring-rose-100',
        $missing && ! $edited => 'border-rose-300 bg-rose-50/50',
        $edited => 'border-indigo-300',
        $level === 'low' => 'border-rose-300',
        $level === 'medium' => 'border-amber-300',
        default => 'border-zinc-300',
    };

    $describedBy = collect([
        $status ? "{$id}-status" : null,
        $edited ? "{$id}-hint" : null,
        $error ? "{$id}-error" : null,
    ])->filter()->implode(' ');
@endphp

<div>
    <div class="flex items-center justify-between gap-2">
        <label for="{{ $id }}" class="text-sm font-medium text-zinc-700">{{ $label }}</label>

        @if ($status)
            <span id="{{ $id }}-status" class="text-xs font-medium {{ $status[1] }}">{{ $status[0] }}</span>
        @endif
    </div>

    <div class="mt-1 flex rounded-lg border {{ $border }} bg-white shadow-sm focus-within:border-indigo-500 focus-within:ring-2 focus-within:ring-indigo-500/20">
        @if ($prefix)
            <span class="flex items-center rounded-l-lg border-r border-zinc-200 bg-zinc-50 px-3 text-sm text-zinc-500" aria-hidden="true">{{ $prefix }}</span>
        @endif

        <input
            id="{{ $id }}"
            type="{{ $type }}"
            wire:model.blur="{{ $model }}"
            @if ($inputmode) inputmode="{{ $inputmode }}" @endif
            aria-invalid="{{ $error ? 'true' : 'false' }}"
            @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
            class="min-w-0 flex-1 rounded-lg border-0 bg-transparent px-3 py-2.5 text-base focus:outline-none sm:py-2 sm:text-sm"
        >
    </div>

    @if ($edited)
        <p id="{{ $id }}-hint" class="mt-1 text-xs text-zinc-500">AI read: {{ $aiValue !== '' ? $aiValue : '(nothing)' }}</p>
    @endif

    @if ($error)
        <p id="{{ $id }}-error" class="mt-1 text-xs text-rose-600" role="alert">{{ $error }}</p>
    @endif
</div>

@props(['tone' => 'success', 'title' => null])

@php
    $classes = match ($tone) {
        'success' => 'border-emerald-200 bg-emerald-50 text-emerald-800',
        'warning' => 'border-amber-200 bg-amber-50 text-amber-800',
        'danger' => 'border-rose-200 bg-rose-50 text-rose-800',
        'info' => 'border-sky-200 bg-sky-50 text-sky-800',
        default => 'border-zinc-200 bg-zinc-50 text-zinc-700',
    };
@endphp

<div {{ $attributes->class("rounded-xl border p-4 text-sm {$classes}") }}>
    @if ($title)
        <p class="font-semibold">{{ $title }}</p>
    @endif

    <div @class(['mt-0.5' => $title])>{{ $slot }}</div>
</div>

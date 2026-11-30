@props(['rows', 'currency', 'empty' => 'Nothing to show for this period.'])

@php
    $max = max([1, ...array_column($rows, 'cents')]);
    $total = array_sum(array_column($rows, 'cents'));
@endphp

@if ($rows === [])
    <p class="py-6 text-center text-sm text-zinc-500">{{ $empty }}</p>
@else
    <ul {{ $attributes->class('space-y-3') }}>
        @foreach ($rows as $row)
            <li>
                <div class="flex items-baseline justify-between gap-3 text-sm">
                    <span class="min-w-0 truncate text-zinc-700">
                        {{ $row['name'] }}
                        @if (! empty($row['meta']))
                            <span class="text-xs text-zinc-400">· {{ $row['meta'] }}</span>
                        @endif
                    </span>
                    <span class="shrink-0 font-medium text-zinc-900">{{ (new \App\ValueObjects\Money($row['cents'], $currency))->format() }}</span>
                </div>
                <div class="mt-1 flex items-center gap-2">
                    <div class="h-2 flex-1 overflow-hidden rounded-full bg-zinc-100">
                        <div
                            class="h-full rounded-full {{ \App\Enums\CategoryColor::tryFrom($row['color'] ?? '')?->swatchClass() ?? 'bg-indigo-500' }}"
                            style="width: {{ round($row['cents'] / $max * 100, 2) }}%"
                        ></div>
                    </div>
                    <span class="w-10 shrink-0 text-right text-xs text-zinc-500">
                        {{ $total > 0 ? round($row['cents'] / $total * 100) : 0 }}%
                    </span>
                </div>
            </li>
        @endforeach
    </ul>
@endif

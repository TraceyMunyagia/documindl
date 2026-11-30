@props(['points', 'currency', 'caption'])

@php
    $values = array_column($points, 'cents');
    $max = max([1, ...$values]);
    // A tidy top for the axis: 1, 2, 5 or 10 × a power of ten.
    $magnitude = 10 ** (int) floor(log10($max));
    $top = collect([1, 2, 5, 10])->map(fn (int $step): int => $step * $magnitude)->first(fn (int $value): bool => $value >= $max);
    $every = max(1, (int) ceil(count($points) / 8)); // at most about 8 labels
    $short = fn (int $cents): string => \Illuminate\Support\Number::abbreviate($cents / 100, maxPrecision: 1);
    $money = fn (int $cents): string => (new \App\ValueObjects\Money($cents, $currency))->format();
@endphp

<figure {{ $attributes->class('w-full') }}>
    <div class="flex gap-3" aria-hidden="true">
        <div class="flex h-56 w-12 shrink-0 flex-col justify-between text-right text-[11px] leading-none text-zinc-400">
            @foreach ([1, 0.75, 0.5, 0.25, 0] as $fraction)
                <span>{{ $short((int) round($top * $fraction)) }}</span>
            @endforeach
        </div>

        <div class="relative h-56 flex-1">
            @foreach ([0, 25, 50, 75, 100] as $line)
                <div class="absolute inset-x-0 border-t border-zinc-100" style="bottom: {{ $line }}%"></div>
            @endforeach

            <div class="relative flex h-full items-end gap-px sm:gap-1">
                @foreach ($points as $point)
                    <div class="group flex h-full min-w-0 flex-1 items-end" title="{{ $point['label'] }}: {{ $money($point['cents']) }}">
                        <div
                            class="w-full rounded-t-sm bg-indigo-500 group-hover:bg-indigo-600"
                            style="height: {{ $point['cents'] > 0 ? max(1, round($point['cents'] / $top * 100, 2)) : 0 }}%"
                        ></div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <div class="mt-2 flex gap-px pl-[3.75rem] text-[11px] text-zinc-500 sm:gap-1" aria-hidden="true">
        @foreach ($points as $point)
            <span class="min-w-0 flex-1 truncate text-center">{{ $loop->index % $every === 0 ? $point['label'] : '' }}</span>
        @endforeach
    </div>

    {{-- The same numbers as a table, for screen readers (and tests). --}}
    <table class="sr-only">
        <caption>{{ $caption }}</caption>
        <thead>
            <tr><th scope="col">Period</th><th scope="col">Spending</th></tr>
        </thead>
        <tbody>
            @foreach ($points as $point)
                <tr><td>{{ $point['label'] }}</td><td>{{ $money($point['cents']) }}</td></tr>
            @endforeach
        </tbody>
    </table>
</figure>

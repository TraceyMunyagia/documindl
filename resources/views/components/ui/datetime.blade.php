@props(['value', 'format' => 'j M Y, H:i'])

@if ($value)
    @php
        $date = $value instanceof \DateTimeInterface
            ? \Illuminate\Support\Carbon::instance($value)
            : \Illuminate\Support\Carbon::parse($value);
        $local = $date->timezone(config('documind.display_timezone'));
    @endphp
    <time datetime="{{ $local->toIso8601String() }}" {{ $attributes }}>{{ $local->format($format) }}</time>
@else
    <span {{ $attributes }}>—</span>
@endif

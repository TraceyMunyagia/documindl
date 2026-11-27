@props(['invoice'])

@if ($invoice->due_date === null)
    <span class="text-zinc-400">—</span>
@else
    @php $days = $invoice->daysUntilDue(); @endphp

    <span class="text-zinc-900">{{ $invoice->due_date->format('j M Y') }}</span>

    @if ($invoice->status->isOpen())
        <span @class([
            'block text-xs',
            'font-medium text-rose-600' => $days < 0,
            'text-amber-700' => $days >= 0 && $days <= 7,
            'text-zinc-500' => $days > 7,
        ])>
            @if ($days < 0)
                {{ abs($days) }} {{ \Illuminate\Support\Str::plural('day', abs($days)) }} overdue
            @elseif ($days === 0)
                Due today
            @elseif ($days === 1)
                Due tomorrow
            @else
                In {{ $days }} days
            @endif
        </span>
    @endif
@endif

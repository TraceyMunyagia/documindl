@props(['task'])

@if ($task->due_date === null)
    <span class="text-xs text-zinc-400">No due date</span>
@else
    @php $days = $task->daysUntilDue(); $open = $task->isOpen(); @endphp

    <span @class([
        'text-xs',
        'font-medium text-rose-600' => $open && $days < 0,
        'text-amber-700' => $open && $days >= 0 && $days <= 1,
        'text-zinc-500' => ! $open || $days > 1,
    ])>
        @if (! $open)
            Was due {{ $task->due_date->format('j M') }}
        @elseif ($days < 0)
            {{ abs($days) }} {{ \Illuminate\Support\Str::plural('day', abs($days)) }} overdue
        @elseif ($days === 0)
            Due today
        @elseif ($days === 1)
            Due tomorrow
        @else
            Due {{ $task->due_date->format('j M') }}
        @endif
    </span>
@endif

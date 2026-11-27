<?php

use App\Actions\Tasks\ChangeTaskStatus;
use App\Actions\Tasks\CreateTask;
use App\Actions\Tasks\ReassignTask;
use App\Enums\TaskStatus;
use App\Exceptions\TaskActionException;
use App\Models\Task;
use App\Models\User;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts.documind')] #[Title('Tasks')] class extends Component
{
    use WithPagination;

    private const array VIEWS = ['mine', 'team', 'done'];

    #[Url(except: 'mine')]
    public string $view = 'mine';

    public bool $creating = false;

    public string $title = '';

    public string $description = '';

    public string $dueDate = '';

    public string $assignTo = '';

    public ?string $notice = null;

    public ?string $problem = null;

    public function mount(): void
    {
        $this->authorize('viewAny', Task::class);

        if (! in_array($this->view, self::VIEWS, true)) {
            $this->view = 'mine';
        }
    }

    public function updatedView(): void
    {
        if (! in_array($this->view, self::VIEWS, true)) {
            $this->view = 'mine';
        }

        $this->resetPage();
    }

    /** Looked up once per request, so permission checks on each row cost no queries. */
    #[Computed]
    public function canManage(): bool
    {
        $user = auth()->user();

        return $user->roleIn($user->current_business_id)?->canManage() ?? false;
    }

    #[Computed]
    public function members()
    {
        return auth()->user()->currentBusiness->members()->orderBy('name')->get();
    }

    /** @return array{mine: int, team: int} */
    #[Computed]
    public function counts(): array
    {
        return [
            'mine' => Task::query()->open()->where('assigned_to', auth()->id())->count(),
            'team' => Task::query()->open()->count(),
        ];
    }

    #[Computed]
    public function tasks()
    {
        $query = Task::query()->with(['assignee', 'taskable']);

        if ($this->view === 'done') {
            $query->where('status', TaskStatus::Done->value)->latest('completed_at')->orderByDesc('id');
        } else {
            $query->open()
                ->when($this->view === 'mine', fn ($query) => $query->where('assigned_to', auth()->id()))
                ->orderByRaw('due_date asc nulls last')
                ->orderBy('id');
        }

        return $query->paginate(20);
    }

    public function startCreating(): void
    {
        $this->authorize('create', Task::class);

        $this->resetValidation();
        $this->creating = true;
    }

    public function cancelCreating(): void
    {
        $this->reset('title', 'description', 'dueDate', 'assignTo');
        $this->resetValidation();
        $this->creating = false;
    }

    public function create(CreateTask $createTask): void
    {
        $this->authorize('create', Task::class);

        $allowed = $this->canManage
            ? $this->members->pluck('id')->map(fn ($id): string => (string) $id)->all()
            : [(string) auth()->id()];

        $this->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:2000'],
            'dueDate' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:' . now(config('documind.display_timezone'))->toDateString()],
            'assignTo' => ['nullable', Rule::in($allowed)],
        ], [
            'dueDate.after_or_equal' => "The due date can't be in the past.",
            'assignTo.in' => $this->canManage ? 'Choose someone in this business.' : 'You can only create tasks for yourself.',
        ], [
            'dueDate' => 'due date',
            'assignTo' => 'person',
        ]);

        $assignee = $this->assignTo === '' ? auth()->user() : User::query()->findOrFail((int) $this->assignTo);

        $created = $this->act(fn () => $createTask->handle(
            auth()->user()->currentBusiness,
            auth()->user(),
            $this->title,
            $assignee,
            $this->dueDate ?: null,
            $this->description ?: null,
        ), 'Task created.');

        if ($created) {
            $this->cancelCreating();
        }
    }

    public function start(int $taskId): void
    {
        $this->changeStatus($taskId, TaskStatus::InProgress, 'Task started.');
    }

    public function complete(int $taskId): void
    {
        $this->changeStatus($taskId, TaskStatus::Done, 'Task done.');
    }

    public function reopen(int $taskId): void
    {
        $this->changeStatus($taskId, TaskStatus::Open, 'Task reopened.');
    }

    public function reassign(int $taskId, string $userId): void
    {
        $task = Task::query()->findOrFail($taskId);
        $this->authorize('assign', $task);

        if ($userId === '' || (int) $userId === $task->assigned_to) {
            return;
        }

        $to = $this->members->firstWhere('id', (int) $userId);

        if ($to === null) {
            $this->problem = TaskActionException::notAMember()->getMessage();

            return;
        }

        $this->act(fn () => app(ReassignTask::class)->handle($task, auth()->user(), $to), "Task given to {$to->name}.");
    }

    private function changeStatus(int $taskId, TaskStatus $status, string $message): void
    {
        $task = Task::query()->findOrFail($taskId);
        $this->authorize('update', $task);

        $this->act(fn () => app(ChangeTaskStatus::class)->handle($task, auth()->user(), $status), $message);
    }

    private function act(Closure $action, string $message): bool
    {
        try {
            $action();
        } catch (TaskActionException $e) {
            $this->problem = $e->getMessage();
            $this->notice = null;

            return false;
        }

        $this->notice = $message;
        $this->problem = null;
        unset($this->tasks, $this->counts);

        return true;
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h2 class="text-xl font-semibold tracking-tight text-zinc-900">Tasks</h2>
            <p class="mt-1 text-sm text-zinc-500">Approval and payment tasks come from invoices automatically. Add your own for anything else.</p>
        </div>

        @unless ($creating)
            <button
                type="button"
                wire:click="startCreating"
                class="inline-flex items-center gap-2 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500"
            >
                <flux:icon.plus class="size-4" />
                New task
            </button>
        @endunless
    </div>

    @if ($notice)
        <x-ui.notice>{{ $notice }}</x-ui.notice>
    @endif

    @if ($problem)
        <x-ui.notice tone="danger">{{ $problem }}</x-ui.notice>
    @endif

    @php $input = 'mt-1 block w-full rounded-lg border border-zinc-300 px-3 py-2 text-sm shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20'; @endphp

    @if ($creating)
        <form wire:submit="create" class="space-y-4 rounded-xl border border-indigo-200 bg-white p-5 shadow-sm">
            <div>
                <label for="task-title" class="block text-sm font-medium text-zinc-700">What needs doing?</label>
                <input id="task-title" type="text" wire:model="title" placeholder="e.g. Ask the landlord for the November rent invoice" class="{{ $input }}">
                @error('title') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="task-description" class="block text-sm font-medium text-zinc-700">Details (optional)</label>
                <textarea id="task-description" wire:model="description" rows="2" class="{{ $input }}"></textarea>
                @error('description') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="task-due" class="block text-sm font-medium text-zinc-700">Due date (optional)</label>
                    <input id="task-due" type="date" wire:model="dueDate" min="{{ now(config('documind.display_timezone'))->toDateString() }}" class="{{ $input }}">
                    @error('dueDate') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="task-assignee" class="block text-sm font-medium text-zinc-700">For</label>
                    @if ($this->canManage)
                        <select id="task-assignee" wire:model="assignTo" class="{{ $input }}">
                            <option value="">Me</option>
                            @foreach ($this->members as $member)
                                @unless ($member->id === auth()->id())
                                    <option value="{{ $member->id }}">{{ $member->name }}</option>
                                @endunless
                            @endforeach
                        </select>
                    @else
                        <p id="task-assignee" class="mt-2 text-sm text-zinc-600">You</p>
                    @endif
                    @error('assignTo') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="flex justify-end gap-2">
                <button type="button" wire:click="cancelCreating" class="rounded-lg px-3 py-2 text-sm text-zinc-600 hover:bg-zinc-100">Cancel</button>
                <button type="submit" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500">Create task</button>
            </div>
        </form>
    @endif

    <div class="flex gap-1 border-b border-zinc-200" role="tablist" aria-label="Which tasks">
        @foreach (['mine' => 'My tasks', 'team' => 'Everyone', 'done' => 'Done'] as $key => $label)
            <button
                type="button"
                role="tab"
                aria-selected="{{ $view === $key ? 'true' : 'false' }}"
                wire:click="$set('view', '{{ $key }}')"
                @class([
                    '-mb-px border-b-2 px-4 py-2 text-sm font-medium',
                    'border-indigo-600 text-indigo-700' => $view === $key,
                    'border-transparent text-zinc-500 hover:text-zinc-900' => $view !== $key,
                ])
            >
                {{ $label }}
                @if ($key !== 'done')
                    <span class="ml-1 rounded-full bg-zinc-100 px-2 py-0.5 text-xs text-zinc-600">{{ $this->counts[$key] }}</span>
                @endif
            </button>
        @endforeach
    </div>

    @if ($this->tasks->isEmpty())
        <x-ui.empty-state
            :title="match ($view) { 'mine' => 'Nothing on your list', 'team' => 'No open tasks', default => 'Nothing finished yet' }"
            :description="$view === 'mine' ? 'Approval and payment tasks appear here when invoices need you.' : 'Tasks appear here as invoices move through approval and payment.'"
        >
            <x-slot:icon>
                <flux:icon.clipboard-document-check class="size-6" />
            </x-slot:icon>
        </x-ui.empty-state>
    @else
        <ul class="divide-y divide-zinc-100 rounded-xl border border-zinc-200 bg-white shadow-sm">
            @foreach ($this->tasks as $task)
                <li class="flex flex-wrap items-start gap-4 px-5 py-4" wire:key="task-{{ $task->id }}">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <p @class([
                                'text-sm font-medium',
                                'text-zinc-900' => $task->isOpen(),
                                'text-zinc-500 line-through' => ! $task->isOpen(),
                            ])>{{ $task->title }}</p>

                            @if ($task->isAutomatic())
                                <x-ui.badge color="indigo">{{ $task->kind->label() }}</x-ui.badge>
                            @endif
                            @if ($task->status === \App\Enums\TaskStatus::InProgress)
                                <x-ui.badge color="sky">In progress</x-ui.badge>
                            @endif
                        </div>

                        @if ($task->description)
                            <p class="mt-1 line-clamp-2 text-sm text-zinc-600">{{ $task->description }}</p>
                        @endif

                        <p class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-zinc-500">
                            <x-task.due :task="$task" />
                            <span>{{ $task->assignee?->name ?? 'Unassigned' }}</span>
                            @if (! $task->isOpen() && $task->completed_at)
                                <span>Done <x-ui.datetime :value="$task->completed_at" format="j M, H:i" /></span>
                            @endif
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        @if ($task->taskable instanceof \App\Models\Invoice)
                            <a
                                href="{{ route('invoices.show', $task->taskable) }}"
                                wire:navigate
                                class="rounded-lg border border-zinc-300 bg-white px-3 py-1.5 text-sm font-medium text-zinc-700 hover:bg-zinc-50"
                            >
                                Open invoice
                            </a>
                        @endif

                        @if ($task->isChangeableBy(auth()->user(), $this->canManage))
                            @if ($task->status === \App\Enums\TaskStatus::Open)
                                <button type="button" wire:click="start({{ $task->id }})" class="rounded-lg px-3 py-1.5 text-sm text-zinc-600 hover:bg-zinc-100">Start</button>
                            @endif

                            @if ($task->isOpen())
                                <button type="button" wire:click="complete({{ $task->id }})" class="rounded-lg bg-emerald-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-emerald-500">Done</button>
                            @else
                                <button type="button" wire:click="reopen({{ $task->id }})" class="rounded-lg px-3 py-1.5 text-sm text-zinc-600 hover:bg-zinc-100">Reopen</button>
                            @endif
                        @endif

                        @if ($this->canManage && $task->isOpen())
                            <select
                                wire:change="reassign({{ $task->id }}, $event.target.value)"
                                aria-label="Give “{{ $task->title }}” to"
                                class="rounded-lg border border-zinc-300 px-2 py-1.5 text-sm"
                            >
                                @if ($task->assigned_to === null)
                                    <option value="" selected disabled>Unassigned</option>
                                @endif
                                @foreach ($this->members as $member)
                                    <option value="{{ $member->id }}" @selected($member->id === $task->assigned_to)>{{ $member->name }}</option>
                                @endforeach
                            </select>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>

        {{ $this->tasks->links() }}
    @endif
</div>

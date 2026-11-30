<?php

use App\Actions\Insights\AskQuestion;
use App\Exceptions\InsightUnavailableException;
use App\Insights\Suggestions;
use App\Models\InsightQuestion;
use Carbon\CarbonImmutable;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Layout('layouts.documind')] #[Title('Insights')] class extends Component
{
    public string $question = '';

    #[Url(as: 'answer')]
    public ?int $showing = null;

    public function ask(AskQuestion $ask): void
    {
        $this->validate([
            'question' => ['required', 'string', 'min:3', 'max:' . config('documind.insights.max_question_chars')],
        ]);

        try {
            $asked = $ask->handle(auth()->user(), trim($this->question));
        } catch (InsightUnavailableException $exception) {
            $this->addError('question', $exception->getMessage());

            return;
        }

        $this->reset('question');
        $this->display($asked->id);
    }

    public function suggest(string $key, AskQuestion $ask): void
    {
        try {
            $this->display($ask->suggestion(auth()->user(), $key)->id);
        } catch (InsightUnavailableException $exception) {
            $this->addError('question', $exception->getMessage());
        }
    }

    public function refresh(int $id, AskQuestion $ask): void
    {
        $previous = InsightQuestion::query()->where('user_id', auth()->id())->findOrFail($id);

        $this->display($ask->again(auth()->user(), $previous)->id);
    }

    public function display(int $id): void
    {
        $this->showing = $id;
        unset($this->current, $this->history);
    }

    public function clearHistory(): void
    {
        InsightQuestion::query()->where('user_id', auth()->id())->delete();

        $this->showing = null;
        unset($this->current, $this->history);
    }

    #[Computed]
    public function aiEnabled(): bool
    {
        return (bool) config('documind.ai.enabled');
    }

    #[Computed]
    public function suggestions(): array
    {
        return Suggestions::all(CarbonImmutable::parse(now(config('documind.display_timezone'))->toDateString()));
    }

    /** Only your own questions, in this business. Someone else's ID in the URL shows nothing. */
    #[Computed]
    public function current(): ?InsightQuestion
    {
        return $this->showing === null
            ? null
            : InsightQuestion::query()->where('user_id', auth()->id())->find($this->showing);
    }

    #[Computed]
    public function history()
    {
        return InsightQuestion::query()
            ->where('user_id', auth()->id())
            ->latest('id')
            ->limit((int) config('documind.insights.history'))
            ->get(['id', 'question', 'status', 'created_at']);
    }
};
?>

<div class="space-y-8">
    <div>
        <h2 class="text-2xl font-semibold tracking-tight text-zinc-900">Insights</h2>
        <p class="mt-1 text-sm text-zinc-500">
            Ask about spending, suppliers and invoices in plain English or Swahili. Answers come straight from your records.
        </p>
    </div>

    @unless ($this->aiEnabled)
        <x-ui.notice tone="info">
            The AI is switched off, so typed questions are unavailable. The suggested questions below still work.
        </x-ui.notice>
    @endunless

    <form wire:submit="ask" class="rounded-xl border border-zinc-200 bg-white p-5 shadow-sm">
        <label for="question" class="block text-sm font-medium text-zinc-900">Ask a question</label>

        <div class="mt-2 flex flex-col gap-3 sm:flex-row">
            <input
                id="question"
                type="text"
                wire:model="question"
                maxlength="{{ config('documind.insights.max_question_chars') }}"
                placeholder="e.g. How much did we spend on supplies last month?"
                autocomplete="off"
                aria-describedby="question-help @error('question') question-error @enderror"
                @disabled(! $this->aiEnabled)
                class="min-w-0 flex-1 rounded-lg border border-zinc-300 px-3 py-2 text-sm shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 disabled:bg-zinc-50"
            >
            <button
                type="submit"
                wire:loading.attr="disabled"
                wire:target="ask"
                @disabled(! $this->aiEnabled)
                class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500 disabled:opacity-50"
            >
                <span wire:loading.remove wire:target="ask">Ask</span>
                <span wire:loading wire:target="ask">Thinking…</span>
            </button>
        </div>

        <p id="question-help" class="mt-2 text-xs text-zinc-500">DocuMind only reads your records. It never changes anything.</p>

        @error('question')
            <p id="question-error" class="mt-2 text-sm text-rose-600" role="alert">{{ $message }}</p>
        @enderror

        <div class="mt-5">
            <p class="text-xs font-medium text-zinc-500">Or try one of these</p>
            <div class="mt-2 flex flex-wrap gap-2">
                @foreach ($this->suggestions as $key => $suggestion)
                    <button
                        type="button"
                        wire:key="suggestion-{{ $key }}"
                        wire:click="suggest('{{ $key }}')"
                        class="rounded-full border border-zinc-200 bg-zinc-50 px-3 py-1.5 text-xs font-medium text-zinc-700 hover:border-indigo-300 hover:bg-indigo-50 hover:text-indigo-700"
                    >{{ $suggestion['label'] }}</button>
                @endforeach
            </div>
        </div>
    </form>

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="lg:col-span-2" aria-live="polite" aria-label="Answer" wire:loading.class="opacity-60" wire:target="ask, suggest, refresh">
            @if ($this->current)
                @php
                    $asked = $this->current;
                    $result = $asked->result();
                    $reading = $asked->reading();
                @endphp

                <article class="rounded-xl border border-zinc-200 bg-white p-6 shadow-sm" wire:key="answer-{{ $asked->id }}">
                    <p class="text-xs font-medium uppercase tracking-wide text-zinc-400">You asked</p>
                    <p class="mt-1 text-sm text-zinc-700">{{ $asked->question }}</p>

                    <h3 class="mt-4 text-lg font-semibold text-zinc-900">{{ $result->sentence }}</h3>

                    @if ($result->answered)
                        <div class="mt-3 flex flex-wrap items-center gap-1.5">
                            <span class="text-xs text-zinc-400">Understood as</span>
                            @foreach ($reading->describe() as $part)
                                <x-ui.badge color="zinc">{{ $part }}</x-ui.badge>
                            @endforeach
                        </div>
                    @endif

                    @foreach ($result->notes as $note)
                        <p class="mt-3 text-sm text-zinc-600">{{ $note }}</p>
                    @endforeach

                    @if ($result->chart !== [])
                        <x-chart.bars class="mt-6" :points="$result->chart" :currency="$result->currency" :caption="$result->chartCaption" />
                    @endif

                    @if ($result->rows !== [])
                        <div class="mt-6 overflow-x-auto">
                            <table class="min-w-full text-sm">
                                <thead class="border-b border-zinc-200">
                                    <tr>
                                        @foreach ($result->columns as $column)
                                            <th scope="col" @class(['px-3 py-2 font-medium text-zinc-500', 'text-right' => $loop->last, 'text-left' => ! $loop->last])>{{ $column }}</th>
                                        @endforeach
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-zinc-100">
                                    @foreach ($result->rows as $row)
                                        <tr>
                                            @foreach ($row['cells'] as $cell)
                                                <td @class(['px-3 py-2', 'text-right font-medium text-zinc-900' => $loop->last, 'text-zinc-700' => ! $loop->last])>
                                                    @if ($loop->first && $row['url'])
                                                        <a href="{{ $row['url'] }}" wire:navigate class="font-medium text-indigo-600 hover:text-indigo-500">{{ $cell }}</a>
                                                    @else
                                                        {{ $cell }}
                                                    @endif
                                                </td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif

                    @unless ($result->answered)
                        <div class="mt-5">
                            <p class="text-xs font-medium text-zinc-500">You could ask</p>
                            <div class="mt-2 flex flex-wrap gap-2">
                                @foreach (array_slice($this->suggestions, 0, 4, true) as $key => $suggestion)
                                    <button type="button" wire:key="retry-{{ $key }}" wire:click="suggest('{{ $key }}')" class="rounded-full border border-zinc-200 px-3 py-1.5 text-xs font-medium text-zinc-700 hover:bg-zinc-50">
                                        {{ $suggestion['label'] }}
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @endunless

                    <div class="mt-6 flex flex-wrap items-center justify-between gap-3 border-t border-zinc-100 pt-4 text-xs text-zinc-500">
                        <span>
                            Answered <x-ui.datetime :value="$asked->created_at" format="j M, H:i" />
                            @if ($result->answered)
                                · <button type="button" wire:click="refresh({{ $asked->id }})" class="font-medium text-zinc-700 hover:text-zinc-900">Refresh numbers</button>
                            @endif
                        </span>
                        @if ($result->link)
                            <a href="{{ $result->link['url'] }}" wire:navigate class="font-medium text-indigo-600 hover:text-indigo-500">{{ $result->link['label'] }} →</a>
                        @endif
                    </div>
                </article>
            @else
                <div class="rounded-xl border border-dashed border-zinc-300 p-10 text-center">
                    <flux:icon.sparkles class="mx-auto size-8 text-zinc-400" />
                    <p class="mt-3 text-sm font-medium text-zinc-900">Ask a question to get started</p>
                    <p class="mt-1 text-sm text-zinc-500">Answers appear here, with links to the invoices behind every number.</p>
                </div>
            @endif
        </section>

        <aside class="rounded-xl border border-zinc-200 bg-white shadow-sm">
            <div class="flex items-center justify-between border-b border-zinc-100 px-5 py-4">
                <h3 class="text-sm font-semibold text-zinc-900">Your recent questions</h3>
                @if ($this->history->isNotEmpty())
                    <button type="button" wire:click="clearHistory" wire:confirm="Clear all your saved questions?" class="text-xs font-medium text-zinc-500 hover:text-zinc-900">Clear</button>
                @endif
            </div>

            @if ($this->history->isEmpty())
                <p class="px-5 py-4 text-sm text-zinc-500">Questions you ask will be saved here.</p>
            @else
                <ul class="divide-y divide-zinc-100">
                    @foreach ($this->history as $item)
                        <li wire:key="history-{{ $item->id }}">
                            <button
                                type="button"
                                wire:click="display({{ $item->id }})"
                                @if ($item->id === $showing) aria-current="true" @endif
                                @class(['block w-full px-5 py-3 text-left hover:bg-zinc-50', 'bg-indigo-50/60' => $item->id === $showing])
                            >
                                <span class="block truncate text-sm text-zinc-900">{{ $item->question }}</span>
                                <span class="mt-0.5 block text-xs text-zinc-400">
                                    <x-ui.datetime :value="$item->created_at" format="j M, H:i" />
                                    @if ($item->status === \App\Models\InsightQuestion::UNSUPPORTED) · not answered @endif
                                </span>
                            </button>
                        </li>
                    @endforeach
                </ul>
            @endif
        </aside>
    </div>
</div>

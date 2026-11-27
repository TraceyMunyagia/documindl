<?php

use App\Actions\Invoices\ApproveInvoice;
use App\Actions\Invoices\RecordPayment;
use App\Actions\Invoices\UndoPayment;
use App\Enums\PaymentMethod;
use App\Exceptions\InvoiceActionException;
use App\Invoices\DuplicateCriteria;
use App\Invoices\DuplicateFinder;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\Invoice;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.documind')] #[Title('Invoice')] class extends Component
{
    #[Locked]
    public Invoice $invoice;

    public bool $recordingPayment = false;

    public string $paidOn = '';

    public string $paymentMethod = 'mpesa';

    public string $paymentReference = '';

    public ?string $notice = null;

    public ?string $problem = null;

    public function mount(Invoice $invoice): void
    {
        $this->authorize('view', $invoice);

        $this->invoice = $this->withRelations($invoice);
        $this->paidOn = $this->today();
    }

    /** The invoice's own events, plus the upload and review of its document. */
    #[Computed]
    public function timeline()
    {
        return AuditLog::query()
            ->with('user')
            ->where(function ($query): void {
                $query->where(fn ($query) => $query
                    ->where('auditable_type', $this->invoice->getMorphClass())
                    ->where('auditable_id', $this->invoice->id));

                if ($this->invoice->document_id) {
                    $query->orWhere(fn ($query) => $query
                        ->where('auditable_type', (new Document)->getMorphClass())
                        ->where('auditable_id', $this->invoice->document_id)
                        ->whereIn('action', ['document.uploaded', 'document.verified']));
                }
            })
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }
        #[Computed]
    public function similar()
    {
        return app(DuplicateFinder::class)->find(
            $this->invoice->business_id,
            DuplicateCriteria::fromInvoice($this->invoice),
            ignoreInvoiceId: $this->invoice->id,
        );
    }

    /** Documents a reviewer marked as copies of this invoice. */
    #[Computed]
    public function caughtCopies()
    {
        return Document::query()->where('duplicate_of_invoice_id', $this->invoice->id)->latest()->get();
    }

    public function approve(ApproveInvoice $approveInvoice): void
    {
        $this->authorize('approve', $this->invoice);

        $this->attempt(fn () => $approveInvoice->handle($this->invoice, auth()->user()), 'Invoice approved.');
    }

    public function startPayment(): void
    {
        $this->authorize('pay', $this->invoice);

        $this->paidOn = $this->today();
        $this->resetValidation();
        $this->recordingPayment = true;
    }

    public function cancelPayment(): void
    {
        $this->resetValidation();
        $this->recordingPayment = false;
    }

    public function recordPayment(RecordPayment $recordPayment): void
    {
        $this->authorize('pay', $this->invoice);

        $this->validate([
            'paidOn' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:' . $this->invoice->issue_date->toDateString(),
                'before_or_equal:' . $this->today(),
            ],
            'paymentMethod' => ['required', Rule::enum(PaymentMethod::class)],
            'paymentReference' => ['nullable', 'string', 'max:100'],
        ], [
            'paidOn.after_or_equal' => "The payment date can't be before the invoice was issued.",
            'paidOn.before_or_equal' => "The payment date can't be in the future.",
        ], [
            'paidOn' => 'payment date',
            'paymentReference' => 'reference',
        ]);

        $recorded = $this->attempt(fn () => $recordPayment->handle(
            $this->invoice,
            auth()->user(),
            CarbonImmutable::createFromFormat('!Y-m-d', $this->paidOn),
            PaymentMethod::from($this->paymentMethod),
            $this->paymentReference,
        ), 'Payment recorded.');

        if ($recorded) {
            $this->recordingPayment = false;
            $this->reset('paymentReference');
        }
    }

    public function undoPayment(UndoPayment $undoPayment): void
    {
        $this->authorize('undoPayment', $this->invoice);

        $this->attempt(fn () => $undoPayment->handle($this->invoice, auth()->user()), 'Payment removed. The invoice is open again.');
    }

    /** Runs an action, turning "someone changed it first" into a message instead of an error page. */
    private function attempt(Closure $action, string $successMessage): bool
    {
        try {
            $action();
        } catch (InvoiceActionException $e) {
            $this->problem = $e->getMessage();
            $this->notice = null;
            $this->refreshInvoice();

            return false;
        }

        $this->notice = $successMessage;
        $this->problem = null;
        $this->refreshInvoice();

        return true;
    }

    private function refreshInvoice(): void
    {
        $this->invoice = $this->withRelations($this->invoice->refresh());
                unset($this->timeline, $this->similar, $this->caughtCopies);
    }

    private function withRelations(Invoice $invoice): Invoice
    {
        return $invoice->load(['document', 'approver', 'payer']);
    }

    private function today(): string
    {
        return now(config('documind.display_timezone'))->toDateString();
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
            <a href="{{ route('invoices.index') }}" wire:navigate class="text-sm text-zinc-500 hover:text-zinc-900">&larr; Invoices</a>
            <h2 class="mt-1 truncate text-xl font-semibold tracking-tight text-zinc-900">{{ $invoice->supplier_name }}</h2>
            <p class="text-sm text-zinc-500">{{ $invoice->kind->label() }} {{ $invoice->invoice_number }}</p>
            <div class="mt-2 flex flex-wrap items-center gap-2">
                <x-ui.badge :color="$invoice->status->color()">{{ $invoice->status->label() }}</x-ui.badge>
                @if ($invoice->isReceipt())
                    <x-ui.badge>Receipt</x-ui.badge>
                @elseif ($invoice->status === \App\Enums\InvoiceStatus::Overdue && $invoice->isApproved())
                    <x-ui.badge color="sky">Approved</x-ui.badge>
                @endif
            </div>
        </div>

        <p class="text-2xl font-semibold tracking-tight text-zinc-900">{{ $invoice->total->format() }}</p>
    </div>

    @if ($notice)
        <x-ui.notice>{{ $notice }}</x-ui.notice>
    @endif

    @if ($problem)
        <x-ui.notice tone="danger">{{ $problem }}</x-ui.notice>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-3 lg:col-span-2">
            @if ($invoice->document)
                <x-document.preview :document="$invoice->document" />
                <a href="{{ route('documents.show', $invoice->document) }}" wire:navigate class="inline-flex text-sm font-medium text-indigo-600 hover:text-indigo-500">
                    Open the document &rarr;
                </a>
            @else
                <x-ui.empty-state title="No document linked" description="This record isn't linked to an uploaded document." />
            @endif
        </div>

        <div class="space-y-6">
            {{-- Next step --}}
            <div class="rounded-xl border border-zinc-200 bg-white p-5 shadow-sm">
                <h3 class="text-sm font-semibold text-zinc-900">Next step</h3>

                @if ($invoice->isReceipt())
                    <p class="mt-2 text-sm text-zinc-600">This receipt is proof of a payment already made, so there's nothing to approve or pay.</p>
                @elseif ($invoice->canBeApproved())
                    @can('approve', $invoice)
                        <p class="mt-2 text-sm text-zinc-600">Check the details against the document, then approve it for payment.</p>
                        <button
                            type="button"
                            wire:click="approve"
                            wire:loading.attr="disabled"
                            class="mt-3 inline-flex items-center gap-2 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500 disabled:opacity-60"
                        >
                            <flux:icon.check class="size-4" />
                            Approve for payment
                        </button>
                    @else
                        <p class="mt-2 text-sm text-zinc-600">Waiting for a manager or the owner to approve it.</p>
                    @endcan
                @elseif ($invoice->canBePaid())
                    @can('pay', $invoice)
                        @if ($recordingPayment)
                            <form wire:submit="recordPayment" class="mt-3 space-y-3">
                                <div>
                                    <label for="paid-on" class="block text-sm font-medium text-zinc-700">Paid on</label>
                                    <input
                                        id="paid-on"
                                        type="date"
                                        wire:model="paidOn"
                                        max="{{ now(config('documind.display_timezone'))->toDateString() }}"
                                        class="mt-1 block w-full rounded-lg border border-zinc-300 px-3 py-2 text-sm shadow-sm"
                                    >
                                    @error('paidOn') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                                </div>

                                <div>
                                    <label for="payment-method" class="block text-sm font-medium text-zinc-700">Method</label>
                                    <select id="payment-method" wire:model="paymentMethod" class="mt-1 block w-full rounded-lg border border-zinc-300 px-3 py-2 text-sm shadow-sm">
                                        @foreach (\App\Enums\PaymentMethod::cases() as $option)
                                            <option value="{{ $option->value }}">{{ $option->label() }}</option>
                                        @endforeach
                                    </select>
                                    @error('paymentMethod') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                                </div>

                                <div>
                                    <label for="payment-reference" class="block text-sm font-medium text-zinc-700">Reference (optional)</label>
                                    <input
                                        id="payment-reference"
                                        type="text"
                                        wire:model="paymentReference"
                                        placeholder="e.g. M-Pesa code SKL4XYZ12"
                                        class="mt-1 block w-full rounded-lg border border-zinc-300 px-3 py-2 text-sm shadow-sm"
                                    >
                                    @error('paymentReference') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                                </div>

                                <div class="flex justify-end gap-2">
                                    <button type="button" wire:click="cancelPayment" class="rounded-lg px-3 py-2 text-sm text-zinc-600 hover:bg-zinc-100">Cancel</button>
                                    <button type="submit" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-500">Save payment</button>
                                </div>
                            </form>
                        @else
                            <p class="mt-2 text-sm text-zinc-600">Approved and ready to pay. Record the payment once it's been made.</p>
                            <button
                                type="button"
                                wire:click="startPayment"
                                class="mt-3 inline-flex items-center gap-2 rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-500"
                            >
                                <flux:icon.banknotes class="size-4" />
                                Record payment
                            </button>
                        @endif
                    @else
                        <p class="mt-2 text-sm text-zinc-600">Approved – waiting for a manager or the owner to record the payment.</p>
                    @endcan
                @elseif ($invoice->canUndoPayment())
                    <p class="mt-2 text-sm text-zinc-600">
                        Paid on <x-ui.datetime :value="$invoice->paid_at" format="j M Y" />
                        @if ($invoice->payment_method) by {{ $invoice->payment_method->label() }} @endif
                        @if ($invoice->payment_reference) (ref {{ $invoice->payment_reference }}) @endif.
                    </p>
                    @can('undoPayment', $invoice)
                        <button
                            type="button"
                            wire:click="undoPayment"
                            wire:confirm="Remove this payment and reopen the invoice? Only do this if the payment was recorded by mistake."
                            class="mt-3 text-sm font-medium text-rose-600 hover:text-rose-700"
                        >
                            Undo payment
                        </button>
                    @endcan
                @endif
            </div>

            {{-- Details --}}
            <div class="rounded-xl border border-zinc-200 bg-white p-5 shadow-sm">
                <h3 class="text-sm font-semibold text-zinc-900">Details</h3>
                <dl class="mt-4 space-y-3 text-sm">
                    <div class="flex justify-between gap-4">
                        <dt class="text-zinc-500">Issued</dt>
                        <dd class="text-right text-zinc-900">{{ $invoice->issue_date->format('j M Y') }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-zinc-500">Due</dt>
                        <dd class="text-right"><x-invoice.due :invoice="$invoice" /></dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-zinc-500">Tax</dt>
                        <dd class="text-right text-zinc-900">{{ $invoice->tax?->format() ?? '—' }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-zinc-500">Total</dt>
                        <dd class="text-right font-semibold text-zinc-900">{{ $invoice->total->format() }}</dd>
                    </div>
                    @if ($invoice->isApproved())
                        <div class="flex justify-between gap-4">
                            <dt class="text-zinc-500">Approved</dt>
                            <dd class="text-right text-zinc-900">
                                {{ $invoice->approver?->name ?? '—' }}
                                <span class="block text-xs text-zinc-500"><x-ui.datetime :value="$invoice->approved_at" /></span>
                            </dd>
                        </div>
                    @endif
                    @if ($invoice->paid_at && ! $invoice->isReceipt())
                        <div class="flex justify-between gap-4">
                            <dt class="text-zinc-500">Payment recorded by</dt>
                            <dd class="text-right text-zinc-900">{{ $invoice->payer?->name ?? '—' }}</dd>
                        </div>
                    @endif
                </dl>
            </div>
            @if ($this->similar->isNotEmpty() || $this->caughtCopies->isNotEmpty())
                <div class="rounded-xl border border-amber-200 bg-white p-5 shadow-sm">
                    <h3 class="text-sm font-semibold text-zinc-900">Possible duplicates</h3>

                    @if ($this->similar->isNotEmpty())
                        <ul class="mt-3 space-y-3">
                            @foreach ($this->similar as $match)
                                <li class="text-sm" wire:key="similar-{{ $match->invoice->id }}">
                                    <div class="flex items-center justify-between gap-2">
                                        <a href="{{ route('invoices.show', $match->invoice) }}" wire:navigate class="truncate font-medium text-zinc-900 hover:text-indigo-600">
                                            {{ $match->invoice->invoice_number }} · {{ $match->invoice->total->format() }}
                                        </a>
                                        <x-ui.badge :color="$match->level->color()">{{ $match->level->label() }}</x-ui.badge>
                                    </div>
                                    <p class="mt-0.5 text-xs text-zinc-500">{{ implode(', ', $match->reasons) }}</p>
                                </li>
                            @endforeach
                        </ul>
                    @endif

                    @if ($this->caughtCopies->isNotEmpty())
                        <p class="mt-4 text-xs font-medium text-zinc-500">Copies caught on the Review screen</p>
                        <ul class="mt-2 space-y-1 text-sm">
                            @foreach ($this->caughtCopies as $copy)
                                <li wire:key="copy-{{ $copy->id }}">
                                    <a href="{{ route('documents.show', $copy) }}" wire:navigate class="text-indigo-600 hover:text-indigo-500">{{ $copy->original_name }}</a>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endif

            {{-- History --}}
            <div class="rounded-xl border border-zinc-200 bg-white p-5 shadow-sm">
                <h3 class="text-sm font-semibold text-zinc-900">History</h3>

                @php
                    $labels = [
                        'document.uploaded' => 'Document uploaded',
                        'document.verified' => 'Checked and saved on the Review screen',
                        'invoice.created' => 'Invoice record created',
                        'invoice.approved' => 'Approved for payment',
                        'invoice.paid' => 'Payment recorded',
                        'invoice.payment_undone' => 'Payment removed',
                        'invoice.duplicate_overridden' => 'Saved even though a similar invoice exists',
                    ];
                @endphp

                <ol class="mt-4 space-y-4 border-l border-zinc-200 pl-4">
                    @forelse ($this->timeline as $entry)
                        <li class="relative text-sm" wire:key="log-{{ $entry->id }}">
                            <span class="absolute -left-[1.3rem] top-1.5 size-2.5 rounded-full bg-indigo-500 ring-4 ring-white" aria-hidden="true"></span>
                            <p class="font-medium text-zinc-900">{{ $labels[$entry->action] ?? $entry->action }}</p>
                            <p class="text-xs text-zinc-500">
                                {{ $entry->user?->name ?? 'System' }} · <x-ui.datetime :value="$entry->created_at" />
                            </p>
                            @if ($entry->action === 'invoice.paid' && ($entry->changes['reference'] ?? null))
                                <p class="text-xs text-zinc-500">Ref {{ $entry->changes['reference'] }}</p>
                            @endif
                        </li>
                    @empty
                        <li class="text-sm text-zinc-500">No history recorded for this invoice.</li>
                    @endforelse
                </ol>
            </div>
        </div>
    </div>
</div>

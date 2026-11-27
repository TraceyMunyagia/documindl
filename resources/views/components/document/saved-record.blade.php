@props(['invoice', 'type'])

<div class="rounded-xl border border-emerald-200 bg-emerald-50 p-5 text-sm">
    <div class="flex items-center justify-between gap-2">
        <h3 class="font-semibold text-emerald-900">
            Saved as {{ $type === \App\Enums\DocumentType::Receipt ? 'a paid receipt' : 'an invoice' }}
        </h3>
        <x-ui.badge :color="$invoice->status->color()">{{ $invoice->status->label() }}</x-ui.badge>
    </div>

    <dl class="mt-3 space-y-1.5 text-emerald-900">
        <div class="flex justify-between gap-4">
            <dt class="text-emerald-700">Supplier</dt>
            <dd class="text-right">{{ $invoice->supplier_name }}</dd>
        </div>
        <div class="flex justify-between gap-4">
            <dt class="text-emerald-700">Number</dt>
            <dd class="text-right">{{ $invoice->invoice_number }}</dd>
        </div>
        <div class="flex justify-between gap-4">
            <dt class="text-emerald-700">Total</dt>
            <dd class="text-right font-semibold">{{ $invoice->total->format() }}</dd>
        </div>
        @if ($invoice->due_date)
            <div class="flex justify-between gap-4">
                <dt class="text-emerald-700">Due</dt>
                <dd class="text-right"><x-ui.datetime :value="$invoice->due_date" format="j M Y" /></dd>
            </div>
        @endif
    </dl>

        <a href="{{ route('invoices.show', $invoice) }}" wire:navigate class="mt-3 inline-flex text-xs font-semibold text-emerald-800 hover:text-emerald-950">
        Open the invoice &rarr;
    </a>
</div>

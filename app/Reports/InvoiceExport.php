<?php

declare(strict_types=1);

namespace App\Reports;

use App\Analytics\DashboardFilters;
use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use Illuminate\Database\Eloquent\Builder;

/** Invoices issued in the dashboard's period, with the same category and status filters, so the file matches the screen. */
final class InvoiceExport
{
    public function __construct(private DashboardFilters $filters) {}

    /** @return list<string> */
    public function header(): array
    {
        return [
            'Supplier', 'Invoice number', 'Kind', 'Issued', 'Due', 'Currency', 'Amount', 'Tax', 'Status', 'Category',
            'Approval', 'Approved by', 'Paid on', 'Payment method', 'Payment reference', 'Paid by', 'Link',
        ];
    }

    /** @return \Generator<list<mixed>> */
    public function rows(): \Generator
    {
        foreach ($this->query()->lazyById(500, 'invoices.id', 'id') as $invoice) {
            yield [
                $invoice->supplier_name,
                $invoice->invoice_number,
                $invoice->kind?->label(),
                $invoice->issue_date,
                $invoice->due_date,
                $invoice->currency,
                Csv::amount($invoice->total_cents),
                Csv::amount($invoice->tax_cents),
                $invoice->status?->label(),
                $invoice->document?->category?->name ?? 'Uncategorised',
                $invoice->approval_status?->label(),
                $invoice->approver?->name,
                $invoice->paid_at?->setTimezone(config('documind.display_timezone')),
                $invoice->payment_method?->label(),
                $invoice->payment_reference,
                $invoice->payer?->name,
                route('invoices.show', $invoice),
            ];
        }
    }

    /** @return Builder<Invoice> */
    private function query(): Builder
    {
        $category = $this->filters->category;

        return Invoice::query()
            ->with(['document.category:id,name', 'approver:id,name', 'payer:id,name'])
            ->whereBetween('issue_date', [$this->filters->from->toDateString(), $this->filters->to->toDateString()])
            ->when($this->filters->status, fn (Builder $query, InvoiceStatus $status) => $query->where('status', $status->value))
            ->when($category === 'none', fn (Builder $query) => $query->whereDoesntHave('document', fn (Builder $document) => $document->whereNotNull('category_id')))
            ->when($category !== null && $category !== 'none', fn (Builder $query) => $query->whereHas('document', fn (Builder $document) => $document->where('category_id', (int) $category)));
    }
}

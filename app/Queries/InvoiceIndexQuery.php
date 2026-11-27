<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\InvoiceKind;
use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use Illuminate\Database\Eloquent\Builder;

final class InvoiceIndexQuery
{
    public const array SORTABLE = ['due_date', 'issue_date', 'total_cents', 'supplier_name'];

    public const array SHOW = ['awaiting', 'overdue', 'week', 'month'];

    /**
     * @param  array<string, mixed>  $input  untrusted values from the URL
     * @return Builder<Invoice>
     */
    public function build(array $input): Builder
    {
        $search = mb_substr(trim((string) ($input['search'] ?? '')), 0, 100);
        $status = InvoiceStatus::tryFrom((string) ($input['status'] ?? ''));
        $kind = InvoiceKind::tryFrom((string) ($input['kind'] ?? ''));
        $show = in_array($input['show'] ?? null, self::SHOW, true) ? $input['show'] : null;
        $sort = in_array($input['sort'] ?? null, self::SORTABLE, true) ? $input['sort'] : 'due_date';
        $direction = ($input['direction'] ?? 'asc') === 'desc' ? 'desc' : 'asc';

        $today = now(config('documind.display_timezone'));
        $within = fn (int $days): array => [$today->toDateString(), $today->copy()->addDays($days)->toDateString()];

        return Invoice::query()
            ->when($search !== '', function (Builder $query) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn (Builder $query) => $query
                    ->where('supplier_name', 'ilike', $like)
                    ->orWhere('invoice_number', 'ilike', $like));
            })
            ->when($status, fn (Builder $query, InvoiceStatus $status) => $query->where('status', $status->value))
            ->when($kind, fn (Builder $query, InvoiceKind $kind) => $query->where('kind', $kind->value))
            ->when($show === 'awaiting', fn (Builder $query) => $query->awaitingApproval())
            ->when($show === 'overdue', fn (Builder $query) => $query->overdue($today))
            ->when($show === 'week', fn (Builder $query) => $query->outstanding()->whereBetween('due_date', $within(7)))
            ->when($show === 'month', fn (Builder $query) => $query->outstanding()->whereBetween('due_date', $within(30)))
            // Receipts have no due date: keep empty values last whichever way you sort.
            ->orderByRaw("invoices.{$sort} {$direction} nulls last")
            ->orderBy('invoices.id', $direction);
    }
}

<?php

declare(strict_types=1);

namespace App\Actions\Invoices;

use App\Enums\InvoiceKind;
use App\Enums\InvoiceStatus;
use App\Models\AuditLog;
use App\Models\Business;
use App\Models\Invoice;
use App\Models\Scopes\BusinessScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class SyncOverdueInvoices
{
    /** @return array{overdue: int, restored: int} */
    public function handle(Business $business): array
    {
        // "Today" where the business is, not on the server.
        $today = now($business->timezone ?: config('documind.display_timezone'))->toDateString();

        $invoices = fn (): Builder => Invoice::withoutGlobalScope(BusinessScope::class)
            ->where('business_id', $business->getKey())
            ->where('kind', InvoiceKind::Invoice->value);

        $overdue = $invoices()
            ->whereIn('status', [InvoiceStatus::Pending->value, InvoiceStatus::Approved->value])
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', $today)
            ->update(['status' => InvoiceStatus::Overdue->value]);

        // e.g. a due date corrected to a later date: back to where it was before.
        $restored = $invoices()
            ->where('status', InvoiceStatus::Overdue->value)
            ->where(fn (Builder $query) => $query->whereNull('due_date')->orWhereDate('due_date', '>=', $today))
            ->update(['status' => DB::raw("case when approved_at is null then 'pending' else 'approved' end")]);

        if ($overdue + $restored > 0) {
            AuditLog::record('invoices.overdue_synced', $business, ['overdue' => $overdue, 'restored' => $restored]);
        }

        return ['overdue' => $overdue, 'restored' => $restored];
    }
}

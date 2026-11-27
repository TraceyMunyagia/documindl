<?php

declare(strict_types=1);

namespace App\Actions\Invoices;

use App\Enums\InvoiceStatus;
use App\Exceptions\InvoiceActionException;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class ApproveInvoice
{
    public function handle(Invoice $invoice, User $approver): Invoice
    {
        return DB::transaction(function () use ($invoice, $approver): Invoice {
            $locked = Invoice::query()->whereKey($invoice->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->canBeApproved()) {
                throw InvoiceActionException::cannotApprove();
            }

            $locked->forceFill([
                'approved_by' => $approver->getKey(),
                'approved_at' => now(),
                // An overdue invoice stays overdue; approved_at records that it was approved.
                'status' => $locked->status === InvoiceStatus::Pending ? InvoiceStatus::Approved : $locked->status,
            ])->save();

            AuditLog::record('invoice.approved', $locked);

            return $locked;
        });
    }
}

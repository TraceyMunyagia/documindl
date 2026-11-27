<?php

declare(strict_types=1);

namespace App\Actions\Invoices;

use App\Enums\InvoiceStatus;
use App\Exceptions\InvoiceActionException;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** For payments recorded by mistake. Owner-only (see InvoicePolicy::undoPayment). */
final class UndoPayment
{
    public function handle(Invoice $invoice, User $user): Invoice
    {
        return DB::transaction(function () use ($invoice): Invoice {
            $locked = Invoice::query()->whereKey($invoice->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->canUndoPayment()) {
                throw InvoiceActionException::cannotUndoPayment();
            }

            $before = [
                'paid_on' => $locked->paid_at?->toDateString(),
                'method' => $locked->payment_method?->value,
                'reference' => $locked->payment_reference,
            ];

            $days = $locked->daysUntilDue();

            $locked->forceFill([
                'status' => match (true) {
                    $days !== null && $days < 0 => InvoiceStatus::Overdue,
                    $locked->isApproved() => InvoiceStatus::Approved,
                    default => InvoiceStatus::Pending,
                },
                'paid_at' => null,
                'paid_by' => null,
                'payment_method' => null,
                'payment_reference' => null,
            ])->save();

            AuditLog::record('invoice.payment_undone', $locked, $before);

            return $locked;
        });
    }
}

<?php

declare(strict_types=1);

namespace App\Actions\Invoices;

use App\Enums\ApprovalDecision;
use App\Enums\ApprovalStatus;
use App\Enums\InvoiceStatus;
use App\Enums\TaskKind;
use App\Exceptions\InvoiceActionException;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\InvoiceApproval;
use App\Models\User;
use App\Tasks\ApproverPicker;
use App\Tasks\InvoiceTasks;
use Illuminate\Support\Facades\DB;

final class ApproveInvoice
{
    public function __construct(
        private ApproverPicker $approvers,
        private InvoiceTasks $tasks,
    ) {}

    public function handle(Invoice $invoice, User $approver, ?string $comment = null): Invoice
    {
        $comment = trim((string) $comment) ?: null;

        return DB::transaction(function () use ($invoice, $approver, $comment): Invoice {
            $locked = Invoice::query()->whereKey($invoice->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->canBeApproved()) {
                throw InvoiceActionException::cannotApprove();
            }

            if (! $this->approvers->mayDecide($approver, $locked)) {
                throw ($approver->roleIn($locked->business_id)?->canManage() ?? false)
                    ? InvoiceActionException::ownSubmission()
                    : InvoiceActionException::notAnApprover();
            }

            $locked->forceFill([
                'approved_by' => $approver->getKey(),
                'approved_at' => now(),
                'approval_status' => ApprovalStatus::Approved,
                // An overdue invoice stays overdue; approved_at records the approval.
                'status' => $locked->status === InvoiceStatus::Pending ? InvoiceStatus::Approved : $locked->status,
            ])->save();

            InvoiceApproval::recordDecision($locked, $approver, ApprovalDecision::Approved, $comment);

            $this->tasks->close($locked, $approver, TaskKind::Approve);
            $this->tasks->requestPayment($locked, $approver);

            AuditLog::record('invoice.approved', $locked, array_filter(['comment' => $comment]));

            return $locked;
        });
    }
}

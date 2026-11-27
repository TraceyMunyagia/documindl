<?php

declare(strict_types=1);

namespace App\Actions\Invoices;

use App\Enums\ApprovalDecision;
use App\Enums\ApprovalStatus;
use App\Enums\TaskKind;
use App\Exceptions\InvoiceActionException;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\InvoiceApproval;
use App\Models\User;
use App\Tasks\ApproverPicker;
use App\Tasks\InvoiceTasks;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Sends an invoice back to whoever submitted it, with the reason. */
final class RejectInvoice
{
    public function __construct(
        private ApproverPicker $approvers,
        private InvoiceTasks $tasks,
    ) {}

    public function handle(Invoice $invoice, User $decider, string $reason): Invoice
    {
        $reason = trim($reason);

        if (mb_strlen($reason) < 5) {
            throw new InvalidArgumentException('A reason is required when sending an invoice back.');
        }

        return DB::transaction(function () use ($invoice, $decider, $reason): Invoice {
            $locked = Invoice::query()->whereKey($invoice->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->canBeRejected()) {
                throw InvoiceActionException::cannotReject();
            }

            if (! $this->approvers->mayDecide($decider, $locked)) {
                throw ($decider->roleIn($locked->business_id)?->canManage() ?? false)
                    ? InvoiceActionException::ownSubmission()
                    : InvoiceActionException::notAnApprover();
            }

            $locked->forceFill(['approval_status' => ApprovalStatus::Rejected])->save();

            InvoiceApproval::recordDecision($locked, $decider, ApprovalDecision::Rejected, $reason);

            $submitter = User::query()->find($locked->submitted_by) ?? $decider;

            $this->tasks->close($locked, $decider, TaskKind::Approve);
            $this->tasks->requestResubmission($locked, $submitter, $decider, $reason);

            AuditLog::record('invoice.rejected', $locked, ['reason' => $reason]);

            return $locked;
        });
    }
}

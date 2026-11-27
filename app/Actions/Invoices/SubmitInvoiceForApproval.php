<?php

declare(strict_types=1);

namespace App\Actions\Invoices;

use App\Enums\ApprovalStatus;
use App\Enums\TaskKind;
use App\Exceptions\InvoiceActionException;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\InvoiceApproval;
use App\Models\User;
use App\Tasks\InvoiceTasks;
use Illuminate\Support\Facades\DB;

/** Sends an invoice for approval, or back for approval after it was sent back. */
final class SubmitInvoiceForApproval
{
    public function __construct(private InvoiceTasks $tasks) {}

    public function handle(Invoice $invoice, User $submitter, ?string $note = null): InvoiceApproval
    {
        $note = trim((string) $note) ?: null;

        return DB::transaction(function () use ($invoice, $submitter, $note): InvoiceApproval {
            $locked = Invoice::query()->whereKey($invoice->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->canBeSubmitted()) {
                throw InvoiceActionException::cannotSubmit();
            }

            $resubmission = $locked->approval_status === ApprovalStatus::Rejected;

            $locked->forceFill([
                'approval_status' => ApprovalStatus::Submitted,
                'submitted_by' => $submitter->getKey(),
                'submitted_at' => now(),
            ])->save();

            $approval = InvoiceApproval::create([
                'business_id' => $locked->business_id,
                'invoice_id' => $locked->getKey(),
                'submitted_by' => $submitter->getKey(),
                'submitted_at' => now(),
                'note' => $note,
            ]);

            $this->tasks->close($locked, $submitter, TaskKind::Resubmit);
            $this->tasks->requestApproval($locked, $submitter);

            AuditLog::record($resubmission ? 'invoice.resubmitted' : 'invoice.submitted', $locked, array_filter(['note' => $note]));

            return $approval;
        });
    }
}

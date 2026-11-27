<?php

declare(strict_types=1);

namespace App\Tasks;

use App\Enums\TaskKind;
use App\Enums\TaskStatus;
use App\Models\Invoice;
use App\Models\Scopes\BusinessScope;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Str;

/** Opens and closes the tasks that move an invoice through approval and payment. */
final class InvoiceTasks
{
    public function __construct(private ApproverPicker $approvers) {}

    public function requestApproval(Invoice $invoice, User $submitter): Task
    {
        return $this->create(
            $invoice,
            TaskKind::Approve,
            assignee: $this->approvers->pick($invoice->business, $submitter),
            creator: $submitter,
            title: "Approve {$invoice->supplier_name} {$invoice->invoice_number}",
            description: 'Check the invoice against its document, then approve it for payment or send it back with a comment.',
            due: $this->approvalDue($invoice),
        );
    }

    public function requestPayment(Invoice $invoice, User $assignee): Task
    {
        return $this->create(
            $invoice,
            TaskKind::Pay,
            assignee: $assignee,
            creator: $assignee,
            title: "Pay {$invoice->supplier_name} {$invoice->invoice_number} ({$invoice->total->format()})",
            description: 'Make the payment, then record it on the invoice page with the M-Pesa code or bank reference.',
            due: $this->paymentDue($invoice),
        );
    }

    public function requestResubmission(Invoice $invoice, User $submitter, User $rejectedBy, string $reason): Task
    {
        return $this->create(
            $invoice,
            TaskKind::Resubmit,
            assignee: $submitter,
            creator: $rejectedBy,
            title: "Fix and resubmit {$invoice->supplier_name} {$invoice->invoice_number}",
            description: "{$rejectedBy->name} sent it back: {$reason}",
            due: now(config('documind.display_timezone'))->addDays(2)->toDateString(),
        );
    }

    /** Closes this invoice's open tasks of the given kinds. */
    public function close(Invoice $invoice, ?User $by, TaskKind ...$kinds): int
    {
        return Task::withoutGlobalScope(BusinessScope::class)
            ->where('business_id', $invoice->business_id)
            ->where('taskable_type', $invoice->getMorphClass())
            ->where('taskable_id', $invoice->getKey())
            ->whereIn('kind', array_map(fn (TaskKind $kind): string => $kind->value, $kinds))
            ->where('status', '!=', TaskStatus::Done->value)
            ->update([
                'status' => TaskStatus::Done->value,
                'completed_at' => now(),
                'completed_by' => $by?->getKey(),
            ]);
    }

    private function create(
        Invoice $invoice,
        TaskKind $kind,
        User $assignee,
        ?User $creator,
        string $title,
        string $description,
        string $due,
    ): Task {
        return Task::create([
            'business_id' => $invoice->business_id,
            'created_by' => $creator?->getKey(),
            'assigned_to' => $assignee->getKey(),
            'taskable_type' => $invoice->getMorphClass(),
            'taskable_id' => $invoice->getKey(),
            'kind' => $kind,
            'title' => Str::limit($title, 250, ''),
            'description' => $description,
            'status' => TaskStatus::Open,
            'due_date' => $due,
        ]);
    }

    /** Within 3 days, sooner if the invoice itself is due sooner, never in the past. */
    private function approvalDue(Invoice $invoice): string
    {
        $today = $this->today();
        $inThreeDays = now(config('documind.display_timezone'))->addDays(3)->toDateString();
        $due = $invoice->due_date?->toDateString();

        return max($due !== null && $due < $inThreeDays ? $due : $inThreeDays, $today);
    }

    /** The invoice's due date, or today if it has none or it has passed. */
    private function paymentDue(Invoice $invoice): string
    {
        $due = $invoice->due_date?->toDateString();

        return $due !== null && $due > $this->today() ? $due : $this->today();
    }

    private function today(): string
    {
        return now(config('documind.display_timezone'))->toDateString();
    }
}

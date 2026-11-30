<?php

namespace App\Notifications;

use App\Enums\ApprovalStatus;
use App\Models\Business;
use App\Models\Invoice;
use Illuminate\Support\Str;

class InvoiceReminderNotification extends DocuMindNotification
{
    /** @param int $days days until due: positive = due soon, 0 = today, negative = overdue */
    public static function for(Invoice $invoice, Business $business, int $days): self
    {
        $title = match (true) {
            $days > 1 => "Invoice due in {$days} days",
            $days === 1 => 'Invoice due tomorrow',
            $days === 0 => 'Invoice due today',
            default => 'Invoice overdue by '.abs($days).' '.Str::plural('day', abs($days)),
        };

        $next = match (true) {
            $invoice->approval_status === ApprovalStatus::Rejected => 'It was sent back and still needs fixing.',
            ! $invoice->isApproved() => "It hasn't been approved yet.",
            default => "It's approved and ready to pay.",
        };

        $due = $invoice->due_date->format('j M Y');

        return new self([
            'kind' => 'invoice.reminder',
            'business_id' => $business->getKey(),
            'business_name' => $business->name,
            'title' => $title,
            'body' => "{$invoice->supplier_name} {$invoice->invoice_number} ({$invoice->total->format()}) "
                .($days < 0 ? "was due on {$due}." : "is due on {$due}.")." {$next}",
            'url' => route('invoices.show', $invoice, false),
            'action' => 'Open the invoice',
        ]);
    }

    protected function category(): string
    {
        return 'reminders';
    }
}

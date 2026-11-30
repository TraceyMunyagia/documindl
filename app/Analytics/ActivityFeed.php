<?php

declare(strict_types=1);

namespace App\Analytics;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Contract;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Task;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

final class ActivityFeed
{
    /** What someone did; ":subject" becomes what they did it to. Anything not listed isn't shown. */
    private const array PHRASES = [
        'document.uploaded' => 'uploaded :subject',
        'document.verified' => 'checked and saved :subject',
        'document.marked_duplicate' => 'marked :subject as a duplicate',
        'document.deleted' => 'deleted :subject',
        'document.restored' => 'restored :subject',
        'document.processing_failed' => 'could not read :subject',
        'invoice.submitted' => 'sent :subject for approval',
        'invoice.resubmitted' => 'resubmitted :subject',
        'invoice.approved' => 'approved :subject',
        'invoice.rejected' => 'sent back :subject',
        'invoice.paid' => 'recorded a payment for :subject',
        'invoice.payment_undone' => 'removed the payment for :subject',
        'task.created' => 'created the task :subject',
        'category.created' => 'created the category :subject',
        'contract.created' => 'recorded the contract :subject',
        'contract.updated' => 'updated the contract :subject',
        'contract.cancelled' => 'cancelled the contract :subject',
        'member.joined' => 'joined the business',
    ];

    /** @return Collection<int, array{who: string, text: string, at: CarbonInterface, url: string|null}> */
    public function recent(int $limit = 10): Collection
    {
        return AuditLog::query()
            ->whereIn('action', array_keys(self::PHRASES))
            ->with(['user', 'auditable'])
            ->latest('created_at')
            ->latest('id')
            ->limit($limit)
            ->get()
            ->map(fn (AuditLog $log): array => $this->describe($log));
    }

    /** @return array{who: string, text: string, at: CarbonInterface, url: string|null} */
    private function describe(AuditLog $log): array
    {
        $subject = $log->auditable; // null if it was deleted since

        $name = match (true) {
            $subject instanceof Invoice => "{$subject->supplier_name} {$subject->invoice_number}",
            $subject instanceof Document => $subject->original_name,
            $subject instanceof Task => "“{$subject->title}”",
            $subject instanceof Category => $subject->name,
            $subject instanceof Contract => "{$subject->title} with {$subject->counterparty}",
            default => (string) ($log->changes['name'] ?? 'an item'),
        };

        return [
            'who' => $log->user?->name ?? 'DocuMind',
            'text' => str_replace(':subject', $name, self::PHRASES[$log->action]),
            'at' => $log->created_at,
            'url' => match (true) {
                $subject instanceof Invoice => route('invoices.show', $subject, false),
                $subject instanceof Document => route('documents.show', $subject, false),
                $subject instanceof Task => route('tasks.index', [], false),
                $subject instanceof Contract => route('contracts.show', $subject, false),
                default => null,
            },
        ];
    }
}

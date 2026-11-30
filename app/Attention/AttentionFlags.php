<?php

declare(strict_types=1);

namespace App\Attention;

use App\Enums\ApprovalStatus;
use App\Enums\DocumentStatus;
use App\Models\Business;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Scopes\BusinessScope;
use App\Models\Task;

final class AttentionFlags
{
    /** @return list<Flag> only the flags with something to look at, most urgent first */
    public function for(Business $business): array
    {
        $id = $business->getKey();
        $today = now($business->timezone ?: config('documind.display_timezone'));

        $invoices = fn () => Invoice::withoutGlobalScope(BusinessScope::class)->where('business_id', $id);
        $documents = fn () => Document::withoutGlobalScope(BusinessScope::class)->where('business_id', $id);
        $tasks = fn () => Task::withoutGlobalScope(BusinessScope::class)->where('business_id', $id);

        $flags = [
            new Flag(
                'overdue_invoices',
                'Overdue invoices',
                $invoices()->overdue($today)->count(),
                'danger',
                route('invoices.index', ['show' => 'overdue'], false),
                'Past their due date and still unpaid',
            ),
            new Flag(
                'failed_documents',
                'Documents that failed to process',
                $documents()->where('status', DocumentStatus::Failed->value)->count(),
                'danger',
                route('documents.index', ['status' => DocumentStatus::Failed->value], false),
                'Open each one to see why, then try again',
            ),
            new Flag(
                'stuck_processing',
                'Documents stuck waiting to be read',
                $documents()
                    ->whereIn('status', [DocumentStatus::Pending->value, DocumentStatus::Processing->value])
                    ->where('updated_at', '<', now()->subMinutes(15))
                    ->count(),
                'danger',
                route('documents.index', [], false),
                'The background worker may have stopped',
            ),
            new Flag(
                'waiting_approval',
                'Waiting for approval for over 3 days',
                $invoices()
                    ->where('approval_status', ApprovalStatus::Submitted->value)
                    ->where('submitted_at', '<', now()->subDays(3))
                    ->count(),
                'warning',
                route('invoices.index', ['show' => 'awaiting'], false),
                'The approver has a task for each one',
            ),
            new Flag(
                'stuck_review',
                'In the Review queue for over 2 days',
                $documents()
                    ->where('status', DocumentStatus::ReviewRequired->value)
                    ->where('updated_at', '<', now()->subDays(2))
                    ->count(),
                'warning',
                route('review.index', [], false),
                'Check the extracted details and save them',
            ),
            new Flag(
                'overdue_tasks',
                'Overdue tasks',
                $tasks()->open()->whereNotNull('due_date')->whereDate('due_date', '<', $today->toDateString())->count(),
                'warning',
                route('tasks.index', ['view' => 'team'], false),
                'Past their due date and still open',
            ),
            new Flag(
                'uncategorised',
                'Documents without a category',
                $documents()->where('status', DocumentStatus::Completed->value)->whereNull('category_id')->count(),
                'info',
                route('documents.index', ['status' => DocumentStatus::Completed->value, 'category' => 'none'], false),
                'Categories make spending reports useful',
            ),
        ];

        return array_values(array_filter($flags, fn (Flag $flag): bool => $flag->count > 0));
    }
}

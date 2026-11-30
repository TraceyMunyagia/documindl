<?php

declare(strict_types=1);

namespace App\Insights;

use App\Enums\InsightIntent;
use Carbon\CarbonImmutable;

/** Ready-made questions. They're already mapped to an intent, so they never need the AI. */
final class Suggestions
{
    /** @return array<string, array{label: string, intent: string, from?: string, days?: int}> */
    public static function all(CarbonImmutable $today): array
    {
        $startOfYear = $today->startOfYear()->toDateString();

        return [
            'spend_month' => ['label' => 'How much did we spend this month?', 'intent' => InsightIntent::SpendingTotal->value],
            'categories' => ['label' => 'What did we spend on each category this month?', 'intent' => InsightIntent::SpendingByCategory->value],
            'suppliers_year' => ['label' => 'Who were our top suppliers this year?', 'intent' => InsightIntent::TopSuppliers->value, 'from' => $startOfYear],
            'trend_year' => ['label' => 'How has our spending changed this year?', 'intent' => InsightIntent::SpendingTrend->value, 'from' => $startOfYear],
            'owed' => ['label' => 'How much do we owe right now?', 'intent' => InsightIntent::OutstandingTotal->value],
            'overdue' => ['label' => 'Which invoices are overdue?', 'intent' => InsightIntent::OverdueInvoices->value],
            'due_week' => ['label' => "What's due in the next 7 days?", 'intent' => InsightIntent::UpcomingInvoices->value, 'days' => 7],
            'awaiting' => ['label' => "What's waiting for approval?", 'intent' => InsightIntent::AwaitingApproval->value],
        ];
    }
}

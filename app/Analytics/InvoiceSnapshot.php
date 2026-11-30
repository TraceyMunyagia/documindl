<?php

declare(strict_types=1);

namespace App\Analytics;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

final class InvoiceSnapshot
{
    /**
     * The "right now" invoice figures. The dashboard and the Invoices page both use these,
     * so their numbers can never disagree.
     *
     * @return array{outstanding: Builder, overdue: Builder, due_week: Builder, paid_month: Builder}
     */
    public static function queries(CarbonInterface $today): array
    {
        $today = CarbonImmutable::instance($today);

        return [
            'outstanding' => Invoice::query()->outstanding(),
            'overdue' => Invoice::query()->overdue($today),
            'due_week' => Invoice::query()
                ->outstanding()
                ->whereBetween('due_date', [$today->toDateString(), $today->addDays(7)->toDateString()]),
            'paid_month' => Invoice::query()
                ->where('status', InvoiceStatus::Paid->value)
                ->where('paid_at', '>=', $today->startOfMonth()->utc()),
        ];
    }
}

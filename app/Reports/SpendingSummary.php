<?php

declare(strict_types=1);

namespace App\Reports;

use App\Analytics\DashboardFilters;
use App\Analytics\InvoiceSnapshot;
use App\Analytics\MoneyTotals;
use App\Analytics\SpendingReport;
use App\Models\Business;
use App\Models\Category;
use App\Models\Contract;
use App\ValueObjects\Money;
use Carbon\CarbonImmutable;

/** Everything in the spending summary, from the Week 13 classes, so it matches the dashboard. */
final class SpendingSummary
{
    public function __construct(
        private DashboardFilters $filters,
        private Business $business,
    ) {}

    /** @return array<string, mixed> */
    public function data(CarbonImmutable $today): array
    {
        $currency = $this->business->currency;
        $report = new SpendingReport($this->filters, $currency);
        $snapshot = InvoiceSnapshot::queries($today);
        $average = $report->averageCents();
        $change = $report->changePercent();
        $others = $report->otherCurrencyTotals();

        return [
            'business' => $this->business,
            'currency' => $currency,
            'period' => $this->filters->label(),
            'filterLine' => $this->filterLine(),
            'generated' => now(config('documind.display_timezone'))->format('j M Y, H:i'),
            'cards' => [
                ['label' => 'Spending', 'value' => MoneyTotals::format($report->spendTotals(), $currency)],
                ['label' => 'Invoices and receipts', 'value' => (string) $report->invoiceCount()],
                ['label' => 'Average invoice', 'value' => $average === null ? '—' : (new Money($average, $currency))->format()],
                ['label' => 'On the previous period', 'value' => $change === null ? '—' : ($change > 0 ? '+' : '')."{$change}%"],
            ],
            'byCategory' => $report->byCategory(),
            'suppliers' => $report->topSuppliers(10),
            'bucket' => $this->filters->bucket(),
            'trend' => array_values(array_filter($report->trend(), fn (array $point): bool => $point['cents'] > 0)),
            'otherCurrencies' => $others->isEmpty() ? null : MoneyTotals::format($others, $currency),
            'owed' => MoneyTotals::format(MoneyTotals::rows($snapshot['outstanding']), $currency),
            'overdue' => MoneyTotals::format(MoneyTotals::rows($snapshot['overdue']), $currency),
            'contracts' => Contract::query()
                ->endingWithin($today)
                ->orderBy('end_date')
                ->limit(10)
                ->get(['id', 'title', 'counterparty', 'end_date', 'auto_renews', 'notice_days', 'cancelled_at']),
        ];
    }

    private function filterLine(): string
    {
        $parts = [];
        $category = $this->filters->category;

        if ($category === 'none') {
            $parts[] = 'Category: Uncategorised';
        } elseif ($category !== null) {
            $parts[] = 'Category: '.(Category::query()->find((int) $category)?->name ?? 'unknown');
        }

        if ($this->filters->status !== null) {
            $parts[] = 'Status: '.$this->filters->status->label();
        }

        return $parts === [] ? 'All categories and statuses' : implode(' · ', $parts);
    }
}

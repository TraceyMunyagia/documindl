<?php

declare(strict_types=1);

namespace App\Insights;

use App\Analytics\DashboardFilters;
use App\Analytics\InvoiceSnapshot;
use App\Analytics\MoneyTotals;
use App\Analytics\SpendingReport;
use App\Enums\InsightIntent;
use App\Models\Business;
use App\Models\Invoice;
use App\ValueObjects\Money;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Answers a checked Interpretation from the database, using the same classes as the dashboard
 * and the Invoices page, so the numbers always agree. No AI is involved here.
 */
final class InsightAnswerer
{
    private const int LIST_LIMIT = 10;

    private string $currency = 'KES';

    public function answer(Interpretation $question, Business $business, CarbonImmutable $today): Answer
    {
        $this->currency = $business->currency;
        $today = $today->startOfDay();

        return match ($question->intent) {
            InsightIntent::SpendingTotal => $this->spendingTotal($question, $today),
            InsightIntent::SpendingByCategory => $this->byCategory($question, $today),
            InsightIntent::TopSuppliers => $this->topSuppliers($question, $today),
            InsightIntent::SpendingTrend => $this->trend($question, $today),
            InsightIntent::SupplierSpending => $this->supplier($question, $today),
            InsightIntent::OverdueInvoices => $this->overdue($today),
            InsightIntent::UpcomingInvoices => $this->upcoming($question, $today),
            InsightIntent::AwaitingApproval => $this->awaiting(),
            InsightIntent::OutstandingTotal => $this->outstanding($today),
            InsightIntent::Unsupported => Answer::unsupported($question->reason),
        };
    }

    // ---- Spending in a period ----

    private function spendingTotal(Interpretation $q, CarbonImmutable $today): Answer
    {
        $filters = $this->filters($q, $today);
        $report = new SpendingReport($filters, $this->currency);
        $count = $report->invoiceCount();

        if ($count === 0) {
            return $this->nothingSpent($q, $filters);
        }

        $totals = $report->spendTotals();
        $several = $totals->count() > 1;

        return new Answer(
            sentence: sprintf(
                'You spent %s%s in %s, across %s.',
                MoneyTotals::format($totals, $this->currency),
                $this->scope($q),
                $filters->label(),
                $count === 1 ? '1 invoice or receipt' : "{$count} invoices and receipts",
            ),
            columns: $several ? ['Currency', 'Total'] : [],
            rows: $several
                ? $totals->map(fn (int $cents, string $currency): array => ['cells' => [$currency, $this->money($cents, $currency)], 'url' => null])->values()->all()
                : [],
            link: $this->dashboardLink($q, $filters),
            notes: $this->notes($q, $this->changeNote($report, $filters)),
        );
    }

    private function byCategory(Interpretation $q, CarbonImmutable $today): Answer
    {
        $filters = $this->filters($q, $today);
        $report = new SpendingReport($filters, $this->currency);
        $rows = $report->byCategory();

        if ($rows === []) {
            return $this->nothingSpent($q, $filters);
        }

        $total = array_sum(array_column($rows, 'cents'));
        $share = fn (int $cents): int => $total > 0 ? (int) round($cents / $total * 100) : 0;

        return new Answer(
            sentence: sprintf(
                '%s was the biggest category in %s: %s of %s (%d%%).',
                $rows[0]['name'], $filters->label(), $this->money($rows[0]['cents']), $this->money($total), $share($rows[0]['cents']),
            ),
            columns: ['Category', 'Amount', 'Share'],
            rows: array_map(fn (array $row): array => [
                'cells' => [$row['name'], $this->money($row['cents']), $share($row['cents']).'%'],
                'url' => null,
            ], $rows),
            link: $this->dashboardLink($q, $filters),
            notes: $this->notes($q, $this->otherCurrencyNote($report)),
        );
    }

    private function topSuppliers(Interpretation $q, CarbonImmutable $today): Answer
    {
        $filters = $this->filters($q, $today);
        $report = new SpendingReport($filters, $this->currency);
        $rows = $report->topSuppliers($q->limit);

        if ($rows === []) {
            return $this->nothingSpent($q, $filters);
        }

        return new Answer(
            sentence: sprintf(
                '%s was your biggest supplier in %s: %s across %s.',
                $rows[0]['name'], $filters->label(), $this->money($rows[0]['cents']), $rows[0]['meta'],
            ),
            columns: ['Supplier', 'Invoices', 'Amount'],
            rows: array_map(fn (array $row): array => [
                'cells' => [$row['name'], $row['meta'], $this->money($row['cents'])],
                'url' => null,
            ], $rows),
            link: $this->dashboardLink($q, $filters),
            notes: $this->notes($q, $this->otherCurrencyNote($report)),
        );
    }

    private function trend(Interpretation $q, CarbonImmutable $today): Answer
    {
        $filters = $this->filters($q, $today);
        $report = new SpendingReport($filters, $this->currency);
        $points = $report->trend();

        if (array_sum(array_column($points, 'cents')) === 0) {
            return $this->nothingSpent($q, $filters);
        }

        $bucket = $filters->bucket();
        $highest = collect($points)->sortByDesc('cents')->first();
        $spent = array_values(array_filter($points, fn (array $point): bool => $point['cents'] > 0));

        return new Answer(
            sentence: sprintf(
                'Spending by %s for %s. The highest %s was %s, at %s.',
                $bucket, $filters->label(), $bucket, $highest['label'], $this->money($highest['cents']),
            ),
            columns: [ucfirst($bucket), 'Amount'],
            rows: array_map(fn (array $point): array => ['cells' => [$point['label'], $this->money($point['cents'])], 'url' => null], $spent),
            chart: $points,
            chartCaption: "Spending by {$bucket}, {$filters->label()}",
            currency: $this->currency,
            link: $this->dashboardLink($q, $filters),
            notes: $this->notes($q, $this->changeNote($report, $filters), $this->otherCurrencyNote($report)),
        );
    }

    private function supplier(Interpretation $q, CarbonImmutable $today): Answer
    {
        if ($q->supplier === null) {
            return Answer::unsupported('Which supplier? Try “How much did we spend with Savannah Office Supplies this year?”');
        }

        $filters = $this->filters($q, $today);
        $pattern = '%'.addcslashes($q->supplier, '%_\\').'%';

        $query = fn (): Builder => Invoice::query()
            ->where('supplier_name', 'ilike', $pattern)
            ->whereBetween('issue_date', [$filters->from->toDateString(), $filters->to->toDateString()])
            ->when($q->status, fn (Builder $query, $status) => $query->where('status', $status->value));

        $count = $query()->count();

        if ($count === 0) {
            return new Answer("I couldn't find any invoices from suppliers matching “{$q->supplier}” in {$filters->label()}.", notes: $q->notes);
        }

        return new Answer(
            sentence: sprintf(
                'You spent %s with suppliers matching “%s” in %s, across %s.',
                MoneyTotals::format(MoneyTotals::rows($query()), $this->currency),
                $q->supplier,
                $filters->label(),
                $count === 1 ? '1 invoice' : "{$count} invoices",
            ),
            columns: $this->invoiceColumns('Issued'),
            rows: $this->invoiceRows(
                $query()->orderByDesc('issue_date')->orderByDesc('id')->limit(self::LIST_LIMIT)->get(),
                fn (Invoice $invoice): string => $invoice->issue_date?->format('j M Y') ?? '—',
            ),
            notes: $this->notes($q, $count > self::LIST_LIMIT ? 'Showing the latest '.self::LIST_LIMIT." of {$count}." : null),
        );
    }

    // ---- Right now ----

    private function overdue(CarbonImmutable $today): Answer
    {
        return $this->invoiceList(
            query: fn (): Builder => Invoice::query()->overdue($today),
            empty: 'No invoices are overdue right now.',
            summary: ':count overdue, totalling :total.',
            dateHeading: 'Due',
            date: function (Invoice $invoice) use ($today): string {
                $late = (int) abs(round($invoice->due_date->diffInDays($today)));

                return $invoice->due_date->format('j M Y')." ({$late} ".Str::plural('day', $late).' late)';
            },
            link: ['label' => 'See them on the Invoices page', 'url' => route('invoices.index', ['show' => 'overdue'], false)],
        );
    }

    private function upcoming(Interpretation $q, CarbonImmutable $today): Answer
    {
        $end = $today->addDays($q->days);

        return $this->invoiceList(
            query: fn (): Builder => Invoice::query()
                ->outstanding()
                ->whereBetween('due_date', [$today->toDateString(), $end->toDateString()]),
            empty: "Nothing is due in the next {$q->days} days.",
            summary: ":count due in the next {$q->days} days, totalling :total.",
            dateHeading: 'Due',
            date: function (Invoice $invoice) use ($today): string {
                $days = (int) round($today->diffInDays($invoice->due_date));

                return $invoice->due_date->format('j M Y').($days === 0 ? ' (today)' : " (in {$days} ".Str::plural('day', $days).')');
            },
            link: ['label' => 'See them on the Invoices page', 'url' => route('invoices.index', ['show' => $q->days <= 7 ? 'week' : 'month'], false)],
        );
    }

    private function awaiting(): Answer
    {
        return $this->invoiceList(
            query: fn (): Builder => Invoice::query()->awaitingApproval(),
            empty: 'Nothing is waiting for approval.',
            summary: ':count waiting for approval, totalling :total.',
            dateHeading: 'Due',
            date: fn (Invoice $invoice): string => $invoice->due_date?->format('j M Y') ?? '—',
            link: ['label' => 'Approve them on the Invoices page', 'url' => route('invoices.index', ['show' => 'awaiting'], false)],
        );
    }

    private function outstanding(CarbonImmutable $today): Answer
    {
        $queries = InvoiceSnapshot::queries($today);
        $count = $queries['outstanding']->count();

        if ($count === 0) {
            return new Answer("You don't owe anything right now. Every invoice is paid.");
        }

        $overdue = MoneyTotals::rows($queries['overdue']);

        return new Answer(
            sentence: sprintf(
                'You owe %s across %s.%s',
                MoneyTotals::format(MoneyTotals::rows($queries['outstanding']), $this->currency),
                $count === 1 ? '1 unpaid invoice' : "{$count} unpaid invoices",
                $overdue->isEmpty() ? ' None of it is overdue.' : ' '.MoneyTotals::format($overdue, $this->currency).' of that is overdue.',
            ),
            link: ['label' => 'See them on the Invoices page', 'url' => route('invoices.index', [], false)],
        );
    }

    // ---- Helpers ----

    /** @param Closure(): Builder $query */
    private function invoiceList(Closure $query, string $empty, string $summary, string $dateHeading, Closure $date, array $link): Answer
    {
        $count = $query()->count();

        if ($count === 0) {
            return new Answer($empty);
        }

        return new Answer(
            sentence: strtr($summary, [
                ':count' => $count === 1 ? '1 invoice is' : "{$count} invoices are",
                ':total' => MoneyTotals::format(MoneyTotals::rows($query()), $this->currency),
            ]),
            columns: $this->invoiceColumns($dateHeading),
            rows: $this->invoiceRows($query()->orderBy('due_date')->orderBy('id')->limit(self::LIST_LIMIT)->get(), $date),
            link: $link,
            notes: $count > self::LIST_LIMIT ? ['Showing the first '.self::LIST_LIMIT." of {$count}."] : [],
        );
    }

    /** @return list<string> */
    private function invoiceColumns(string $dateHeading): array
    {
        return ['Supplier', 'Number', $dateHeading, 'Status', 'Amount'];
    }

    /** @return list<array{cells: list<string>, url: string}> */
    private function invoiceRows(iterable $invoices, Closure $date): array
    {
        $rows = [];

        foreach ($invoices as $invoice) {
            $rows[] = [
                'cells' => [
                    $invoice->supplier_name,
                    $invoice->invoice_number ?? '—',
                    $date($invoice),
                    $invoice->status->label(),
                    $invoice->total->format(),
                ],
                'url' => route('invoices.show', $invoice, false),
            ];
        }

        return $rows;
    }

    private function filters(Interpretation $q, CarbonImmutable $today): DashboardFilters
    {
        return DashboardFilters::fromInput([
            'range' => 'custom',
            'from' => $q->from->toDateString(),
            'to' => $q->to->toDateString(),
            'category' => $q->category ?? '',
            'status' => $q->status?->value ?? '',
        ], $today);
    }

    /** @return array{label: string, url: string} */
    private function dashboardLink(Interpretation $q, DashboardFilters $filters): array
    {
        return [
            'label' => 'Open this period on the dashboard',
            'url' => route('dashboard', array_filter([
                'range' => 'custom',
                'from' => $filters->from->toDateString(),
                'to' => $filters->to->toDateString(),
                'category' => $q->category,
                'status' => $q->status?->value,
            ]), false),
        ];
    }

    private function nothingSpent(Interpretation $q, DashboardFilters $filters): Answer
    {
        return new Answer("There was no spending{$this->scope($q)} in {$filters->label()}.", link: $this->dashboardLink($q, $filters), notes: $q->notes);
    }

    /** " on Rent", " on Rent (paid only)" */
    private function scope(Interpretation $q): string
    {
        return ($q->categoryName !== null ? " on {$q->categoryName}" : '')
            .($q->status !== null ? ' ('.mb_strtolower($q->status->label()).' only)' : '');
    }

    private function changeNote(SpendingReport $report, DashboardFilters $filters): ?string
    {
        $change = $report->changePercent();

        return match (true) {
            $change === null => null,
            $change > 0 => "That's {$change}% more than the previous {$filters->days()} days.",
            $change < 0 => "That's ".abs($change)."% less than the previous {$filters->days()} days.",
            default => "That's the same as the previous {$filters->days()} days.",
        };
    }

    private function otherCurrencyNote(SpendingReport $report): ?string
    {
        $others = $report->otherCurrencyTotals();

        return $others->isEmpty() ? null : "Only {$this->currency} is shown. Also in this period: ".MoneyTotals::format($others, $this->currency).'.';
    }

    /** @return list<string> */
    private function notes(Interpretation $q, ?string ...$extra): array
    {
        return [...$q->notes, ...array_values(array_filter($extra))];
    }

    private function money(int $cents, ?string $currency = null): string
    {
        return (new Money($cents, $currency ?? $this->currency))->format();
    }
}

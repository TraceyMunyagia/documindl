<?php

declare(strict_types=1);

namespace App\Analytics;

use App\Enums\InvoiceStatus;
use App\Models\Document;
use App\Models\Invoice;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Spending in a period: verified invoices and receipts, counted by issue date.
 * Charts and breakdowns use the business's own currency; other currencies are reported separately.
 */
final class SpendingReport
{
    private ?Collection $totals = null;

    public function __construct(
        private DashboardFilters $filters,
        private string $currency,
    ) {}

    /** @return Collection<string, int> currency => cents */
    public function spendTotals(): Collection
    {
        return $this->totals ??= MoneyTotals::rows($this->periodInvoices());
    }

    /** @return Collection<string, int> */
    public function otherCurrencyTotals(): Collection
    {
        return $this->spendTotals()->except($this->currency);
    }

    public function invoiceCount(): int
    {
        return $this->periodInvoices()->count('invoices.id');
    }

    public function averageCents(): ?int
    {
        $average = $this->periodInvoices()
            ->where('invoices.currency', $this->currency)
            ->toBase()
            ->avg('invoices.total_cents');

        return $average === null ? null : (int) round((float) $average);
    }

    /** Spending against the same length of time just before, in percent; null when there's nothing to compare. */
    public function changePercent(): ?int
    {
        [$from, $to] = $this->filters->previous();

        $before = (int) (MoneyTotals::rows($this->periodInvoices($from, $to))[$this->currency] ?? 0);

        if ($before === 0) {
            return null;
        }

        $now = (int) ($this->spendTotals()[$this->currency] ?? 0);

        return (int) round(($now - $before) / $before * 100);
    }

    public function documentsProcessed(): int
    {
        $timezone = config('documind.display_timezone');
        $category = $this->filters->category;

        return Document::query()
            ->whereBetween('processed_at', [
                CarbonImmutable::parse($this->filters->from->toDateString(), $timezone)->startOfDay()->utc(),
                CarbonImmutable::parse($this->filters->to->toDateString(), $timezone)->endOfDay()->utc(),
            ])
            ->when($category === 'none', fn (Builder $query) => $query->whereNull('category_id'))
            ->when($category !== null && $category !== 'none', fn (Builder $query) => $query->where('category_id', (int) $category))
            ->count();
    }

    /** @return list<array{label: string, start: string, cents: int}> one point per day, week or month; gaps are zero */
    public function trend(): array
    {
        $unit = $this->filters->bucket(); // from a fixed list, so safe inside the SQL

        $sums = $this->periodInvoices()
            ->where('invoices.currency', $this->currency)
            ->toBase()
            ->selectRaw("to_char(date_trunc('{$unit}', invoices.issue_date), 'YYYY-MM-DD') as period, sum(invoices.total_cents) as cents")
            ->groupBy('period')
            ->pluck('cents', 'period');

        // PostgreSQL weeks start on Monday, so the PHP side must too.
        $cursor = match ($unit) {
            'day' => $this->filters->from,
            'week' => $this->filters->from->startOfWeek(CarbonInterface::MONDAY),
            default => $this->filters->from->startOfMonth(),
        };

        $points = [];

        while ($cursor <= $this->filters->to) {
            $key = $cursor->toDateString();

            $points[] = [
                'label' => $cursor->format($unit === 'month' ? 'M Y' : 'j M'),
                'start' => $key,
                'cents' => (int) ($sums[$key] ?? 0),
            ];

            $cursor = match ($unit) {
                'day' => $cursor->addDay(),
                'week' => $cursor->addWeek(),
                default => $cursor->addMonth(),
            };
        }

        return $points;
    }

    /** @return list<array{name: string, color: string, cents: int}> */
    public function byCategory(): array
    {
        return $this->periodInvoices()
            ->where('invoices.currency', $this->currency)
            ->leftJoin('categories', 'categories.id', '=', 'documents.category_id')
            ->toBase()
            ->selectRaw("coalesce(categories.name, 'Uncategorised') as name, coalesce(categories.color, 'zinc') as color, sum(invoices.total_cents) as cents")
            ->groupBy('categories.name', 'categories.color')
            ->orderByDesc('cents')
            ->orderBy('name')
            ->get()
            ->map(fn ($row): array => ['name' => $row->name, 'color' => $row->color, 'cents' => (int) $row->cents])
            ->all();
    }

    /** Grouped by the Week 10 supplier key, so "Ltd" and "LIMITED" count as one supplier. */
    public function topSuppliers(int $limit = 5): array
    {
        return $this->periodInvoices()
            ->where('invoices.currency', $this->currency)
            ->toBase()
            ->selectRaw('min(invoices.supplier_name) as name, sum(invoices.total_cents) as cents, count(*) as invoice_count')
            ->groupBy('invoices.supplier_key')
            ->orderByDesc('cents')
            ->orderBy('name')
            ->limit($limit)
            ->get()
            ->map(fn ($row): array => [
                'name' => $row->name,
                'cents' => (int) $row->cents,
                'meta' => $row->invoice_count.' '.Str::plural('invoice', (int) $row->invoice_count),
            ])
            ->all();
    }

    /** Invoices issued in the period (or another one), with the category and status filters applied. */
    private function periodInvoices(?CarbonInterface $from = null, ?CarbonInterface $to = null): Builder
    {
        $category = $this->filters->category;

        return Invoice::query()
            ->leftJoin('documents', 'documents.id', '=', 'invoices.document_id')
            ->whereBetween('invoices.issue_date', [
                ($from ?? $this->filters->from)->toDateString(),
                ($to ?? $this->filters->to)->toDateString(),
            ])
            ->when($this->filters->status, fn (Builder $query, InvoiceStatus $status) => $query->where('invoices.status', $status->value))
            ->when($category === 'none', fn (Builder $query) => $query->whereNull('documents.category_id'))
            ->when($category !== null && $category !== 'none', fn (Builder $query) => $query->where('documents.category_id', (int) $category));
    }
}

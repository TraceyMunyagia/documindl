<?php

declare(strict_types=1);

namespace App\Analytics;

use App\ValueObjects\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

final class MoneyTotals
{
    /**
     * Sums any invoice query per currency.
     *
     * @return Collection<string, int> currency => cents, alphabetical by currency
     */
    public static function rows(Builder $query): Collection
    {
        return $query->toBase()
            ->reorder()
            ->selectRaw('invoices.currency as currency, sum(invoices.total_cents) as cents')
            ->groupBy('invoices.currency')
            ->orderBy('invoices.currency')
            ->pluck('cents', 'currency')
            ->map(fn ($cents): int => (int) $cents);
    }

    /** "KES 48,000.00 · USD 120.00", or zero in the fallback currency when there's nothing. */
    public static function format(Collection $totals, string $fallbackCurrency): string
    {
        if ($totals->isEmpty()) {
            return (new Money(0, $fallbackCurrency))->format();
        }

        return $totals
            ->map(fn (int $cents, string $currency): string => (new Money($cents, $currency))->format())
            ->implode(' · ');
    }
}

<?php

declare(strict_types=1);

namespace App\Invoices;

use App\Enums\DuplicateLevel;
use App\Models\Invoice;
use App\Models\Scopes\BusinessScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

final class DuplicateFinder
{
    /** Re-sent invoices usually carry the same or a nearby date; monthly bills don't. */
    private const int DATE_WINDOW_DAYS = 7;

    /** @return Collection<int, DuplicateMatch> best matches first */
    public function find(int $businessId, DuplicateCriteria $criteria, ?int $ignoreInvoiceId = null): Collection
    {
        $supplierKey = InvoiceKeys::supplier($criteria->supplier);
        $numberKey = InvoiceKeys::number($criteria->number);

        $byNumber = $numberKey !== '';
        $byAmount = $supplierKey !== '' && $criteria->totalCents !== null;

        // Without either, the query below would match every invoice: don't search at all.
        if (! $byNumber && ! $byAmount) {
            return collect();
        }

        // Explicit business filter: this must be correct with or without a signed-in user.
        $candidates = Invoice::withoutGlobalScope(BusinessScope::class)
            ->where('business_id', $businessId)
            ->when($ignoreInvoiceId, fn (Builder $query, int $id) => $query->whereKeyNot($id))
            ->where(function (Builder $query) use ($byNumber, $byAmount, $numberKey, $supplierKey, $criteria): void {
                if ($byNumber) {
                    $query->orWhere('number_key', $numberKey);
                }

                if ($byAmount) {
                    $query->orWhere(fn (Builder $query) => $query
                        ->where('supplier_key', $supplierKey)
                        ->where('total_cents', $criteria->totalCents));
                }
            })
            ->latest('issue_date')
            ->limit(25)
            ->get();

        return $candidates
            ->map(fn (Invoice $invoice): ?DuplicateMatch => $this->compare($invoice, $criteria, $supplierKey, $numberKey))
            ->filter()
            ->sortBy(fn (DuplicateMatch $match): int => $match->level->priority())
            ->values();
    }

    private function compare(Invoice $invoice, DuplicateCriteria $criteria, string $supplierKey, string $numberKey): ?DuplicateMatch
    {
        $sameNumber = $numberKey !== '' && $invoice->number_key === $numberKey;
        $sameSupplier = $this->similarSupplier($supplierKey, $invoice->supplier_key);
        $sameAmount = $criteria->totalCents !== null
            && $invoice->total_cents === $criteria->totalCents
            && ($criteria->currency === null || $criteria->currency === $invoice->currency);

        $daysApart = $criteria->issueDate !== null && $invoice->issue_date !== null
            ? (int) abs(CarbonImmutable::instance($criteria->issueDate)->startOfDay()
                ->diffInDays(CarbonImmutable::parse($invoice->issue_date->toDateString())))
            : null;

        $level = match (true) {
            $sameNumber && $sameSupplier && $sameAmount => DuplicateLevel::Exact,
            // Same number plus one more match: a revised invoice, or OCR misread the supplier.
            $sameNumber && ($sameSupplier || $sameAmount) => DuplicateLevel::Likely,
            // No number match: only flag the same supplier and amount when the dates are close.
            $sameSupplier && $sameAmount && $daysApart !== null && $daysApart <= self::DATE_WINDOW_DAYS => DuplicateLevel::Possible,
            default => null,
        };

        if ($level === null) {
            return null;
        }

        $reasons = array_values(array_filter([
            $sameSupplier ? 'Same supplier' : null,
            $sameNumber ? 'Same invoice number' : null,
            $sameAmount ? 'Same total' : null,
            match (true) {
                $daysApart === null => null,
                $daysApart === 0 => 'Same date',
                default => "Dated {$daysApart} days apart",
            },
        ]));

        return new DuplicateMatch($invoice, $level, $reasons);
    }

    /** Equal keys, one containing the other, or close enough to survive an OCR typo. */
    private function similarSupplier(string $a, string $b): bool
    {
        if ($a === '' || $b === '') {
            return false;
        }

        if ($a === $b) {
            return true;
        }

        if (min(mb_strlen($a), mb_strlen($b)) >= 5 && (str_contains($a, $b) || str_contains($b, $a))) {
            return true;
        }

        similar_text($a, $b, $percent);

        return $percent >= 85;
    }
}

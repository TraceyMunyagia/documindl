<?php

declare(strict_types=1);

namespace App\Invoices;

use App\Models\Invoice;
use App\Review\ReviewData;
use DateTimeImmutable;

/** What to look for. Any value may be missing, e.g. while a reviewer is still typing. */
final readonly class DuplicateCriteria
{
    public function __construct(
        public ?string $supplier = null,
        public ?string $number = null,
        public ?int $totalCents = null,
        public ?string $currency = null,
        public ?DateTimeImmutable $issueDate = null,
    ) {}

    public static function fromReview(ReviewData $data): self
    {
        return new self(
            $data->supplier,
            $data->documentNumber,
            $data->total->amountInCents,
            $data->total->currency,
            $data->issueDate,
        );
    }

    public static function fromInvoice(Invoice $invoice): self
    {
        return new self(
            $invoice->supplier_name,
            $invoice->invoice_number,
            $invoice->total_cents,
            $invoice->currency,
            $invoice->issue_date?->toDateTimeImmutable(),
        );
    }
}

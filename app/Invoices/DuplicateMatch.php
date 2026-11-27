<?php

declare(strict_types=1);

namespace App\Invoices;

use App\Enums\DuplicateLevel;
use App\Models\Invoice;

final readonly class DuplicateMatch
{
    /** @param list<string> $reasons e.g. ["Same supplier", "Same invoice number"] */
    public function __construct(
        public Invoice $invoice,
        public DuplicateLevel $level,
        public array $reasons,
    ) {}
}

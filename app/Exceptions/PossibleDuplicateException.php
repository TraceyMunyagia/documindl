<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Models\Invoice;

final class PossibleDuplicateException extends DocuMindException
{
    public static function matching(Invoice $invoice): self
    {
        return new self(
            "This looks like {$invoice->supplier_name} {$invoice->invoice_number} ({$invoice->total->format()}), which is already saved. "
            ."Tick the box if you've checked it's a different invoice."
        );
    }
}

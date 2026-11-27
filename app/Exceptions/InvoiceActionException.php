<?php

declare(strict_types=1);

namespace App\Exceptions;

/** Someone else changed the invoice first, or the action no longer applies. Shown to users. */
final class InvoiceActionException extends DocuMindException
{
    public static function cannotApprove(): self
    {
        return new self('This invoice can no longer be approved. Someone may already have approved or paid it.');
    }

    public static function cannotPay(): self
    {
        return new self('A payment can only be recorded for an approved invoice that is not yet paid.');
    }

    public static function cannotUndoPayment(): self
    {
        return new self('Only paid invoices can be reopened. Receipts are always paid.');
    }
}

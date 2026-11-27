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

    public static function cannotSubmit(): self
    {
        return new self("This invoice can't be sent for approval now. It may already be awaiting approval, approved or paid.");
    }

    public static function cannotReject(): self
    {
        return new self('Only invoices waiting for approval can be sent back.');
    }

    public static function notAnApprover(): self
    {
        return new self('Only managers and the owner can approve or send back invoices.');
    }

    public static function ownSubmission(): self
    {
        return new self('You sent this invoice for approval, so someone else needs to approve it.');
    }

    public static function notEditable(): self
    {
        return new self('Invoice details can only be changed before approval is requested, or after it has been sent back.');
    }
}

<?php

declare(strict_types=1);

namespace App\Exceptions;

final class TaskActionException extends DocuMindException
{
    public static function automatic(): self
    {
        return new self('This task closes by itself when the invoice is approved, sent back or paid. Open the invoice to do it.');
    }

    public static function notAMember(): self
    {
        return new self("That person isn't a member of this business.");
    }

    public static function cannotTake(string $name): self
    {
        return new self("{$name} can't approve or pay this invoice, so the task can't be given to them.");
    }
}

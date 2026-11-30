<?php

declare(strict_types=1);

namespace App\Exceptions;

final class ContractExtractionException extends DocuMindException
{
    public static function aiDisabled(): self
    {
        return new self('The AI is switched off, so please fill in the details yourself.');
    }

    public static function noText(): self
    {
        return new self("There's no readable text in this document yet, so please fill in the details yourself.");
    }

    public static function aiFailed(): self
    {
        return new self("I couldn't read the contract with the AI just now. Please try again, or fill in the details yourself.");
    }
}

<?php

declare(strict_types=1);

namespace App\Exceptions;

/** A question couldn't be asked. The message is safe to show to the user as it is. */
final class InsightUnavailableException extends DocuMindException
{
    public static function aiDisabled(): self
    {
        return new self('Typed questions need the AI, which is switched off. The suggested questions below still work.');
    }

    public static function aiFailed(): self
    {
        return new self("I couldn't reach the AI just now. Please try again in a minute, or use a suggested question.");
    }

    public static function tooFast(): self
    {
        return new self("You're asking a lot at once. Please wait a minute and try again.");
    }

    public static function dailyLimit(int $limit): self
    {
        return new self("You've reached today's limit of {$limit} typed questions. Suggested questions still work.");
    }

    public static function unknownSuggestion(): self
    {
        return new self('That suggestion is no longer available.');
    }
}

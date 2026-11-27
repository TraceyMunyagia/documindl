<?php

declare(strict_types=1);

namespace App\Enums;

enum DuplicateLevel: string
{
    case Exact = 'exact';
    case Likely = 'likely';
    case Possible = 'possible';

    public function label(): string
    {
        return match ($this) {
            self::Exact => 'Exact duplicate',
            self::Likely => 'Very likely the same invoice',
            self::Possible => 'Possibly the same invoice',
        };
    }

    public function color(): string
    {
        return $this === self::Possible ? 'amber' : 'rose';
    }

    /** Exact and likely matches must be confirmed before saving; possible ones are only a warning. */
    public function isBlocking(): bool
    {
        return $this !== self::Possible;
    }

    public function priority(): int
    {
        return match ($this) {
            self::Exact => 0,
            self::Likely => 1,
            self::Possible => 2,
        };
    }
}

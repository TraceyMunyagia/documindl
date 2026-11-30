<?php

declare(strict_types=1);

namespace App\Enums;

/** Worked out from the dates every time (see Contract::status), never stored. */
enum ContractStatus: string
{
    case Active = 'active';
    case NoticeDue = 'notice_due';
    case EndingSoon = 'ending_soon';
    case Expired = 'expired';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::NoticeDue => 'Notice due',
            self::EndingSoon => 'Ending soon',
            self::Expired => 'Expired',
            self::Cancelled => 'Cancelled',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Active => 'emerald',
            self::NoticeDue => 'rose',
            self::EndingSoon => 'amber',
            self::Expired, self::Cancelled => 'zinc',
        };
    }
}

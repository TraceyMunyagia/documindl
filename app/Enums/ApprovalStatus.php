<?php

declare(strict_types=1);

namespace App\Enums;

enum ApprovalStatus: string
{
    case NotSubmitted = 'not_submitted';
    case Submitted = 'submitted';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case NotRequired = 'not_required'; // receipts

    public function label(): string
    {
        return match ($this) {
            self::NotSubmitted => 'Not sent for approval',
            self::Submitted => 'Awaiting approval',
            self::Approved => 'Approved',
            self::Rejected => 'Sent back',
            self::NotRequired => 'No approval needed',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Submitted => 'amber',
            self::Approved => 'emerald',
            self::Rejected => 'rose',
            default => 'zinc',
        };
    }
}

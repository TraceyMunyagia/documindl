<?php

declare(strict_types=1);

namespace App\Enums;

enum ApprovalDecision: string
{
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function label(): string
    {
        return $this === self::Approved ? 'Approved' : 'Sent back';
    }
}

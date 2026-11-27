<?php

declare(strict_types=1);

namespace App\Enums;

enum TaskKind: string
{
    case General = 'general';
    case Approve = 'approve';
    case Pay = 'pay';
    case Resubmit = 'resubmit';

    public function label(): string
    {
        return match ($this) {
            self::General => 'Task',
            self::Approve => 'Approval',
            self::Pay => 'Payment',
            self::Resubmit => 'Sent back',
        };
    }

    /** Created and closed by the invoice workflow, never by hand. */
    public function isAutomatic(): bool
    {
        return $this !== self::General;
    }
}

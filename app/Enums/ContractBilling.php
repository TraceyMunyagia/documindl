<?php

declare(strict_types=1);

namespace App\Enums;

enum ContractBilling: string
{
    case Monthly = 'monthly';
    case Quarterly = 'quarterly';
    case Annually = 'annually';
    case OnceOff = 'once_off';

    public function label(): string
    {
        return match ($this) {
            self::Monthly => 'Monthly',
            self::Quarterly => 'Quarterly',
            self::Annually => 'Annually',
            self::OnceOff => 'Once-off',
        };
    }
}

<?php

declare(strict_types=1);

namespace App\Enums;

enum PaymentMethod: string
{
    case Mpesa = 'mpesa';
    case BankTransfer = 'bank_transfer';
    case Cash = 'cash';
    case Cheque = 'cheque';
    case Card = 'card';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Mpesa => 'M-Pesa',
            self::BankTransfer => 'Bank transfer',
            self::Cash => 'Cash',
            self::Cheque => 'Cheque',
            self::Card => 'Card',
            self::Other => 'Other',
        };
    }
}

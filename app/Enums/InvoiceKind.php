<?php

declare(strict_types=1);

namespace App\Enums;

enum InvoiceKind: string
{
    case Invoice = 'invoice';
    case Receipt = 'receipt';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}

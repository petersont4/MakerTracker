<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Whether an invoice was paid. Invoice::status() works it out from the payments and the due date. */
enum InvoiceStatus: string implements HasColor, HasLabel
{
    case Unpaid = 'unpaid';
    case PartlyPaid = 'partly_paid';
    case Overdue = 'overdue';
    case Paid = 'paid';

    public function getLabel(): string
    {
        return match ($this) {
            self::Unpaid => 'Unpaid',
            self::PartlyPaid => 'Partly paid',
            self::Overdue => 'Overdue',
            self::Paid => 'Paid',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Unpaid => 'gray',
            self::PartlyPaid => 'warning',
            self::Overdue => 'danger',
            self::Paid => 'success',
        };
    }
}

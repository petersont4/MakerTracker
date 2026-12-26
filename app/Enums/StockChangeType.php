<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Why the stock of a supply changed. */
enum StockChangeType: string implements HasColor, HasLabel
{
    case Purchase = 'purchase';
    case Used = 'used';
    case Shrink = 'shrink';
    case Found = 'found';
    case Move = 'move';

    public function getLabel(): string
    {
        return match ($this) {
            self::Purchase => 'Purchase',
            self::Used => 'Used',
            self::Shrink => 'Shrink',
            self::Found => 'Found',
            self::Move => 'Move',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Purchase => 'info',
            self::Used => 'warning',
            self::Shrink => 'danger',
            self::Found => 'success',
            self::Move => 'gray',
        };
    }
}

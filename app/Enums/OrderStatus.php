<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** How far an order is, or one item on it. It is worked out from what was received and canceled. */
enum OrderStatus implements HasColor, HasLabel
{
    case OnOrder;
    case PartlyReceived;
    case Received;
    case Canceled;

    public static function of(float $onOrder, float $received): self
    {
        return match (true) {
            $onOrder > 0 && $received > 0 => self::PartlyReceived,
            $onOrder > 0 => self::OnOrder,
            $received > 0 => self::Received,
            default => self::Canceled,
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::OnOrder => 'On order',
            self::PartlyReceived => 'Partly received',
            self::Received => 'Received',
            self::Canceled => 'Canceled',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::OnOrder => 'info',
            self::PartlyReceived => 'warning',
            self::Received => 'success',
            self::Canceled => 'gray',
        };
    }
}

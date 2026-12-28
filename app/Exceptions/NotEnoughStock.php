<?php

namespace App\Exceptions;

use App\Enums\Unit;
use Illuminate\Support\Number;
use RuntimeException;

/** More would go out of stock than there is. The message is shown to the person who tried it. */
class NotEnoughStock extends RuntimeException
{
    /** Such as "Only 2 available." for pieces, or "Only 25 g available." */
    public static function onlyAvailable(float $quantity, Unit $unit): self
    {
        return new self(match (true) {
            $quantity <= 0 => 'None available.',
            $unit->isWhole() => 'Only '.Number::format($quantity).' available.',
            default => "Only {$unit->format($quantity)} available.",
        });
    }
}

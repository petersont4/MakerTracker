<?php

namespace App\Support;

use Illuminate\Support\Number;

class Money
{
    /** The cost of one piece, gram, spool and so on, such as $4.50. A small amount that isn't whole cents gets more decimals: $0.0125. */
    public static function perUnit(float $amount): string
    {
        $isWholeCents = abs($amount - round($amount, 2)) < 0.00005;

        return Number::currency($amount, precision: $amount >= 1 || $isWholeCents ? 2 : 4);
    }
}

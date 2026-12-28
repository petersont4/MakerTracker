<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;
use Illuminate\Support\Number;

/** What a supply is counted in. To add one, add a case here with its label and symbol. */
enum Unit: string implements HasLabel
{
    case Pieces = 'pieces';
    case Feet = 'feet';
    case Meters = 'meters';
    case Grams = 'grams';
    case Milliliters = 'milliliters';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pieces => 'Pieces',
            self::Feet => 'Feet',
            self::Meters => 'Meters',
            self::Grams => 'Grams',
            self::Milliliters => 'Milliliters',
        };
    }

    /** One of it, as in "cost per foot". */
    public function singular(): string
    {
        return match ($this) {
            self::Pieces => 'piece',
            self::Feet => 'foot',
            self::Meters => 'meter',
            self::Grams => 'gram',
            self::Milliliters => 'milliliter',
        };
    }

    /** Goes after what one costs, such as "each" or "per foot". */
    public function per(): string
    {
        return $this === self::Pieces ? 'each' : 'per '.$this->singular();
    }

    /** What an amount of it is called, as in "Weight per spool". */
    public function measure(): string
    {
        return match ($this) {
            self::Pieces => 'Pieces',
            self::Feet, self::Meters => 'Length',
            self::Grams => 'Weight',
            self::Milliliters => 'Volume',
        };
    }

    /** What to call one roll or bottle of it, when a supply doesn't have a package type. */
    public function container(): string
    {
        return match ($this) {
            self::Milliliters => 'bottle',
            self::Grams => 'package',
            self::Pieces, self::Feet, self::Meters => 'roll',
        };
    }

    /** The short form that goes after a number. */
    public function symbol(): string
    {
        return match ($this) {
            self::Pieces => 'pcs',
            self::Feet => 'ft',
            self::Meters => 'm',
            self::Grams => 'g',
            self::Milliliters => 'ml',
        };
    }

    /** Pieces are counted whole. The others are measured, so they can have decimals. */
    public function isWhole(): bool
    {
        return $this === self::Pieces;
    }

    /** An amount with its unit, such as "1,000 g" or "12.5 ft". */
    public function format(int|float $quantity): string
    {
        return Number::format($quantity, maxPrecision: 3).' '.($this === self::Pieces && $quantity == 1 ? 'pc' : $this->symbol());
    }
}

<?php

namespace App\Imports;

use App\Enums\Unit;
use DateTimeImmutable;
use Illuminate\Support\Str;

/** Reads what people type in the cells of a file. */
class Values
{
    private const DATE_FORMATS = ['Y-m-d', 'n/j/Y', 'n/j/y', 'M j, Y', 'F j, Y'];

    private const MAX_NUMBER = 9_999_999;

    /** What to compare names by: the same name in other capitals is the same thing. */
    public static function key(string $name): string
    {
        return Str::lower(Str::squish($name));
    }

    /** Such as 1200 for "$1,200.00". Null when it isn't a number that can be saved. */
    public static function number(int|float|string|null $value): ?float
    {
        if (is_string($value)) {
            $value = preg_replace('/^\$\s*|,(?=\d{3}(\D|$))/', '', $value);
        }

        return is_numeric($value) && abs((float) $value) <= self::MAX_NUMBER ? (float) $value : null;
    }

    /** A date as "2026-12-31". Null when it isn't one. */
    public static function date(int|float|string|null $value): ?string
    {
        // Excel counts days, and shows that number when the cell isn't formatted as a date.
        if (is_int($value) && $value > 30_000 && $value < 80_000) {
            return (new DateTimeImmutable('1899-12-30'))->modify("+{$value} days")->format('Y-m-d');
        }

        foreach (self::DATE_FORMATS as $format) {
            $date = DateTimeImmutable::createFromFormat('!'.$format, (string) $value);

            // PHP turns February 30 into March 2, with a warning.
            if ($date !== false && DateTimeImmutable::getLastErrors() === false) {
                return $date->format('Y-m-d');
            }
        }

        return null;
    }

    /** Such as Unit::Feet for "ft" or "Feet". */
    public static function unit(int|float|string|null $value): ?Unit
    {
        $name = self::key((string) $value);

        if (in_array($name, ['', 'pc', 'each'], true)) {
            return Unit::Pieces;
        }

        return collect(Unit::cases())->first(fn (Unit $unit) => in_array($name, [$unit->value, $unit->singular(), $unit->symbol()], true));
    }
}

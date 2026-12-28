<?php

namespace App\Filament\Stock;

use App\Models\Purchase;
use App\Models\Supply;
use App\Support\Money;
use Closure;
use Filament\Forms\Components\Select;

/** Which purchase decides what something costs a project. Hidden when all purchases of the supply cost the same. */
class CostSelect
{
    /** @param  Closure  $supply  Gives the supply, or null when none is chosen yet. */
    public static function make(Closure $supply): Select
    {
        return Select::make('cost_purchase_id')
            ->label('Cost')
            ->placeholder('Highest cost')
            ->options(fn (Select $component) => self::options($component->evaluate($supply)))
            ->searchable()
            ->visible(fn (Select $component) => self::hasChoice($component->evaluate($supply)));
    }

    private static function hasChoice(?Supply $supply): bool
    {
        return $supply !== null && $supply->purchases->map->unitCost()->whereNotNull()->unique()->count() > 1;
    }

    /** @return array<int, string> Such as "$0.23 per foot, Sample Electronics, Mar 3, 2026". */
    private static function options(?Supply $supply): array
    {
        return $supply === null ? [] : $supply->purchases
            ->reject(fn (Purchase $purchase) => $purchase->unitCost() === null)
            ->sortByDesc(fn (Purchase $purchase) => $purchase->unitCost())
            ->mapWithKeys(fn (Purchase $purchase) => [$purchase->id => collect([
                Money::perUnit($purchase->unitCost()).' '.$supply->unit->per(),
                $purchase->store,
                $purchase->purchased_on?->toFormattedDateString(),
            ])->filter()->implode(', ')])
            ->all();
    }
}

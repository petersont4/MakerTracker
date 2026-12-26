<?php

namespace App\Filament\Purchases;

use App\Models\Purchase;
use App\Models\Supply;
use App\Models\Tool;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;

/** What the lists of tools and supplies show about the purchases of each item. */
class PurchaseColumns
{
    public static function quantity(): TextColumn
    {
        return TextColumn::make('purchases_sum_quantity')
            ->label('Total bought')
            ->sum('purchases', 'quantity')
            ->formatStateUsing(fn (Tool|Supply $record, $state) => $record->purchaseUnit()->format((float) $state))
            ->placeholder('None')
            ->sortable();
    }

    public static function stores(): TextColumn
    {
        return TextColumn::make('purchases.store')
            ->label('Where purchased')
            ->distinctList()
            ->limitList(3)
            ->wrap()
            ->placeholder('Not known')
            ->searchable()
            ->visibleFrom('md');
    }

    public static function lastDate(): TextColumn
    {
        return TextColumn::make('purchases_max_purchased_on')
            ->label('Last purchase')
            ->max('purchases', 'purchased_on')
            ->date()
            ->placeholder('Not known')
            ->sortable()
            ->visibleFrom('md');
    }

    public static function cost(): TextColumn
    {
        return TextColumn::make('purchases_sum_total_cost')
            ->label('Total spent')
            ->sum('purchases', 'total_cost')
            ->money('USD')
            ->placeholder('Not known')
            ->sortable()
            ->visibleFrom('sm');
    }

    public static function storeFilter(): SelectFilter
    {
        return SelectFilter::make('store')
            ->label('Where purchased')
            ->options(fn () => Purchase::query()->whereNotNull('store')->distinct()->orderBy('store')->pluck('store', 'store'))
            ->searchable()
            ->query(fn (Builder $query, array $data) => $query->when(
                $data['value'] ?? null,
                fn (Builder $query, string $store) => $query->whereRelation('purchases', 'store', $store),
            ));
    }
}

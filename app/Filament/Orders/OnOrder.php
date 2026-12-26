<?php

namespace App\Filament\Orders;

use App\Models\OrderItem;
use App\Models\Supply;
use App\Models\Tool;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Illuminate\Database\Eloquent\Builder;

/** What the pages of tools and supplies show about the ones that still have to arrive. */
class OnOrder
{
    /** What the list has to load for the column. */
    public const RELATIONS = ['openOrderItems.order', 'openOrderItems.purchases'];

    public static function column(): TextColumn
    {
        return TextColumn::make('on_order')
            ->label('On order')
            ->state(fn (Tool|Supply $record) => $record->quantityOnOrder() > 0 ? $record->purchaseUnit()->format($record->quantityOnOrder()) : null)
            ->badge()
            ->color('info')
            ->description(function (Tool|Supply $record) {
                $expected = $record->openOrderItems->map(fn (OrderItem $item) => $item->order->expected_on)->filter()->min();

                return match (true) {
                    $expected === null => null,
                    $expected->isBefore(today()) => "Late, expected {$expected->isoFormat('ll')}",
                    default => "Expected {$expected->isoFormat('ll')}",
                };
            })
            ->placeholder('None');
    }

    public static function filter(): Filter
    {
        return Filter::make('on_order')
            ->label('On order')
            ->query(fn (Builder $query) => $query->whereHas('openOrderItems'));
    }

    /** Refuses to delete a tool or supply that still has to arrive. */
    public static function keepWhileOnOrder(DeleteAction $action): DeleteAction
    {
        return $action->before(function (DeleteAction $action, Tool|Supply $record) {
            if ($record->openOrderItems()->exists()) {
                Notification::make()
                    ->danger()
                    ->title('Not deleted')
                    ->body('It is still on order. Receive or cancel it first.')
                    ->send();

                $action->cancel();
            }
        });
    }
}

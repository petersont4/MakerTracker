<?php

namespace App\Filament\Resources\Orders\Tables;

use App\Filament\Orders\OrderActions;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Models\Order;
use App\Models\OrderItem;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\RecordActionsPosition;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class OrdersTable
{
    public static function configure(Table $table): Table
    {
        // No Edit button: a row opens the edit page.
        return $table
            // Open orders are sorted by when they should arrive, so late ones come first. The others by date.
            ->defaultSort(fn (Builder $query, ListOrders $livewire) => $query
                ->when($livewire->activeTab === 'open', fn (Builder $query) => $query->orderByRaw('expected_on is null')->orderBy('expected_on'))
                ->orderByDesc('ordered_on')
                ->orderByDesc('id'))
            ->searchable(['tracking'])
            ->searchPlaceholder('Store, order number, tracking or item')
            ->columns([
                TextColumn::make('store')
                    ->wrap()
                    ->searchable()
                    ->sortable(),
                TextColumn::make('order_number')
                    ->placeholder('None')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('status')
                    ->state(fn (Order $record) => $record->status())
                    ->badge(),
                TextColumn::make('expected_on')
                    ->label('Expected')
                    ->date()
                    ->description(fn (Order $record) => $record->isLate() ? 'Late' : null)
                    ->color(fn (Order $record) => $record->isLate() ? 'danger' : null)
                    ->placeholder('Unknown')
                    ->sortable(),
                TextColumn::make('items')
                    ->state(fn (Order $record) => $record->items->map(fn (OrderItem $item) => $item->name())->all())
                    ->listWithLineBreaks()
                    ->limitList(3)
                    ->wrap()
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('items', fn (Builder $query) => $query
                        ->whereHas('supply', fn (Builder $query) => $query->whereLike('name', "%{$search}%"))
                        ->orWhereHas('tool', fn (Builder $query) => $query->whereLike('name', "%{$search}%"))))
                    ->visibleFrom('md'),
                TextColumn::make('tracking')
                    ->state(fn (Order $record) => $record->trackingLink() === null ? $record->tracking : 'Track')
                    ->url(fn (Order $record) => $record->trackingLink(), shouldOpenInNewTab: true)
                    ->color(fn (Order $record) => $record->trackingLink() === null ? null : 'primary')
                    ->placeholder('None')
                    ->visibleFrom('lg'),
                TextColumn::make('ordered_on')
                    ->label('Date')
                    ->date()
                    ->sortable()
                    ->visibleFrom('lg'),
                TextColumn::make('total')
                    ->state(fn (Order $record) => $record->total())
                    ->money('USD')
                    ->visibleFrom('sm'),
            ])
            // In front, because the columns can be wider than the screen.
            ->recordActions([
                OrderActions::receive()->iconButton()->tooltip('Receive'),
            ], position: RecordActionsPosition::BeforeColumns)
            ->filters([
                SelectFilter::make('store')
                    ->options(fn () => Order::query()->distinct()->orderBy('store')->pluck('store', 'store'))
                    ->searchable(),
            ])
            ->emptyStateHeading(fn (ListOrders $livewire) => $livewire->activeTab === 'open' ? 'Nothing is on order' : 'No orders yet');
    }
}

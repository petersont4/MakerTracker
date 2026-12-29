<?php

namespace App\Filament\Resources\Orders\Schemas;

use App\Filament\NumberField;
use App\Filament\Orders\OrderItemFields;
use App\Filament\Orders\OrderList;
use App\Filament\Purchases\PurchaseFields;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class OrderForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        PurchaseFields::store()
                            ->required(),
                        TextInput::make('order_number')
                            ->trim()
                            ->maxLength(255),
                        DatePicker::make('ordered_on')
                            ->label('Date')
                            ->default(fn () => today())
                            ->maxDate(fn () => today())
                            ->required(),
                        DatePicker::make('expected_on')
                            ->label('Expected'),
                        NumberField::make('shipping', decimals: fn () => 2)
                            ->prefix('$')
                            ->minValue(0),
                        NumberField::make('tax', decimals: fn () => 2)
                            ->prefix('$')
                            ->minValue(0)
                            ->helperText('Shipping and tax are spread across the items by price.'),
                        TextInput::make('tracking')
                            ->label('Tracking number or link')
                            ->trim()
                            ->maxLength(2048)
                            ->columnSpanFull(),
                        Textarea::make('notes')
                            ->autosize()
                            ->maxLength(5000)
                            ->columnSpanFull(),
                    ]),
                // Afterwards, the items are in a list of their own under the form.
                Section::make('Items')
                    ->visibleOn('create')
                    ->columnSpanFull()
                    ->schema([
                        Repeater::make('items')
                            ->hiddenLabel()
                            ->minItems(1)
                            // Filled in already when the order comes from the order lists.
                            ->default(fn () => OrderList::orderItems(request()->array('list')) ?: [[]])
                            ->reorderable(false)
                            ->addActionLabel('Add item')
                            ->schema(OrderItemFields::make()),
                    ]),
            ]);
    }
}

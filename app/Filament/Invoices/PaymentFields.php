<?php

namespace App\Filament\Invoices;

use App\Filament\NumberField;
use App\Models\PaymentMethod;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;

/** The fields of a payment, for the pages of a project and of an invoice. */
class PaymentFields
{
    /** @return array<Component> */
    public static function make(): array
    {
        return [
            NumberField::make('amount', decimals: fn () => 2)
                ->prefix('$')
                ->rule('gt:0')
                ->autofocus()
                ->required(),
            Select::make('payment_method_id')
                ->label('Method')
                ->options(fn () => PaymentMethod::query()->orderBy('position')->pluck('name', 'id'))
                ->required()
                ->noOptionsMessage('Use the + button to add a payment method.')
                ->createOptionForm([self::methodName()])
                ->createOptionUsing(fn (array $data) => PaymentMethod::query()->create($data)->id)
                ->createOptionModalHeading('New payment method')
                ->createOptionAction(fn (Action $action) => $action->label('New payment method')),
            DatePicker::make('paid_on')
                ->label('Date')
                ->default(fn () => today())
                ->maxDate(fn () => today())
                ->required(),
            TextInput::make('note')
                ->trim()
                ->maxLength(255),
        ];
    }

    public static function methodName(): TextInput
    {
        return TextInput::make('name')
            ->required()
            ->trim()
            ->maxLength(255)
            ->unique(PaymentMethod::class, 'name', ignoreRecord: true);
    }
}

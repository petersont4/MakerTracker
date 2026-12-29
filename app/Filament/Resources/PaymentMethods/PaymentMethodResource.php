<?php

namespace App\Filament\Resources\PaymentMethods;

use App\Filament\Invoices\PaymentFields;
use App\Filament\Resources\PaymentMethods\Pages\ManagePaymentMethods;
use App\Models\PaymentMethod;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** One page: payment methods are added, changed, put in order and deleted on top of the list. */
class PaymentMethodResource extends Resource
{
    protected static ?string $model = PaymentMethod::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static ?int $navigationSort = 7;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'Payment methods';

    protected static ?string $recordTitleAttribute = 'name';

    protected static bool $isGloballySearchable = false;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([PaymentFields::methodName()]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('position')
            ->reorderable('position')
            ->paginated(false)
            ->columns([
                TextColumn::make('name'),
                TextColumn::make('payments_count')
                    ->label('Payments')
                    ->counts('payments'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->link()
                    ->disabled(fn (PaymentMethod $record) => $record->payments()->exists())
                    ->tooltip(fn (PaymentMethod $record) => $record->payments()->exists() ? 'Payments use this method.' : null),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManagePaymentMethods::route('/'),
        ];
    }
}

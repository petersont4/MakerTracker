<?php

namespace App\Filament\Resources\Projects;

use App\Filament\NumberField;
use App\Models\Project;
use App\Models\ProjectCharge;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Number;

/**
 * What else the customer pays for, such as shipping, and discounts. These can still change on a complete
 * project, until it has an invoice.
 *
 * @method Project getOwnerRecord()
 */
class ChargesRelationManager extends RelationManager
{
    protected static string $relationship = 'charges';

    protected static ?string $title = 'Other charges';

    public function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            TextInput::make('description')
                ->placeholder('Shipping')
                ->required()
                ->trim()
                ->maxLength(255),
            NumberField::make('amount', decimals: fn () => 2)
                ->prefix('$')
                ->helperText('Use a minus for a discount.')
                ->minValue(-9_999_999)
                ->notIn([0])
                ->validationMessages(['not_in' => 'This can\'t be 0.'])
                ->required(),
        ]);
    }

    public function table(Table $table): Table
    {
        $isInvoiced = $this->getOwnerRecord()->invoice()->exists();

        return $table
            ->modelLabel('charge')
            ->description($isInvoiced ? 'Invoiced. Delete the invoice to edit this.' : null)
            ->defaultSort('id')
            ->recordAction(null)
            ->paginated(false)
            ->columns([
                TextColumn::make('description')
                    ->wrap(),
                TextColumn::make('amount')
                    ->state(fn (ProjectCharge $record) => Number::currency($record->amount)),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Add charge')
                    ->modalHeading('Add charge')
                    ->modalSubmitActionLabel('Save')
                    ->modalWidth(Width::Large)
                    ->createAnother(false)
                    ->successNotificationTitle('Charge added')
                    ->hidden($isInvoiced),
            ])
            ->recordActions([
                EditAction::make()
                    ->iconButton()
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->tooltip('Edit')
                    ->modalHeading('Edit charge')
                    ->modalSubmitActionLabel('Save')
                    ->modalWidth(Width::Large)
                    ->successNotificationTitle('Saved')
                    ->hidden($isInvoiced),
                DeleteAction::make()
                    ->label('Remove')
                    ->iconButton()
                    ->tooltip('Remove')
                    ->modalHeading(fn (ProjectCharge $record) => "Remove {$record->description}")
                    ->modalSubmitActionLabel('Remove')
                    ->successNotificationTitle('Charge removed')
                    ->hidden($isInvoiced),
            ])
            ->emptyStateHeading('No other charges')
            ->emptyStateDescription(null);
    }
}

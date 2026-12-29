<?php

namespace App\Filament\Resources\Projects;

use App\Filament\Items\ItemImageColumn;
use App\Filament\Orders\OrderList;
use App\Filament\Resources\Supplies\SupplyResource;
use App\Filament\Stock\StockActions;
use App\Models\NeededSupply;
use App\Models\Project;
use App\Models\Supply;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Livewire\Attributes\On;

/**
 * What a project still needs. What is in stock is set aside for it, and the rest is on its order list.
 *
 * @method Project getOwnerRecord()
 */
#[On(StockActions::CHANGED)]
class NeededRelationManager extends RelationManager
{
    protected static string $relationship = 'neededSupplies';

    protected static ?string $title = 'Needed';

    public function table(Table $table): Table
    {
        $isComplete = $this->getOwnerRecord()->isComplete();
        $format = fn (NeededSupply $record, float $quantity) => $quantity > 0 ? $record->supply->unit->format($quantity) : null;

        return $table
            ->modelLabel('supply')
            ->modifyQueryUsing(fn ($query) => $query->stillNeeded()->with(['supply', 'orderItems']))
            ->description($isComplete ? SuppliesRelationManager::COMPLETE : null)
            ->defaultSort('id')
            ->recordAction(null)
            ->columns([
                ItemImageColumn::make(fn (NeededSupply $record) => $record->supply->imageUrl()),
                TextColumn::make('supply.name')
                    ->label('Supply')
                    ->url(fn (NeededSupply $record) => SupplyResource::getUrl('edit', ['record' => $record->supply_id]))
                    ->wrap()
                    ->searchable(),
                TextColumn::make('needed')
                    ->state(fn (NeededSupply $record) => $format($record, $record->needed())),
                TextColumn::make('set_aside')
                    ->label('Set aside')
                    ->state(fn (NeededSupply $record) => $format($record, $record->set_aside))
                    ->placeholder('None'),
                TextColumn::make('on_order')
                    ->label('On order')
                    ->state(fn (NeededSupply $record) => $format($record, $record->onOrder()))
                    ->placeholder('None'),
                TextColumn::make('to_order')
                    ->label('To order')
                    ->state(fn (NeededSupply $record) => $format($record, $record->to_order))
                    ->color('danger')
                    ->placeholder('None'),
            ])
            ->headerActions([
                $this->addAction()->hidden($isComplete),
            ])
            ->recordActions([
                $this->editAction()->hidden($isComplete),
                $this->removeAction()->hidden($isComplete),
            ])
            ->toolbarActions($isComplete ? [] : [
                OrderList::createOrder(fn (Collection $records) => $records->map(OrderList::keyFor(...))->values()->all()),
            ])
            ->checkIfRecordIsSelectableUsing(fn (NeededSupply $record) => $record->to_order > 0)
            ->emptyStateHeading('Nothing needed')
            ->emptyStateDescription(null);
    }

    private function addAction(): Action
    {
        return Action::make('addNeeded')
            ->label('Add needed supply')
            ->modalSubmitActionLabel('Save')
            ->modalWidth(Width::Large)
            ->schema([
                Select::make('supply_id')
                    ->label('Supply')
                    ->options(fn () => Supply::query()->with('stockPerLocation')->orderBy('name')->get()
                        ->mapWithKeys(fn (Supply $supply) => [$supply->id => "{$supply->name}: {$supply->unit->format($supply->totalStock())}"]))
                    ->searchable()
                    ->required()
                    ->live(),
                StockActions::quantity(fn (Get $get) => Supply::query()->find($get('supply_id')))
                    ->label('Needed')
                    ->rule('gt:0')
                    ->visible(fn (Get $get) => $get('supply_id') !== null),
            ])
            ->action(function (Action $action, array $data) {
                $supply = Supply::query()->findOrFail($data['supply_id']);

                StockActions::attempt($action, fn () => $supply->addNeeded($this->getOwnerRecord(), (float) $data['quantity']));
                $this->done('Supply added');
            });
    }

    private function editAction(): Action
    {
        return Action::make('edit')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->color('gray')
            ->iconButton()
            ->tooltip('Edit')
            ->modalHeading(fn (NeededSupply $record) => "Edit {$record->supply->name}")
            ->modalSubmitActionLabel('Save')
            ->modalWidth(Width::Large)
            ->fillForm(fn (NeededSupply $record) => ['quantity' => $record->needed()])
            ->schema([
                StockActions::quantity(fn (NeededSupply $record) => $record->supply)
                    ->label('Needed')
                    ->rule('gt:0')
                    ->rule(fn (NeededSupply $record) => function (string $attribute, mixed $value, Closure $fail) use ($record) {
                        if ($value < $record->onOrder()) {
                            $fail("{$record->supply->unit->format($record->onOrder())} on order already.");
                        }
                    }),
            ])
            ->action(function (Action $action, NeededSupply $record, array $data) {
                StockActions::attempt($action, fn () => $record->supply->setNeeded($this->getOwnerRecord(), (float) $data['quantity']));
                $this->done('Saved');
            });
    }

    private function removeAction(): Action
    {
        return Action::make('remove')
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->iconButton()
            ->tooltip('Remove')
            ->requiresConfirmation()
            ->modalHeading(fn (NeededSupply $record) => "Remove {$record->supply->name}")
            ->modalSubmitActionLabel('Remove')
            ->action(function (NeededSupply $record) {
                $record->supply->removeNeeded($record);
                $this->done('Supply removed');
            });
    }

    private function done(string $title): void
    {
        Notification::make()->success()->title($title)->send();
        $this->flushCachedTableRecords();
    }
}

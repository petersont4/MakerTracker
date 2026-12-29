<?php

namespace App\Filament\Resources\Orders;

use App\Filament\Items\ItemImageColumn;
use App\Filament\Orders\OrderActions;
use App\Filament\Orders\OrderItemFields;
use App\Models\NeededSupply;
use App\Models\Order;
use App\Models\OrderItem;
use App\Support\Money;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Livewire\Attributes\On;

/**
 * What is on an order, and how much of it arrived.
 *
 * @method Order getOwnerRecord()
 */
class ItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'items';

    /** Something was received or canceled with the buttons at the top of the page, or in this list. */
    #[On(OrderActions::CHANGED)]
    public function showChanges(): void
    {
        $this->getOwnerRecord()->unsetRelation('items');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components(OrderItemFields::make());
    }

    public function table(Table $table): Table
    {
        return $table
            ->modelLabel('item')
            ->modifyQueryUsing(fn ($query) => $query->with(['order.items', 'purchases', 'supply.packageType', 'tool', 'neededSupplies.project']))
            ->defaultSort('id')
            ->paginated(false)
            ->recordAction(null)
            ->columns([
                ItemImageColumn::make(fn (OrderItem $record) => $record->item()?->imageUrl()),
                TextColumn::make('name')
                    ->label('Item')
                    ->state(fn (OrderItem $record) => $record->name())
                    ->description(fn (OrderItem $record) => $record->neededSupplies->isEmpty() ? null : 'For '.$record->neededSupplies->pluck('project.name')->join(', ', ' and '))
                    ->wrap(),
                TextColumn::make('status')
                    ->state(fn (OrderItem $record) => $record->status())
                    ->badge(),
                TextColumn::make('packages')
                    ->label('Ordered')
                    ->formatStateUsing(fn (OrderItem $record) => $record->describe($record->packages)),
                TextColumn::make('received')
                    ->state(fn (OrderItem $record) => $record->receivedPackages() > 0 ? $record->describe($record->receivedPackages()) : null)
                    ->placeholder('None'),
                TextColumn::make('canceled_packages')
                    ->label('Canceled')
                    ->state(fn (OrderItem $record) => $record->canceled_packages > 0 ? $record->describe($record->canceled_packages) : null)
                    ->description(fn (OrderItem $record) => $record->cancel_note)
                    ->placeholder('None'),
                TextColumn::make('package_cost')
                    ->label('Cost')
                    ->formatStateUsing(fn (OrderItem $record, float $state) => Money::perUnit($state).' '.$record->item()?->costLabel())
                    ->placeholder('Unknown'),
                TextColumn::make('cost_with_extras')
                    ->label('With shipping and tax')
                    ->state(fn (OrderItem $record) => $record->order->costWithExtras($record))
                    ->formatStateUsing(fn (OrderItem $record, float $state) => Money::perUnit($state).' '.$record->item()?->costLabel())
                    ->placeholder('Unknown'),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Add item')
                    ->modalHeading('Add item')
                    ->using(function (array $data) {
                        $item = $this->getOwnerRecord()->items()->create(OrderItemFields::toRecord($data));
                        $item->orderFor($data['needed'] ?? []);

                        return $item;
                    })
                    ->after(fn () => $this->dispatch(OrderActions::CHANGED)),
            ])
            ->recordActions([
                OrderActions::receive()->iconButton()->tooltip('Receive'),
                ActionGroup::make([
                    EditAction::make()
                        ->modalHeading(fn (OrderItem $record) => 'Edit '.$record->name())
                        ->mutateRecordDataUsing(fn (array $data, OrderItem $record) => [
                            'item' => $record->item() === null ? null : OrderItemFields::key($record->item()),
                            'needed' => $record->neededSupplies->map(fn (NeededSupply $needed) => (string) $needed->id)->all(),
                        ] + $data)
                        ->using(function (OrderItem $record, array $data) {
                            $record->update(OrderItemFields::toRecord($data));
                            $record->unsetRelations()->orderFor($data['needed'] ?? []);
                        })
                        // Otherwise there is nothing to choose from when its item was deleted.
                        ->visible(fn (OrderItem $record) => $record->item() !== null)
                        ->after(fn () => $this->dispatch(OrderActions::CHANGED)),
                    OrderActions::cancelItem(),
                    OrderActions::undoCancel(),
                    DeleteAction::make()
                        // What was received keeps its place on the order, and an order isn't left empty.
                        ->visible(fn (OrderItem $record) => $record->receivedPackages() == 0 && $record->order->items->count() > 1)
                        ->after(fn () => $this->dispatch(OrderActions::CHANGED)),
                ]),
            ]);
    }
}

<?php

namespace App\Filament\Stock;

use App\Filament\Resources\Projects\ProjectResource;
use App\Filament\Resources\Spools\SpoolResource;
use App\Models\Spool;
use App\Models\StockChange;
use App\Models\Supply;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use Livewire\Attributes\On;

/**
 * Everything that went into and out of the stock of a supply or a spool, with a button to take back a mistake.
 *
 * @method Supply|Spool getOwnerRecord()
 */
#[On(StockActions::CHANGED)]
class StockHistoryRelationManager extends RelationManager
{
    protected static string $relationship = 'stockChanges';

    protected static ?string $title = 'Stock history';

    public function table(Table $table): Table
    {
        return $table
            ->modelLabel('change')
            ->modifyQueryUsing(fn ($query) => $query->with(['location.parent.parent', 'purchase.supply.purchases', 'costPurchase.supply.purchases', 'user', 'spool', 'project']))
            ->defaultSort(fn ($query) => $query->orderByDesc('created_at')->orderByDesc('id'))
            ->columns([
                TextColumn::make('created_at')
                    ->label('Date')
                    ->dateTime(),
                TextColumn::make('type')
                    ->badge(),
                TextColumn::make('spool_id')
                    ->label(fn () => Str::ucfirst($this->supply()->container()))
                    ->formatStateUsing(fn (StockChange $record) => $record->spool->number())
                    ->url(fn (StockChange $record) => SpoolResource::getUrl('view', ['record' => $record->spool_id]))
                    ->visible(fn () => $this->getOwnerRecord() instanceof Supply && $this->getOwnerRecord()->hasSpools()),
                TextColumn::make('quantity')
                    ->formatStateUsing(fn (float $state) => ($state > 0 ? '+' : '').$this->supply()->unit->format($state)),
                TextColumn::make('location')
                    ->state(fn (StockChange $record) => $record->location?->fullNameWithPosition())
                    ->placeholder('No location')
                    ->wrap(),
                TextColumn::make('cost')
                    ->state(fn (StockChange $record) => $record->cost() === null ? null : Money::perUnit($record->cost()))
                    ->placeholder(fn (StockChange $record) => $record->canHaveCost() ? 'Unknown' : null),
                TextColumn::make('project.name')
                    ->url(fn (StockChange $record) => $record->project_id === null ? null : ProjectResource::getUrl('edit', ['record' => $record->project_id]))
                    ->wrap()
                    ->visible(fn () => $this->supply()->hasSpools() && ! $this->supply()->isFilament()),
                TextColumn::make('reason')
                    ->wrap(),
                TextColumn::make('user.name')
                    ->label('By')
                    ->visibleFrom('md'),
            ])
            ->recordActions([
                Action::make('undo')
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->color('gray')
                    ->iconButton()
                    ->tooltip('Undo')
                    ->visible(fn (StockChange $record) => $record->canBeUndone())
                    ->requiresConfirmation()
                    ->modalDescription('This takes back the change, with everything else that was saved in the same go.')
                    ->action(function (Action $action, StockChange $record) {
                        StockActions::attempt($action, fn () => $this->supply()->undoStockChange($record));
                        $this->dispatch(StockActions::CHANGED);
                    }),
            ])
            ->emptyStateHeading('Nothing went in or out yet');
    }

    private function supply(): Supply
    {
        $owner = $this->getOwnerRecord();

        return $owner instanceof Spool ? $owner->supply : $owner;
    }
}

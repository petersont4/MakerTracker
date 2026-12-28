<?php

namespace App\Filament\Stock;

use App\Models\Supply;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Livewire\Attributes\On;

/**
 * How much of a supply there is in each location.
 *
 * @method Supply getOwnerRecord()
 */
class StockRelationManager extends RelationManager
{
    protected static string $relationship = 'stockChanges';

    protected static ?string $title = 'Stock';

    /** @param  Supply  $ownerRecord */
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        // What comes in spools, rolls or bottles has a tab for those instead.
        return ! $ownerRecord->hasSpools();
    }

    /** Swaps the open window for the one that counts the same location. */
    #[On(StockActions::COUNT_INSTEAD)]
    public function countInstead(string $location): void
    {
        $this->replaceMountedAction('count', context: ['table' => true, 'recordKey' => $location]);
    }

    public function table(Table $table): Table
    {
        return $table
            // A row per location instead of the changes themselves, because stock can also be without a location.
            ->records(fn (): Collection => collect($this->getOwnerRecord()->stockList())->mapWithKeys(fn (array $stock) => [
                $stock['location']?->id ?? 'none' => [
                    'location_id' => $stock['location']?->id,
                    'location' => $stock['location']?->fullNameWithPosition(),
                    'quantity' => $this->getOwnerRecord()->unit->format($stock['quantity']),
                ],
            ]))
            ->paginated(false)
            ->recordAction(null)
            ->recordUrl(null)
            ->columns([
                TextColumn::make('location')
                    ->placeholder('No location')
                    ->wrap(),
                TextColumn::make('quantity')
                    ->label('In stock'),
            ])
            ->recordActions([
                StockActions::count(),
                StockActions::use(),
                StockActions::shrink(),
                StockActions::move(),
            ]);
    }
}

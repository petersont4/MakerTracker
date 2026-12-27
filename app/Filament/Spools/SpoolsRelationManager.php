<?php

namespace App\Filament\Spools;

use App\Models\Supply;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * The spools, rolls or bottles of one supply. It takes the place of the Stock tab of other supplies.
 *
 * @method Supply getOwnerRecord()
 */
class SpoolsRelationManager extends RelationManager
{
    use CorrectsInstead;

    protected static string $relationship = 'spools';

    /** @param  Supply  $ownerRecord */
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord->hasSpools();
    }

    /** @param  Supply  $ownerRecord */
    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return Str::ucfirst(Str::plural($ownerRecord->container()));
    }

    public function table(Table $table): Table
    {
        return SpoolTable::configure($table, container: $this->getOwnerRecord()->container())
            ->emptyStateHeading(fn () => 'No '.Str::plural($this->getOwnerRecord()->container()))
            ->emptyStateDescription('Add a purchase to add them.');
    }
}

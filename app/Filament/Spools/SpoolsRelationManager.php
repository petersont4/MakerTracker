<?php

namespace App\Filament\Spools;

use App\Models\Supply;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** The spools of one filament. It takes the place of the Stock tab of other supplies. */
class SpoolsRelationManager extends RelationManager
{
    use WeighsInstead;

    protected static string $relationship = 'spools';

    protected static ?string $title = 'Spools';

    /** @param  Supply  $ownerRecord */
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord->isFilament();
    }

    public function table(Table $table): Table
    {
        return SpoolTable::configure($table, showsFilament: false)
            ->emptyStateHeading('No spools')
            ->emptyStateDescription('Add a purchase to add its spools.');
    }
}

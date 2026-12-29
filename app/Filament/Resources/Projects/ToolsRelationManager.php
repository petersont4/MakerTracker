<?php

namespace App\Filament\Resources\Projects;

use App\Filament\Items\ItemImageColumn;
use App\Filament\Locations\LocationColumn;
use App\Filament\Resources\Tools\ToolResource;
use App\Models\Project;
use App\Models\Tool;
use Filament\Actions\AttachAction;
use Filament\Actions\DetachAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * The tools that were used for a project. They don't add to its cost.
 *
 * @method Project getOwnerRecord()
 */
class ToolsRelationManager extends RelationManager
{
    protected static string $relationship = 'tools';

    public function table(Table $table): Table
    {
        $isComplete = $this->getOwnerRecord()->isComplete();

        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('locations.parent.parent'))
            ->recordTitleAttribute('name')
            ->description($isComplete ? SuppliesRelationManager::COMPLETE : null)
            ->defaultSort('name')
            ->columns([
                ItemImageColumn::make(fn (Tool $record) => $record->imageUrl()),
                TextColumn::make('name')
                    ->wrap()
                    ->searchable()
                    ->sortable(),
                LocationColumn::make(),
            ])
            ->recordUrl(fn (Tool $record) => ToolResource::getUrl('edit', ['record' => $record]))
            ->headerActions([
                AttachAction::make()
                    ->label('Add tools')
                    ->color('primary')
                    ->modalHeading('Add tools')
                    ->modalSubmitActionLabel('Save')
                    ->attachAnother(false)
                    ->multiple()
                    ->preloadRecordSelect()
                    ->recordSelect(fn ($select) => $select->label('Tools')->hiddenLabel(false)->placeholder(null))
                    ->successNotificationTitle('Tools added')
                    ->hidden($isComplete),
            ])
            ->recordActions([
                DetachAction::make()
                    ->label('Remove')
                    ->icon(Heroicon::OutlinedTrash)
                    ->iconButton()
                    ->tooltip('Remove')
                    ->modalHeading(fn (Tool $record) => "Remove {$record->name}")
                    ->modalSubmitActionLabel('Remove')
                    ->successNotificationTitle('Tool removed')
                    ->hidden($isComplete),
            ])
            ->emptyStateHeading('No tools yet')
            ->emptyStateDescription(null);
    }
}

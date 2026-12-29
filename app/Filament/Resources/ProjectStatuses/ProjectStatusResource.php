<?php

namespace App\Filament\Resources\ProjectStatuses;

use App\Filament\Resources\ProjectStatuses\Pages\ManageProjectStatuses;
use App\Models\ProjectStatus;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** One page: statuses are added, changed, put in order and deleted on top of the list. */
class ProjectStatusResource extends Resource
{
    protected static ?string $model = ProjectStatus::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFlag;

    protected static ?int $navigationSort = 6;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'Project statuses';

    protected static ?string $recordTitleAttribute = 'name';

    protected static bool $isGloballySearchable = false;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            TextInput::make('name')
                ->required()
                ->trim()
                ->maxLength(255)
                ->unique(ProjectStatus::class, 'name', ignoreRecord: true),
            Toggle::make('is_complete')
                ->label('Counts as complete')
                ->helperText('Turn this on for a status that comes after the work is done, such as "Delivered".')
                // Projects with an invoice stay complete.
                ->disabled(fn (?ProjectStatus $record) => $record?->is_complete === true && $record->projects()->whereHas('invoice')->exists()),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('position')
            ->reorderable('position')
            ->paginated(false)
            ->columns([
                TextColumn::make('name'),
                IconColumn::make('is_complete')
                    ->label('Counts as complete')
                    // Only a check mark, and nothing for the others.
                    ->state(fn (ProjectStatus $record) => $record->is_complete ?: null)
                    ->boolean(),
                TextColumn::make('projects_count')
                    ->label('Projects')
                    ->counts('projects'),
            ])
            ->recordActions([
                EditAction::make()
                    ->hidden(fn (ProjectStatus $record) => $record->is_permanent),
                DeleteAction::make()
                    ->link()
                    ->hidden(fn (ProjectStatus $record) => $record->is_permanent)
                    ->disabled(fn (ProjectStatus $record) => $record->projects()->exists())
                    ->tooltip(fn (ProjectStatus $record) => $record->projects()->exists()
                        ? 'Projects have this status. Choose another one on those first.'
                        : null),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageProjectStatuses::route('/'),
        ];
    }
}

<?php

namespace App\Filament\Resources\Projects;

use App\Filament\TimeFields;
use App\Models\ExpectedHours;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\Tool;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

/**
 * How long a project will take in total, for its estimate.
 *
 * @method Project getOwnerRecord()
 */
class ExpectedHoursRelationManager extends RelationManager
{
    private const LABOR = 'labor';

    protected static string $relationship = 'expectedHours';

    protected static ?string $title = 'Expected hours';

    public function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Select::make('tool_id')
                ->label('Type')
                ->options(fn (?ExpectedHours $record) => $this->options($record))
                ->selectablePlaceholder(false)
                ->searchable()
                ->required(),
            TimeFields::make(),
        ]);
    }

    public function table(Table $table): Table
    {
        $isComplete = $this->getOwnerRecord()->isComplete();

        return $table
            ->modelLabel('expected hours')
            ->modifyQueryUsing(fn ($query) => $query->with(['printer', 'project.timeEntries']))
            ->description($isComplete ? SuppliesRelationManager::COMPLETE : 'Total hours, logged ones included.')
            ->defaultSort('id')
            ->recordAction(null)
            ->paginated(false)
            ->columns([
                TextColumn::make('type')
                    ->state(fn (ExpectedHours $record) => $record->printer->name ?? 'Labor')
                    ->wrap(),
                TextColumn::make('minutes')
                    ->label('Expected')
                    ->formatStateUsing(fn (int $state) => TimeEntry::format($state)),
                TextColumn::make('logged')
                    ->state(fn (ExpectedHours $record) => TimeEntry::format($record->logged())),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Add expected hours')
                    ->modalHeading('Add expected hours')
                    ->modalSubmitActionLabel('Save')
                    ->modalWidth(Width::Large)
                    ->createAnother(false)
                    ->mutateDataUsing($this->toRecord(...))
                    ->successNotificationTitle('Expected hours added')
                    ->hidden($isComplete || $this->options(null)->isEmpty()),
            ])
            ->recordActions([
                EditAction::make()
                    ->iconButton()
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->tooltip('Edit')
                    ->modalHeading('Edit expected hours')
                    ->modalSubmitActionLabel('Save')
                    ->modalWidth(Width::Large)
                    ->mutateRecordDataUsing(fn (array $data) => [
                        'tool_id' => $data['tool_id'] ?? self::LABOR,
                        ...TimeFields::fill($data['minutes']),
                    ])
                    ->mutateDataUsing($this->toRecord(...))
                    ->successNotificationTitle('Saved')
                    ->hidden($isComplete),
                DeleteAction::make()
                    ->label('Remove')
                    ->iconButton()
                    ->tooltip('Remove')
                    ->modalHeading('Remove expected hours')
                    ->modalSubmitActionLabel('Remove')
                    ->successNotificationTitle('Expected hours removed')
                    ->hidden($isComplete),
            ])
            ->emptyStateHeading('No expected hours yet')
            ->emptyStateDescription(null);
    }

    /** @return Collection<int|string, string> Labor and the printers, without the ones that have expected hours already. */
    private function options(?ExpectedHours $record): Collection
    {
        $taken = $this->getOwnerRecord()->expectedHours()->whereKeyNot($record?->id)->pluck('tool_id')->map(fn (?int $id) => $id ?? self::LABOR);

        return collect([self::LABOR => 'Labor'])
            ->union(Tool::query()->where('is_printer', true)->orWhere('id', $record?->tool_id)->orderBy('name')->pluck('name', 'id'))
            ->except($taken->all());
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function toRecord(array $data): array
    {
        return [
            'tool_id' => $data['tool_id'] === self::LABOR ? null : $data['tool_id'],
            'minutes' => TimeFields::minutes($data),
        ];
    }
}

<?php

namespace App\Filament\Resources\Projects;

use App\Filament\NumberField;
use App\Filament\Stock\StockActions;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Support\Money;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Arr;
use Illuminate\Support\Number;

/**
 * What the Labor and Printer hours tabs of a project share.
 *
 * @method Project getOwnerRecord()
 */
abstract class TimeRelationManager extends RelationManager
{
    /** What is added, such as "labor". */
    abstract protected function subject(): string;

    public function table(Table $table): Table
    {
        $isComplete = $this->getOwnerRecord()->isComplete();

        return $table
            ->description($isComplete ? SuppliesRelationManager::COMPLETE : null)
            ->defaultSort(fn ($query) => $query->orderByDesc('worked_on')->orderByDesc('id'))
            ->recordAction(null)
            ->headerActions([
                $this->addAction()->hidden($isComplete),
            ])
            ->recordActions([
                $this->editAction()->hidden($isComplete),
                $this->removeAction()->hidden($isComplete),
            ])
            ->emptyStateHeading("No {$this->subject()} yet")
            ->emptyStateDescription(null);
    }

    /**
     * The fields that only one of the tabs has.
     *
     * @return array<Component>
     */
    protected function extraFields(): array
    {
        return [];
    }

    /** @return array<TextColumn> */
    protected function timeAndCost(): array
    {
        return [
            TextColumn::make('minutes')
                ->label('Time')
                ->formatStateUsing(fn (int $state) => TimeEntry::format($state)),
            TextColumn::make('cost')
                ->state(fn (TimeEntry $record) => $record->cost() === null ? 'Unknown' : Number::currency($record->cost()))
                ->color(fn (TimeEntry $record) => $record->cost() === null ? 'danger' : null)
                ->description(fn (TimeEntry $record) => $record->rate() === null ? null : Money::perUnit($record->rate()).' per hour'),
        ];
    }

    protected function date(): TextColumn
    {
        return TextColumn::make('worked_on')
            ->label('Date')
            ->date()
            ->sortable();
    }

    private function addAction(): Action
    {
        return Action::make('addTime')
            ->label("Add {$this->subject()}")
            ->modalSubmitActionLabel('Save')
            ->modalWidth(Width::Large)
            ->schema(fn () => $this->fields())
            ->action(function (Action $action, array $data) {
                StockActions::attempt($action, fn () => $this->getRelationship()->create($this->entry($data)));
                $this->done(ucfirst($this->subject()).' added');
            });
    }

    private function editAction(): Action
    {
        return Action::make('edit')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->color('gray')
            ->iconButton()
            ->tooltip('Edit')
            ->modalHeading("Edit {$this->subject()}")
            ->modalSubmitActionLabel('Save')
            ->modalWidth(Width::Large)
            ->fillForm(fn (TimeEntry $record) => [
                'tool_id' => $record->tool_id,
                'hours' => intdiv($record->minutes, 60),
                'minutes' => $record->minutes % 60,
                'hourly_rate' => $record->rate(),
                'worked_on' => $record->worked_on,
                'note' => $record->note,
            ])
            ->schema(fn () => $this->fields())
            ->action(function (Action $action, TimeEntry $record, array $data) {
                StockActions::attempt($action, fn () => $record->update($this->entry($data)));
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
            ->modalHeading("Remove {$this->subject()}")
            ->modalDescription(fn (TimeEntry $record) => collect([$record->printer?->name, TimeEntry::format($record->minutes)])->filter()->implode(', '))
            ->modalSubmitActionLabel('Remove')
            ->action(function (Action $action, TimeEntry $record) {
                StockActions::attempt($action, fn () => $record->delete());
                $this->done(ucfirst($this->subject()).' removed');
            });
    }

    /** @return array<Component> */
    private function fields(): array
    {
        return [
            ...$this->extraFields(),
            // A slicer shows hours and minutes too, so nobody has to work out decimals.
            Grid::make(2)->schema([
                NumberField::make('hours', decimals: fn () => 0)
                    ->minValue(0)
                    ->maxValue(9_999)
                    ->requiredWithout('minutes')
                    ->validationMessages(['required_without' => 'Enter the time.'])
                    ->rule(fn (Get $get) => $this->someTime($get)),
                NumberField::make('minutes', decimals: fn () => 0)
                    ->minValue(0)
                    ->maxValue(59)
                    // With hours filled in, the message is there already.
                    ->rule(fn (Get $get) => $this->someTime($get), fn (Get $get) => blank($get('hours'))),
            ]),
            DatePicker::make('worked_on')
                ->label('Date')
                ->default(fn () => today())
                ->maxDate(fn () => today())
                ->required(),
            TextInput::make('note')
                ->trim()
                ->maxLength(255),
        ];
    }

    private function someTime(Get $get): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($get) {
            if ((int) $get('hours') === 0 && (int) $get('minutes') === 0) {
                $fail('Enter the time.');
            }
        };
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function entry(array $data): array
    {
        return [
            ...Arr::except($data, ['hours', 'minutes']),
            'minutes' => (int) $data['hours'] * 60 + (int) $data['minutes'],
        ];
    }

    private function done(string $title): void
    {
        Notification::make()->success()->title($title)->send();
        $this->flushCachedTableRecords();

        // The cost at the top of the page changes too.
        $this->dispatch(StockActions::CHANGED);
    }
}

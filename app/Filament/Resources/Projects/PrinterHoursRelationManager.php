<?php

namespace App\Filament\Resources\Projects;

use App\Filament\RateField;
use App\Filament\Resources\Tools\ToolResource;
use App\Models\TimeEntry;
use App\Models\Tool;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** How long printers ran for a project. A printer is a tool with "Printer" turned on. */
class PrinterHoursRelationManager extends TimeRelationManager
{
    protected static string $relationship = 'printerHours';

    protected static ?string $title = 'Printer hours';

    public function table(Table $table): Table
    {
        return parent::table($table)
            ->modifyQueryUsing(fn ($query) => $query->with('printer'))
            ->columns([
                TextColumn::make('printer.name')
                    ->label('Printer')
                    ->description(fn (TimeEntry $record) => $record->note)
                    ->url(fn (TimeEntry $record) => ToolResource::getUrl('edit', ['record' => $record->tool_id]))
                    ->wrap()
                    ->searchable(),
                ...$this->timeAndCost(),
                $this->date(),
            ]);
    }

    protected function subject(): string
    {
        return 'printer hours';
    }

    protected function extraFields(): array
    {
        return [
            Select::make('tool_id')
                ->label('Printer')
                // Also the one that was chosen before, when it no longer counts as a printer.
                ->options(fn (?TimeEntry $record) => Tool::query()
                    ->where('is_printer', true)
                    ->orWhere('id', $record?->tool_id)
                    ->orderBy('name')
                    ->pluck('name', 'id'))
                ->default(fn () => $this->onlyPrinter()?->id)
                ->searchable()
                ->required()
                ->noOptionsMessage('Turn on Printer for a tool, or use the + button to add one.')
                ->live()
                ->afterStateUpdated(fn (?int $state, Set $set) => $set('hourly_rate', Tool::query()->find($state)?->hourly_rate))
                ->createOptionForm([
                    TextInput::make('name')
                        ->required()
                        ->trim()
                        ->maxLength(255),
                    RateField::make('hourly_rate'),
                ])
                ->createOptionUsing(fn (array $data) => Tool::query()->create([...$data, 'is_printer' => true])->id)
                ->createOptionModalHeading('New printer')
                ->createOptionAction(fn (Action $action) => $action->label('New printer')),
            RateField::make('hourly_rate')
                ->default(fn () => $this->onlyPrinter()?->hourly_rate),
        ];
    }

    private function onlyPrinter(): ?Tool
    {
        $printers = Tool::query()->where('is_printer', true)->limit(2)->get();

        return $printers->count() === 1 ? $printers->first() : null;
    }
}

<?php

namespace App\Filament\Resources\Projects;

use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** The time that was worked on a project. The rate is a field of the project. */
class LaborRelationManager extends TimeRelationManager
{
    protected static string $relationship = 'labor';

    protected static ?string $title = 'Labor';

    public function table(Table $table): Table
    {
        return parent::table($table)
            ->columns([
                ...$this->timeAndCost(),
                TextColumn::make('note')
                    ->wrap()
                    ->searchable(),
                $this->date(),
            ]);
    }

    protected function subject(): string
    {
        return 'labor';
    }
}

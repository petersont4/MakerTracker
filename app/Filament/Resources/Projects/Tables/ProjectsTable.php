<?php

namespace App\Filament\Resources\Projects\Tables;

use App\Models\Project;
use App\Models\ProjectStatus;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Number;

/** The list of projects. Some columns are on the pages of customers and tools too. */
class ProjectsTable
{
    public static function configure(Table $table): Table
    {
        // No Edit button: a row opens the edit page.
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(Project::COST_RELATIONS))
            ->defaultSort(self::byStatus(...))
            ->searchPlaceholder('Name or customer')
            ->columns([
                ImageColumn::make('photos')
                    ->label('Photo')
                    ->disk(Project::PHOTO_DISK)
                    ->visibility('private')
                    ->state(fn (Project $record) => $record->photos[0] ?? null)
                    ->visibleFrom('md'),
                self::name(),
                TextColumn::make('customer.name')
                    ->label('Customer')
                    ->placeholder(Project::NO_CUSTOMER)
                    ->searchable()
                    ->sortable(),
                self::status(),
                TextColumn::make('cost')
                    ->state(fn (Project $record) => Number::currency($record->cost())),
                self::created(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->relationship('status', 'name', fn (Builder $query) => $query->orderBy('position'))
                    ->multiple()
                    ->preload(),
                SelectFilter::make('customer')
                    ->relationship('customer', 'name', hasEmptyOption: true)
                    ->emptyRelationshipOptionLabel(Project::NO_CUSTOMER)
                    ->searchable()
                    ->preload(),
            ]);
    }

    public static function name(): TextColumn
    {
        return TextColumn::make('name')
            ->wrap()
            ->searchable()
            ->sortable();
    }

    public static function status(): TextColumn
    {
        return TextColumn::make('status.name')
            ->label('Status')
            ->badge()
            ->color(fn (Project $record) => $record->isComplete() ? 'success' : 'gray')
            ->sortable(query: fn (Builder $query, string $direction) => self::byStatus($query, $direction));
    }

    public static function created(): TextColumn
    {
        return TextColumn::make('created_at')
            ->label('Created')
            ->date()
            ->sortable()
            ->visibleFrom('md');
    }

    /** In the order of the list of statuses, and the newest first within each one. */
    public static function byStatus(Builder $query, string $direction = 'asc'): Builder
    {
        return $query
            ->orderBy(ProjectStatus::query()->select('position')->whereColumn('project_statuses.id', 'projects.project_status_id'), $direction)
            ->orderByDesc('projects.id');
    }
}

<?php

namespace App\Filament\Resources\Invoices;

use App\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Models\Invoice;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Number;
use UnitEnum;

/** All invoices. A new one is created on the page of its project. */
class InvoiceResource extends Resource
{
    protected static ?string $model = Invoice::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?int $navigationSort = 3;

    protected static string|UnitEnum|null $navigationGroup = 'Projects';

    protected static ?string $recordTitleAttribute = 'number';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['number'];
    }

    /** @param  Invoice  $record */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return ['Project' => $record->project->name];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with([...Invoice::TOTAL_RELATIONS, 'project.customer']))
            ->defaultSort('number', 'desc')
            ->searchPlaceholder('Number, customer or project')
            ->columns([
                TextColumn::make('number')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('project.customer.name')
                    ->label('Customer')
                    ->wrap()
                    ->searchable(),
                TextColumn::make('project.name')
                    ->label('Project')
                    ->wrap()
                    ->searchable(),
                TextColumn::make('issued_on')
                    ->label('Date')
                    ->date()
                    ->sortable(),
                TextColumn::make('due_on')
                    ->label('Due date')
                    ->date()
                    ->placeholder('None')
                    ->sortable(),
                TextColumn::make('total')
                    ->state(fn (Invoice $record) => Number::currency($record->total())),
                TextColumn::make('balance')
                    ->label('Balance due')
                    ->state(fn (Invoice $record) => Number::currency($record->balance())),
                TextColumn::make('status')
                    ->state(fn (Invoice $record) => $record->status())
                    ->badge(),
            ])
            ->emptyStateHeading('No invoices yet')
            ->emptyStateDescription('Complete a project to create one.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInvoices::route('/'),
            'view' => ViewInvoice::route('/{record}'),
        ];
    }
}

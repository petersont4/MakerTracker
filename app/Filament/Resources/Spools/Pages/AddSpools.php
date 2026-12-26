<?php

namespace App\Filament\Resources\Spools\Pages;

use App\Enums\Unit;
use App\Filament\Locations\LocationField;
use App\Filament\Purchases\PurchaseFields;
use App\Filament\Resources\Spools\SpoolResource;
use App\Filament\Resources\SupplyCategories\SupplyCategoryResource;
use App\Filament\Spools\FilamentFields;
use App\Models\Purchase;
use App\Models\Spool;
use App\Models\Supply;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

/** Adds spools of one filament, by adding a purchase of it. */
class AddSpools extends CreateRecord
{
    protected static string $resource = SpoolResource::class;

    protected static ?string $title = 'Add spools';

    protected static ?string $breadcrumb = 'Add spools';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    Select::make('supply_id')
                        ->label('Filament')
                        ->options(fn () => Supply::query()->whereNotNull('filament_material_id')->orderBy('name')->pluck('name', 'id'))
                        ->searchable()
                        ->required()
                        ->noOptionsMessage('Use the + button to add a filament.')
                        ->noSearchResultsMessage('Not in the list yet. Use the + button to add a filament.')
                        ->createOptionForm(fn (Schema $schema) => $schema
                            ->model(Supply::class)
                            ->columns(2)
                            ->components([
                                ...FilamentFields::make(),
                                Select::make('supply_category_id')
                                    ->label('Category')
                                    ->relationship('category', 'name')
                                    // Most likely the same one as the last filament.
                                    ->default(fn () => Supply::query()->whereNotNull('filament_material_id')->latest('id')->value('supply_category_id'))
                                    ->searchable()
                                    ->preload()
                                    ->createOptionForm([SupplyCategoryResource::nameField()])
                                    ->createOptionModalHeading('New category')
                                    ->createOptionAction(fn (Action $action) => $action->label('New category'))
                                    ->columnSpanFull(),
                            ]))
                        ->createOptionUsing(fn (array $data) => Supply::query()->create($data)->id)
                        ->createOptionModalHeading('New filament')
                        ->createOptionAction(fn (Action $action) => $action->label('New filament'))
                        ->columnSpanFull(),
                    ...PurchaseFields::make(
                        fn () => Unit::Grams,
                        fn () => 'spool',
                        fn () => Purchase::query()->whereHas('spools')->latest('id')->value('package_size') ?? 1000,
                    ),
                    Select::make('location_id')
                        ->label('Location')
                        ->placeholder('None')
                        ->options(fn () => LocationField::options())
                        ->searchable(),
                ]),
        ]);
    }

    protected function handleRecordCreation(array $data): Model
    {
        $supply = Supply::query()->findOrFail($data['supply_id']);
        $purchase = $supply->purchases()->create(Arr::except($data, ['supply_id', 'location_id']));
        $supply->placePurchase($purchase, $data['location_id'] ?? null);

        return $purchase->spools()->orderBy('id')->first();
    }

    /** Says the numbers of the new spools, so that they can be written on them. */
    protected function getCreatedNotification(): ?Notification
    {
        $numbers = $this->getRecord()->purchase->spools()->orderBy('id')->get()->map(fn (Spool $spool) => $spool->number());

        return Notification::make()
            ->success()
            ->title($numbers->count() === 1 ? 'Spool added' : 'Spools added')
            ->body($numbers->join(', ', ' and '));
    }
}

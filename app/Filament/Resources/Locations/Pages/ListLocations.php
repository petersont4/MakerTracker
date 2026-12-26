<?php

namespace App\Filament\Resources\Locations\Pages;

use App\Filament\Resources\Locations\LocationResource;
use App\Models\Location;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListLocations extends ListRecords
{
    protected static string $resource = LocationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // Continues to the new place, to add what is inside it.
            CreateAction::make()
                ->createAnother(false)
                ->successRedirectUrl(fn (Location $record) => LocationResource::getUrl('view', ['record' => $record])),
        ];
    }
}

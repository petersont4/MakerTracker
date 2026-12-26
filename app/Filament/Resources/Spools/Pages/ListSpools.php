<?php

namespace App\Filament\Resources\Spools\Pages;

use App\Filament\Resources\Spools\SpoolResource;
use App\Filament\Spools\CorrectsInstead;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListSpools extends ListRecords
{
    use CorrectsInstead;

    protected static string $resource = SpoolResource::class;

    protected static ?string $title = 'Filament';

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Add spools'),
        ];
    }
}

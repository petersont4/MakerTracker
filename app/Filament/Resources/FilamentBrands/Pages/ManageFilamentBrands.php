<?php

namespace App\Filament\Resources\FilamentBrands\Pages;

use App\Filament\Resources\FilamentBrands\FilamentBrandResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageFilamentBrands extends ManageRecords
{
    protected static string $resource = FilamentBrandResource::class;

    protected static ?string $title = 'Filament brands';

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}

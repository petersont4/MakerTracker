<?php

namespace App\Filament\Resources\FilamentMaterials\Pages;

use App\Filament\Resources\FilamentMaterials\FilamentMaterialResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageFilamentMaterials extends ManageRecords
{
    protected static string $resource = FilamentMaterialResource::class;

    protected static ?string $title = 'Filament materials';

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}

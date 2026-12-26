<?php

namespace App\Filament\Resources\PackageTypes\Pages;

use App\Filament\Resources\PackageTypes\PackageTypeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManagePackageTypes extends ManageRecords
{
    protected static string $resource = PackageTypeResource::class;

    protected static ?string $title = 'Package types';

    protected ?string $subheading = 'The package types to choose from on a supply.';

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}

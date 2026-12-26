<?php

namespace App\Filament\Resources\SupplyCategories\Pages;

use App\Filament\Resources\SupplyCategories\SupplyCategoryResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageSupplyCategories extends ManageRecords
{
    protected static string $resource = SupplyCategoryResource::class;

    protected static ?string $title = 'Supply categories';

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
